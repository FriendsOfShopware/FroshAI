<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Client\AiClient;
use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use Frosh\AI\Media\GeneratedImageMediaPersister;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Model\ModelInfo;
use Frosh\AI\Provider\OpenAi\OpenAiLiveModelClient;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpoint;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageInput;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\GeneratedImage;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class AiConfigController extends AbstractController
{
    public function __construct(
        private readonly AiClient $aiClient,
        private readonly ModelCatalogInterface $catalog,
        private readonly SystemConfigService $systemConfigService,
        private readonly OpenAiLiveModelClient $openAiLiveModels,
        private readonly CapabilityDefaultsStore $capabilityDefaults,
        private readonly FeatureFlags $featureFlags,
        private readonly GeneratedImageMediaPersister $imageMediaPersister,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/status',
        name: 'api.action.frosh_ai.status',
        methods: ['GET'],
    )]
    public function status(): JsonResponse
    {
        $providers = [];
        $configuredCount = 0;

        foreach ($this->aiClient->getProviders() as $provider) {
            $row = $this->serializeProviderListItem($provider);
            if ($row['configured']) {
                ++$configuredCount;
            }
            $providers[] = $row;
        }

        usort(
            $providers,
            static fn (array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']),
        );

        $featureFlags = $this->featureFlags->toPublicArray();

        return new JsonResponse([
            'featuresEnabled' => $featureFlags['master'],
            'featureFlags' => $featureFlags,
            'providers' => $providers,
            'stats' => [
                'providerCount' => \count($providers),
                'configuredCount' => $configuredCount,
            ],
            'defaults' => $this->capabilityDefaults->toPublicArray(),
            'catalog' => [
                'source' => 'https://models.dev/api.json',
            ],
            'imageGenerationAvailable' => $this->aiClient->isImageGenerationAvailable(),
            'imageEditAvailable' => $this->aiClient->isImageEditAvailable(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/features',
        name: 'api.action.frosh_ai.features.get',
        methods: ['GET'],
    )]
    public function getFeatures(): JsonResponse
    {
        return new JsonResponse($this->featureFlags->toPublicArray());
    }

    #[Route(
        path: '/api/_action/frosh-ai/features',
        name: 'api.action.frosh_ai.features.save',
        methods: ['POST', 'PUT'],
    )]
    public function saveFeatures(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        if (\array_key_exists('master', $payload)) {
            $this->featureFlags->setMaster((bool) $payload['master']);
        } elseif (\array_key_exists('featuresEnabled', $payload)) {
            $this->featureFlags->setMaster((bool) $payload['featuresEnabled']);
        }

        $features = $payload['features'] ?? null;
        if (\is_array($features)) {
            foreach ($features as $key => $value) {
                // Accept map { product_description: true } or list of { id, enabled }
                if (\is_array($value) && isset($value['id'])) {
                    $id = (string) $value['id'];
                    $enabled = (bool) ($value['enabled'] ?? true);
                } elseif (\is_string($key)) {
                    $id = $key;
                    $enabled = (bool) $value;
                } else {
                    continue;
                }

                $feature = FeatureId::tryFrom($id);
                if ($feature === null) {
                    continue;
                }
                $this->featureFlags->setFeature($feature, $enabled);
            }
        }

        return new JsonResponse([
            'success' => true,
            ...$this->featureFlags->toPublicArray(),
        ]);
    }

    /**
     * Shop-level defaults per capability (text / image).
     */
    #[Route(
        path: '/api/_action/frosh-ai/defaults',
        name: 'api.action.frosh_ai.defaults.get',
        methods: ['GET'],
    )]
    public function getDefaults(): JsonResponse
    {
        return new JsonResponse([
            'defaults' => $this->capabilityDefaults->toPublicArray(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/defaults',
        name: 'api.action.frosh_ai.defaults.save',
        methods: ['POST', 'PUT'],
    )]
    public function saveDefaults(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();
        /** @var array<string, mixed> $defaults */
        $defaults = \is_array($payload['defaults'] ?? null) ? $payload['defaults'] : $payload;

        foreach (CapabilityDefaultsStore::configurableCapabilities() as $capability) {
            $row = $defaults[$capability->value] ?? null;
            if (!\is_array($row)) {
                continue;
            }

            $provider = isset($row['provider']) && \is_string($row['provider']) ? $row['provider'] : null;
            $model = isset($row['model']) && \is_string($row['model']) ? $row['model'] : null;
            $this->capabilityDefaults->set($capability, $provider, $model);
        }

        return new JsonResponse([
            'success' => true,
            'defaults' => $this->capabilityDefaults->toPublicArray(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/providers/{providerId}',
        name: 'api.action.frosh_ai.providers.detail',
        methods: ['GET'],
        // Allow dots for dynamic OpenAI-compatible ids (e.g. compat.lm-studio).
        requirements: ['providerId' => '[a-z0-9._\-]+'],
    )]
    public function providerDetail(string $providerId): JsonResponse
    {
        try {
            $provider = $this->aiClient->getProvider($providerId);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 404);
        }

        $descriptor = $provider->getDescriptor();
        $modelsDevId = $descriptor->modelsDevId ?? $providerId;
        $modelCount = \count($this->catalog->listModels($modelsDevId));

        $component = OpenAiCompatibleEndpoint::isCompatibleProviderId($providerId)
            ? 'frosh-ai-provider-openai-compatible'
            : 'frosh-ai-provider-' . $providerId;

        return new JsonResponse([
            'provider' => $this->serializeProviderListItem($provider, $modelCount),
            'status' => $provider->getAdminStatus(),
            'component' => $component,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/models',
        name: 'api.action.frosh_ai.models',
        methods: ['GET'],
    )]
    public function models(Request $request): JsonResponse
    {
        $providerId = $request->query->getString('provider', 'openai');
        $capabilityValue = $request->query->getString('capability', '');
        // catalog | live | chatgpt | api_key | auto
        $source = $request->query->getString('source', 'auto');

        $capability = null;
        if ($capabilityValue !== '') {
            $capability = Capability::tryFrom($capabilityValue);
            if ($capability === null) {
                return new JsonResponse([
                    'success' => false,
                    'error' => \sprintf('Unknown capability "%s".', $capabilityValue),
                ], 400);
            }
        }

        // Image (and other non-chat modalities): prefer catalog — live OpenAI /models
        // lists often omit or mis-tag image models.
        $preferCatalog = $capability === Capability::ImageGeneration
            || $capability === Capability::Embeddings
            || $source === 'catalog';

        // Live OpenAI / ChatGPT models when requested (or auto for openai text).
        if ($providerId === 'openai' && !$preferCatalog && $source !== 'catalog') {
            $liveSource = $source === 'auto' ? 'auto' : $source;
            if (\in_array($liveSource, ['auto', 'live', 'chatgpt', 'device', 'codex', 'api', 'api_key', 'openai'], true)) {
                try {
                    $live = $this->openAiLiveModels->listModels(
                        $liveSource === 'live' ? 'auto' : $liveSource,
                    );
                    $models = $live['models'];
                    if ($capability !== null) {
                        $models = array_values(array_filter(
                            $models,
                            static function (array $row) use ($capability): bool {
                                $caps = $row['capabilities'] ?? [];
                                if (!\is_array($caps) || $caps === []) {
                                    // Live chat lists are text-oriented.
                                    return $capability === Capability::TextGeneration;
                                }

                                return \in_array($capability->value, $caps, true);
                            },
                        ));
                    }

                    return new JsonResponse([
                        'provider' => $providerId,
                        'source' => $live['source'],
                        'capability' => $capability?->value,
                        'total' => \count($models),
                        'models' => $models,
                    ]);
                } catch (\Throwable $e) {
                    // Fall back to models.dev catalog when live fetch fails or no auth.
                    if ($source !== 'auto' && $source !== 'catalog') {
                        return new JsonResponse([
                            'success' => false,
                            'error' => $e->getMessage(),
                        ], 400);
                    }
                }
            }
        }

        // Compatible endpoints: only text (live /models); never invent image capabilities.
        if (OpenAiCompatibleEndpoint::isCompatibleProviderId($providerId)) {
            if ($capability !== null && $capability !== Capability::TextGeneration) {
                return new JsonResponse([
                    'provider' => $providerId,
                    'source' => 'compatible',
                    'capability' => $capability->value,
                    'total' => 0,
                    'models' => [],
                ]);
            }
        }

        $providerFilter = $providerId !== '' ? $providerId : null;
        // Map compat.* away from models.dev provider ids.
        if ($providerFilter !== null && OpenAiCompatibleEndpoint::isCompatibleProviderId($providerFilter)) {
            $providerFilter = null;
            $models = [];
        } else {
            // Map runtime provider ids to models.dev catalog keys (e.g. gemini → google).
            if ($providerFilter !== null) {
                try {
                    $mapped = $this->aiClient->getProvider($providerFilter)->getDescriptor()->modelsDevId;
                    if (\is_string($mapped) && $mapped !== '') {
                        $providerFilter = $mapped;
                    }
                } catch (\Throwable) {
                    // keep original id (catalog may still have a matching key)
                }
            }

            if ($capability !== null) {
                $models = $this->catalog->listModelsByCapability($capability, $providerFilter);
            } else {
                $models = $this->catalog->listModels($providerFilter);
            }
        }

        return new JsonResponse([
            'provider' => $providerId,
            'source' => 'catalog',
            'capability' => $capability?->value,
            'total' => \count($models),
            'models' => array_map($this->serializeModel(...), $models),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/models/refresh',
        name: 'api.action.frosh_ai.models.refresh',
        methods: ['POST'],
    )]
    public function refreshModels(): JsonResponse
    {
        $this->catalog->refresh();

        return new JsonResponse([
            'success' => true,
            'total' => \count($this->catalog->listModels()),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/test',
        name: 'api.action.frosh_ai.test',
        methods: ['POST'],
    )]
    public function testConnection(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();
        $providerId = (string) ($payload['provider'] ?? 'openai');
        $model = isset($payload['model']) && \is_string($payload['model']) && $payload['model'] !== ''
            ? $payload['model']
            : null;

        return $this->runChat(
            messages: [
                ChatMessage::system('You are a connectivity probe. Reply with exactly: ok'),
                ChatMessage::user('ping'),
            ],
            providerId: $providerId,
            model: $model,
            capability: Capability::TextGeneration,
            temperature: 0.0,
            maxTokens: 16,
            metadata: ['extension' => 'FroshAI', 'feature' => 'connection-test'],
        );
    }

    /**
     * Interactive playground for admins — same AiClient path other extensions use.
     */
    #[Route(
        path: '/api/_action/frosh-ai/playground',
        name: 'api.action.frosh_ai.playground',
        methods: ['POST'],
    )]
    public function playground(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        $providerId = isset($payload['provider']) && \is_string($payload['provider']) && $payload['provider'] !== ''
            ? $payload['provider']
            : null;
        $model = isset($payload['model']) && \is_string($payload['model']) && $payload['model'] !== ''
            ? $payload['model']
            : null;
        $system = isset($payload['system']) && \is_string($payload['system']) ? trim($payload['system']) : '';
        $user = isset($payload['user']) && \is_string($payload['user']) ? trim($payload['user']) : '';
        $temperature = isset($payload['temperature']) ? (float) $payload['temperature'] : 0.7;
        $maxTokens = isset($payload['maxTokens']) ? (int) $payload['maxTokens'] : null;

        if ($user === '') {
            return new JsonResponse([
                'success' => false,
                'error' => 'Field "user" (prompt) is required.',
            ], 400);
        }

        if ($maxTokens !== null && $maxTokens < 1) {
            $maxTokens = null;
        }

        $messages = [];
        if ($system !== '') {
            $messages[] = ChatMessage::system($system);
        }
        $messages[] = ChatMessage::user($user);

        return $this->runChat(
            messages: $messages,
            providerId: $providerId,
            model: $model,
            capability: Capability::TextGeneration,
            temperature: $temperature,
            maxTokens: $maxTokens,
            metadata: [
                'extension' => 'FroshAI',
                'feature' => 'playground',
            ],
        );
    }

    /**
     * Image playground — generate or edit via {@see AiClient::generateImage()}.
     *
     * Edit: send `sourceImages: [{ b64|dataUri|url, mimeType? }]` (or single `sourceImage`).
     */
    #[Route(
        path: '/api/_action/frosh-ai/playground/image',
        name: 'api.action.frosh_ai.playground.image',
        methods: ['POST'],
    )]
    public function playgroundImage(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        $providerId = isset($payload['provider']) && \is_string($payload['provider']) && $payload['provider'] !== ''
            ? $payload['provider']
            : null;
        $model = isset($payload['model']) && \is_string($payload['model']) && $payload['model'] !== ''
            ? $payload['model']
            : null;
        $prompt = isset($payload['prompt']) && \is_string($payload['prompt'])
            ? trim($payload['prompt'])
            : (isset($payload['user']) && \is_string($payload['user']) ? trim($payload['user']) : '');
        $size = isset($payload['size']) && \is_string($payload['size']) && $payload['size'] !== ''
            ? $payload['size']
            : '1024x1024';
        $quality = isset($payload['quality']) && \is_string($payload['quality']) && $payload['quality'] !== ''
            ? $payload['quality']
            : null;
        $count = isset($payload['count']) ? max(1, min(4, (int) $payload['count'])) : 1;
        $responseFormat = isset($payload['responseFormat']) && \is_string($payload['responseFormat'])
            ? $payload['responseFormat']
            : ImageRequest::FORMAT_B64;

        if ($prompt === '') {
            return new JsonResponse([
                'success' => false,
                'error' => 'Field "prompt" (or "user") is required.',
            ], 400);
        }

        try {
            $sourceImages = $this->parseSourceImages($payload);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        }

        $mask = null;
        if (isset($payload['mask']) && \is_array($payload['mask'])) {
            try {
                $mask = ImageInput::fromArray($payload['mask']);
            } catch (\InvalidArgumentException $e) {
                return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
            }
        }

        $isEdit = $sourceImages !== [];
        $started = hrtime(true);

        try {
            $response = $this->aiClient->generateImage(new ImageRequest(
                prompt: $prompt,
                model: $model,
                provider: $providerId,
                count: $count,
                size: $size,
                quality: $quality,
                responseFormat: $responseFormat === ImageRequest::FORMAT_URL
                    ? ImageRequest::FORMAT_URL
                    : ImageRequest::FORMAT_B64,
                sourceImages: $sourceImages,
                mask: $mask,
                metadata: [
                    'extension' => 'FroshAI',
                    'feature' => $isEdit ? 'playground-image-edit' : 'playground-image',
                ],
            ));
        } catch (AiException $exception) {
            return new JsonResponse([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 400);
        } catch (\Throwable $exception) {
            return new JsonResponse([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 500);
        }

        $durationMs = (hrtime(true) - $started) / 1_000_000;

        return new JsonResponse([
            'success' => true,
            'mode' => $isEdit ? ImageRequest::MODE_EDIT : ImageRequest::MODE_GENERATE,
            ...$response->toPublicArray(),
            'durationMs' => round($durationMs, 2),
        ]);
    }

    /**
     * Persist a generated/edited image (base64) into the media library.
     */
    #[Route(
        path: '/api/_action/frosh-ai/media/save-image',
        name: 'api.action.frosh_ai.media.save_image',
        methods: ['POST'],
    )]
    public function saveImageToMedia(Request $request, Context $context): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        $b64 = null;
        if (isset($payload['b64Json']) && \is_string($payload['b64Json'])) {
            $b64 = $payload['b64Json'];
        } elseif (isset($payload['b64']) && \is_string($payload['b64'])) {
            $b64 = $payload['b64'];
        } elseif (isset($payload['dataUri']) && \is_string($payload['dataUri'])) {
            $input = ImageInput::fromDataUri($payload['dataUri']);
            $b64 = $input->b64;
        }

        if ($b64 === null || $b64 === '') {
            return new JsonResponse([
                'success' => false,
                'error' => 'Field "b64Json" (or b64 / dataUri) is required.',
            ], 400);
        }

        $fileName = isset($payload['fileName']) && \is_string($payload['fileName'])
            ? $payload['fileName']
            : null;
        $folder = isset($payload['folder']) && \is_string($payload['folder']) && $payload['folder'] !== ''
            ? $payload['folder']
            : 'product';
        $private = isset($payload['private']) ? (bool) $payload['private'] : false;

        try {
            $saved = $this->imageMediaPersister->persist(
                new GeneratedImage(b64Json: $b64),
                $context,
                $fileName,
                $folder,
                $private,
            );
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            ...$saved,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<ImageInput>
     */
    private function parseSourceImages(array $payload): array
    {
        $rawList = $payload['sourceImages'] ?? null;
        if ($rawList === null && isset($payload['sourceImage'])) {
            $rawList = [$payload['sourceImage']];
        }
        if ($rawList === null) {
            return [];
        }
        if (!\is_array($rawList)) {
            throw new \InvalidArgumentException('sourceImages must be an array.');
        }

        $out = [];
        foreach ($rawList as $item) {
            if (\is_string($item) && $item !== '') {
                if (str_starts_with($item, 'data:')) {
                    $out[] = ImageInput::fromDataUri($item);
                } else {
                    $out[] = ImageInput::fromBase64($item);
                }
                continue;
            }
            if (\is_array($item)) {
                $out[] = ImageInput::fromArray($item);
            }
        }

        return $out;
    }

    /**
     * @param list<ChatMessage> $messages
     * @param array<string, mixed> $metadata
     */
    private function runChat(
        array $messages,
        ?string $providerId,
        ?string $model,
        Capability $capability,
        ?float $temperature,
        ?int $maxTokens,
        array $metadata,
    ): JsonResponse {
        $started = hrtime(true);

        try {
            $response = $this->aiClient->chat(new ChatRequest(
                messages: $messages,
                model: $model,
                provider: $providerId,
                capability: $capability,
                temperature: $temperature,
                maxTokens: $maxTokens,
                metadata: $metadata,
            ));
        } catch (AiException $exception) {
            return new JsonResponse([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 400);
        } catch (\Throwable $exception) {
            return new JsonResponse([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 500);
        }

        $durationMs = (hrtime(true) - $started) / 1_000_000;

        return new JsonResponse([
            'success' => true,
            'provider' => $response->providerId,
            'model' => $response->model,
            'content' => $response->content,
            'finishReason' => $response->finishReason->value,
            'durationMs' => round($durationMs, 2),
            'usage' => [
                'promptTokens' => $response->usage->promptTokens,
                'completionTokens' => $response->usage->completionTokens,
                'totalTokens' => $response->usage->totalTokens,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProviderListItem(AiProviderInterface $provider, ?int $modelCount = null): array
    {
        $descriptor = $provider->getDescriptor();
        $status = $provider->getAdminStatus();
        $modelsDevId = $descriptor->modelsDevId ?? $provider->getId();

        if ($modelCount === null) {
            $modelCount = \count($this->catalog->listModels($modelsDevId));
        }

        return [
            ...$descriptor->toArray(),
            'configured' => (bool) ($status['configured'] ?? $provider->isConfigured()),
            'summary' => (string) ($status['summary'] ?? ($provider->isConfigured() ? 'Configured' : 'Not configured')),
            'effectiveAuthMode' => $status['effectiveAuthMode'] ?? null,
            'modelCount' => $modelCount,
            'status' => $status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeModel(ModelInfo $model): array
    {
        return [
            'id' => $model->id,
            'providerId' => $model->providerId,
            'name' => $model->name,
            'description' => $model->description,
            'family' => $model->family,
            'qualifiedId' => $model->qualifiedId(),
            'capabilities' => array_map(
                static fn (Capability $capability): string => $capability->value,
                $model->capabilities,
            ),
            'contextLimit' => $model->contextLimit,
            'outputLimit' => $model->outputLimit,
            'inputCostPerMillion' => $model->inputCostPerMillion,
            'outputCostPerMillion' => $model->outputCostPerMillion,
            'releaseDate' => $model->releaseDate,
        ];
    }
}
