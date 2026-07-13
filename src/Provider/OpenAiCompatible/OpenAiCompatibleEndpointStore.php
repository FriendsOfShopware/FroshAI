<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAiCompatible;

use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Exception\AiException;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Persists OpenAI-compatible endpoints in system config.
 * API keys are stored encrypted inside the JSON blob.
 */
final class OpenAiCompatibleEndpointStore
{
    public const CONFIG_KEY = 'FroshAI.config.openAiCompatibleEndpoints';

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
        private readonly SecretEncryptor $encryptor,
    ) {
    }

    /**
     * @return list<OpenAiCompatibleEndpoint>
     */
    public function all(): array
    {
        return array_values($this->indexed());
    }

    /**
     * @return list<OpenAiCompatibleEndpoint>
     */
    public function enabled(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (OpenAiCompatibleEndpoint $endpoint): bool => $endpoint->enabled,
        ));
    }

    public function get(string $id): ?OpenAiCompatibleEndpoint
    {
        $id = OpenAiCompatibleEndpoint::normalizeId($id);

        return $this->indexed()[$id] ?? null;
    }

    public function save(OpenAiCompatibleEndpoint $endpoint): OpenAiCompatibleEndpoint
    {
        $all = $this->indexed();
        $id = OpenAiCompatibleEndpoint::normalizeId($endpoint->id);

        // Keep existing secret when UI sends empty key.
        if ($endpoint->apiKey === '' && isset($all[$id]) && $all[$id]->apiKey !== '') {
            $endpoint = new OpenAiCompatibleEndpoint(
                id: $id,
                name: $endpoint->name,
                baseUrl: $endpoint->baseUrl,
                apiKey: $all[$id]->apiKey,
                defaultModel: $endpoint->defaultModel,
                organization: $endpoint->organization,
                headers: $endpoint->headers,
                enabled: $endpoint->enabled,
            );
        } else {
            $endpoint = new OpenAiCompatibleEndpoint(
                id: $id,
                name: $endpoint->name,
                baseUrl: $endpoint->baseUrl,
                apiKey: $endpoint->apiKey,
                defaultModel: $endpoint->defaultModel,
                organization: $endpoint->organization,
                headers: $endpoint->headers,
                enabled: $endpoint->enabled,
            );
        }

        if ($endpoint->baseUrl === '') {
            throw new AiException('Base URL is required for an OpenAI-compatible endpoint.');
        }

        $all[$id] = $endpoint;
        $this->persist($all);

        return $endpoint;
    }

    public function delete(string $id): void
    {
        $id = OpenAiCompatibleEndpoint::normalizeId($id);
        $all = $this->indexed();
        unset($all[$id]);
        $this->persist($all);
    }

    /**
     * @return array<string, OpenAiCompatibleEndpoint>
     */
    private function indexed(): array
    {
        $encoded = $this->systemConfigService->getString(self::CONFIG_KEY);
        if ($encoded === '') {
            return [];
        }

        try {
            $json = $this->encryptor->decrypt($encoded);
            /** @var mixed $decoded */
            $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            // Backward-compatible: try plain JSON (unencrypted migration path).
            try {
                /** @var mixed $decoded */
                $decoded = json_decode($encoded, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                return [];
            }
        }

        if (!\is_array($decoded)) {
            return [];
        }

        $list = isset($decoded['endpoints']) && \is_array($decoded['endpoints'])
            ? $decoded['endpoints']
            : $decoded;

        $indexed = [];
        foreach ($list as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $endpoint = OpenAiCompatibleEndpoint::fromArray($row);
            $indexed[$endpoint->id] = $endpoint;
        }

        return $indexed;
    }

    /**
     * @param array<string, OpenAiCompatibleEndpoint> $endpoints
     */
    private function persist(array $endpoints): void
    {
        $payload = [
            'endpoints' => array_values(array_map(
                static fn (OpenAiCompatibleEndpoint $endpoint): array => $endpoint->toArray(includeSecret: true),
                $endpoints,
            )),
        ];

        $json = json_encode($payload, \JSON_THROW_ON_ERROR);
        $this->systemConfigService->set(self::CONFIG_KEY, $this->encryptor->encrypt($json));
    }
}
