<?php declare(strict_types=1);

namespace Frosh\AI\Catalog;

use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Model\ModelInfo;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Model catalog backed by https://models.dev/api.json.
 *
 * Structure: { "openai": { "id": "openai", "models": { "gpt-4o": { ... } } }, ... }
 */
final class ModelsDevCatalog implements ModelCatalogInterface
{
    public const DEFAULT_ENDPOINT = 'https://models.dev/api.json';

    private const CACHE_KEY = 'frosh_ai.models_dev.catalog';

    private const CACHE_TTL = 86400; // 24h

    /**
     * @var array<string, list<ModelInfo>>|null
     */
    private ?array $byProvider = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        private readonly string $endpoint = self::DEFAULT_ENDPOINT,
        private readonly int $cacheTtl = self::CACHE_TTL,
    ) {
    }

    public function listModels(?string $providerId = null): array
    {
        $catalog = $this->load();

        if ($providerId === null) {
            $all = [];
            foreach ($catalog as $models) {
                foreach ($models as $model) {
                    $all[] = $model;
                }
            }

            return $all;
        }

        return $catalog[$providerId] ?? [];
    }

    public function getModel(string $providerId, string $modelId): ?ModelInfo
    {
        foreach ($this->listModels($providerId) as $model) {
            if ($model->id === $modelId) {
                return $model;
            }
        }

        return null;
    }

    public function listModelsByCapability(Capability $capability, ?string $providerId = null): array
    {
        return array_values(array_filter(
            $this->listModels($providerId),
            static fn (ModelInfo $model): bool => $model->hasCapability($capability),
        ));
    }

    public function refresh(): void
    {
        $this->cache->delete(self::CACHE_KEY);
        $this->byProvider = null;
        $this->load();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, list<ModelInfo>>
     */
    public function parsePayload(array $payload): array
    {
        $catalog = [];

        foreach ($payload as $providerKey => $providerData) {
            if (!\is_array($providerData) || !isset($providerData['models']) || !\is_array($providerData['models'])) {
                continue;
            }

            $providerId = (string) ($providerData['id'] ?? $providerKey);
            $models = [];

            foreach ($providerData['models'] as $modelKey => $modelData) {
                if (!\is_array($modelData)) {
                    continue;
                }

                $models[] = $this->mapModel($providerId, (string) $modelKey, $modelData);
            }

            if ($models !== []) {
                $catalog[$providerId] = $models;
            }
        }

        return $catalog;
    }

    /**
     * @return array<string, list<ModelInfo>>
     */
    private function load(): array
    {
        if ($this->byProvider !== null) {
            return $this->byProvider;
        }

        try {
            /** @var array<string, list<ModelInfo>> $catalog */
            $catalog = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
                $item->expiresAfter($this->cacheTtl);

                return $this->fetchAndParse();
            });
        } catch (\Throwable $e) {
            $this->logger->warning('FroshAI: failed to load models.dev catalog: {message}', [
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            $catalog = [];
        }

        return $this->byProvider = $catalog;
    }

    /**
     * @return array<string, list<ModelInfo>>
     */
    private function fetchAndParse(): array
    {
        $response = $this->httpClient->request('GET', $this->endpoint, [
            'headers' => [
                'Accept' => 'application/json',
                'User-Agent' => 'FroshAI/0.1 (+https://friendsofshopware.com)',
            ],
            'timeout' => 15,
        ]);

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new AiException(\sprintf('models.dev returned HTTP %d.', $status));
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->toArray(false);

        return $this->parsePayload($payload);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function mapModel(string $providerId, string $fallbackId, array $data): ModelInfo
    {
        $id = (string) ($data['id'] ?? $fallbackId);
        $modalities = \is_array($data['modalities'] ?? null) ? $data['modalities'] : [];
        /** @var list<string> $input */
        $input = array_values(array_map('strval', \is_array($modalities['input'] ?? null) ? $modalities['input'] : []));
        /** @var list<string> $output */
        $output = array_values(array_map('strval', \is_array($modalities['output'] ?? null) ? $modalities['output'] : []));

        $limit = \is_array($data['limit'] ?? null) ? $data['limit'] : [];
        $cost = \is_array($data['cost'] ?? null) ? $data['cost'] : [];

        return new ModelInfo(
            providerId: $providerId,
            id: $id,
            name: (string) ($data['name'] ?? $id),
            description: isset($data['description']) ? (string) $data['description'] : null,
            family: isset($data['family']) ? (string) $data['family'] : null,
            capabilities: $this->deriveCapabilities($data, $input, $output, $id),
            inputModalities: $input,
            outputModalities: $output,
            contextLimit: isset($limit['context']) ? (int) $limit['context'] : null,
            outputLimit: isset($limit['output']) ? (int) $limit['output'] : null,
            inputCostPerMillion: isset($cost['input']) ? (float) $cost['input'] : null,
            outputCostPerMillion: isset($cost['output']) ? (float) $cost['output'] : null,
            openWeights: (bool) ($data['open_weights'] ?? false),
            releaseDate: isset($data['release_date']) ? (string) $data['release_date'] : null,
            knowledgeCutoff: isset($data['knowledge']) ? (string) $data['knowledge'] : null,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $input
     * @param list<string> $output
     *
     * @return list<Capability>
     */
    private function deriveCapabilities(array $data, array $input, array $output, string $modelId): array
    {
        $capabilities = [];

        $isEmbedding = str_contains(strtolower($modelId), 'embed');
        $hasTextOut = \in_array('text', $output, true) || $output === [];
        $hasImageOut = \in_array('image', $output, true);
        $hasImageIn = \in_array('image', $input, true);

        if ($isEmbedding) {
            $capabilities[] = Capability::Embeddings;
        } elseif ($hasTextOut) {
            $capabilities[] = Capability::TextGeneration;
        }

        if ($hasImageIn && !$isEmbedding) {
            $capabilities[] = Capability::Vision;
        }

        if ($hasImageOut) {
            $capabilities[] = Capability::ImageGeneration;
        }

        if (!empty($data['tool_call'])) {
            $capabilities[] = Capability::ToolCalling;
        }

        if (!empty($data['structured_output'])) {
            $capabilities[] = Capability::StructuredOutput;
        }

        if (!empty($data['reasoning'])) {
            $capabilities[] = Capability::Reasoning;
        }

        if (!empty($data['temperature'])) {
            $capabilities[] = Capability::Temperature;
        }

        return $capabilities;
    }
}
