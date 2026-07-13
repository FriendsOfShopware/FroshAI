<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Client\ProviderRegistry;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpoint;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class CompatibleEndpointController extends AbstractController
{
    public function __construct(
        private readonly OpenAiCompatibleEndpointStore $store,
        private readonly ProviderRegistry $providers,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints',
        name: 'api.action.frosh_ai.compatible_endpoints.list',
        methods: ['GET'],
    )]
    public function list(): JsonResponse
    {
        $items = array_map(
            static fn (OpenAiCompatibleEndpoint $endpoint): array => $endpoint->toPublicArray(),
            $this->store->all(),
        );

        return new JsonResponse([
            'total' => \count($items),
            'endpoints' => $items,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints',
        name: 'api.action.frosh_ai.compatible_endpoints.create',
        methods: ['POST'],
    )]
    public function create(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        try {
            $endpoint = OpenAiCompatibleEndpoint::fromArray($payload);
            if ($this->store->get($endpoint->id) !== null) {
                return new JsonResponse([
                    'success' => false,
                    'error' => \sprintf('Endpoint id "%s" already exists.', $endpoint->id),
                ], 409);
            }
            $saved = $this->store->save($endpoint);
            $this->providers->reloadCompatibleEndpoints();
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'endpoint' => $saved->toPublicArray(),
            'providerId' => $saved->providerId(),
        ], 201);
    }

    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints/{id}',
        name: 'api.action.frosh_ai.compatible_endpoints.get',
        methods: ['GET'],
        requirements: ['id' => '[a-z0-9_\-]+'],
    )]
    public function get(string $id): JsonResponse
    {
        $endpoint = $this->store->get($id);
        if ($endpoint === null) {
            return new JsonResponse(['success' => false, 'error' => 'Endpoint not found.'], 404);
        }

        return new JsonResponse([
            'endpoint' => $endpoint->toPublicArray(),
            'providerId' => $endpoint->providerId(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints/{id}',
        name: 'api.action.frosh_ai.compatible_endpoints.update',
        methods: ['PUT', 'PATCH'],
        requirements: ['id' => '[a-z0-9_\-]+'],
    )]
    public function update(string $id, Request $request): JsonResponse
    {
        $existing = $this->store->get($id);
        if ($existing === null) {
            return new JsonResponse(['success' => false, 'error' => 'Endpoint not found.'], 404);
        }

        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();
        $payload['id'] = $existing->id;

        try {
            $endpoint = OpenAiCompatibleEndpoint::fromArray(array_merge($existing->toArray(), $payload));
            $saved = $this->store->save($endpoint);
            $this->providers->reloadCompatibleEndpoints();
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'endpoint' => $saved->toPublicArray(),
            'providerId' => $saved->providerId(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints/{id}',
        name: 'api.action.frosh_ai.compatible_endpoints.delete',
        methods: ['DELETE'],
        requirements: ['id' => '[a-z0-9_\-]+'],
    )]
    public function delete(string $id): JsonResponse
    {
        if ($this->store->get($id) === null) {
            return new JsonResponse(['success' => false, 'error' => 'Endpoint not found.'], 404);
        }

        $this->store->delete($id);
        $this->providers->reloadCompatibleEndpoints();

        return new JsonResponse(['success' => true]);
    }

    /**
     * Probe an unsaved (draft) endpoint via GET {baseUrl}/models.
     * Used by the admin "Add compatible API" modal Test button.
     */
    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints/test',
        name: 'api.action.frosh_ai.compatible_endpoints.test',
        methods: ['POST'],
    )]
    public function test(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        try {
            $endpoint = OpenAiCompatibleEndpoint::fromArray($payload);
            if ($endpoint->baseUrl === '') {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Base URL is required.',
                ], 400);
            }

            $models = $this->fetchModels($endpoint);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        }

        $modelIds = array_values(array_map(
            static fn (array $model): string => (string) $model['id'],
            $models,
        ));

        return new JsonResponse([
            'success' => true,
            'total' => \count($modelIds),
            'models' => $modelIds,
            'sampleModel' => $modelIds[0] ?? null,
        ]);
    }

    /**
     * Live /models against a saved compatible endpoint.
     */
    #[Route(
        path: '/api/_action/frosh-ai/compatible-endpoints/{id}/models',
        name: 'api.action.frosh_ai.compatible_endpoints.models',
        methods: ['GET'],
        requirements: ['id' => '[a-z0-9_\-]+'],
    )]
    public function models(string $id): JsonResponse
    {
        $endpoint = $this->store->get($id);
        if ($endpoint === null) {
            return new JsonResponse(['success' => false, 'error' => 'Endpoint not found.'], 404);
        }

        try {
            $models = $this->fetchModels($endpoint);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        }

        return new JsonResponse([
            'source' => 'compatible',
            'providerId' => $endpoint->providerId(),
            'total' => \count($models),
            'models' => $models,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchModels(OpenAiCompatibleEndpoint $endpoint): array
    {
        $headers = [
            'Accept' => 'application/json',
        ];
        if ($endpoint->apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $endpoint->apiKey;
        }
        if ($endpoint->organization !== '') {
            $headers['OpenAI-Organization'] = $endpoint->organization;
        }
        foreach ($endpoint->headers as $key => $value) {
            $headers[$key] = $value;
        }

        $response = $this->httpClient->request('GET', rtrim($endpoint->baseUrl, '/') . '/models', [
            'headers' => $headers,
            'timeout' => 30,
        ]);

        $status = $response->getStatusCode();
        $raw = $response->getContent(false);
        if ($status < 200 || $status >= 300) {
            throw new AiException(\sprintf('Models request failed (HTTP %d): %s', $status, mb_substr($raw, 0, 300)));
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        $list = \is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $models = [];
        foreach ($list as $item) {
            if (!\is_array($item)) {
                continue;
            }
            $modelId = (string) ($item['id'] ?? '');
            if ($modelId === '') {
                continue;
            }
            $models[] = [
                'id' => $modelId,
                'name' => $modelId,
                'providerId' => $endpoint->providerId(),
                'source' => 'compatible',
                'capabilities' => ['text_generation'],
            ];
        }

        usort($models, static fn (array $a, array $b): int => strcasecmp((string) $a['id'], (string) $b['id']));

        return $models;
    }
}
