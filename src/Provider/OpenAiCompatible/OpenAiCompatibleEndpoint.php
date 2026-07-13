<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAiCompatible;

/**
 * One merchant-defined OpenAI-compatible HTTP endpoint
 * (Ollama, OpenRouter, Azure OpenAI, LiteLLM, vLLM, …).
 */
final readonly class OpenAiCompatibleEndpoint
{
    public const ID_PREFIX = 'compat.';

    /**
     * @param array<string, string> $headers Extra HTTP headers (e.g. Azure api-key schemes)
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $baseUrl,
        public string $apiKey = '',
        public string $defaultModel = '',
        public string $organization = '',
        public array $headers = [],
        public bool $enabled = true,
    ) {
    }

    public function providerId(): string
    {
        return self::ID_PREFIX . $this->id;
    }

    public static function isCompatibleProviderId(string $providerId): bool
    {
        return str_starts_with($providerId, self::ID_PREFIX);
    }

    public static function endpointIdFromProviderId(string $providerId): ?string
    {
        if (!self::isCompatibleProviderId($providerId)) {
            return null;
        }

        return substr($providerId, \strlen(self::ID_PREFIX));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $headers = [];
        if (isset($data['headers']) && \is_array($data['headers'])) {
            foreach ($data['headers'] as $key => $value) {
                if (\is_string($key) && (\is_string($value) || is_numeric($value))) {
                    $headers[$key] = (string) $value;
                }
            }
        }

        $id = (string) ($data['id'] ?? '');
        $id = self::normalizeId($id !== '' ? $id : (string) ($data['name'] ?? 'endpoint'));

        return new self(
            id: $id,
            name: (string) ($data['name'] ?? $id),
            baseUrl: rtrim((string) ($data['baseUrl'] ?? ''), '/'),
            apiKey: (string) ($data['apiKey'] ?? ''),
            defaultModel: (string) ($data['defaultModel'] ?? ''),
            organization: (string) ($data['organization'] ?? ''),
            headers: $headers,
            enabled: (bool) ($data['enabled'] ?? true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $includeSecret = true): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'baseUrl' => $this->baseUrl,
            'defaultModel' => $this->defaultModel,
            'organization' => $this->organization,
            'headers' => $this->headers,
            'enabled' => $this->enabled,
            'hasApiKey' => $this->apiKey !== '',
        ];

        if ($includeSecret) {
            $data['apiKey'] = $this->apiKey;
        }

        return $data;
    }

    /**
     * Public status for admin list (never includes the raw key).
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return $this->toArray(includeSecret: false);
    }

    public function isConfigured(): bool
    {
        return $this->enabled && $this->baseUrl !== '';
    }

    public static function normalizeId(string $raw): string
    {
        $slug = strtolower(trim($raw));
        $slug = preg_replace('/[^a-z0-9_\-]+/', '-', $slug) ?? 'endpoint';
        $slug = trim($slug, '-_');

        return $slug !== '' ? $slug : 'endpoint';
    }
}
