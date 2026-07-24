<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAi;

use Frosh\AI\Auth\ChatGptAuthService;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Exception\ProviderHttpException;
use Psr\Log\LoggerInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Live model listing from OpenAI / ChatGPT backends (auth-aware).
 *
 * - ChatGPT device auth → GET {codexBase}/models?client_version=…
 * - API key             → GET {apiBase}/models
 *
 * Codex filters the catalog by client_version (models advertise minimal_client_version).
 * We send a high version so the full picker list is returned.
 *
 * @see openai/codex ModelsClient (path "models")
 */
final class OpenAiLiveModelClient
{
    public const CODEX_BASE = 'https://chatgpt.com/backend-api/codex';

    /**
     * Must be >= highest minimal_client_version in Codex catalog (currently ~0.144.x).
     * Using 0.1.0 returns HTTP 200 with an empty models array.
     */
    public const CLIENT_VERSION = '0.200.0';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ChatGptAuthService $chatGptAuth,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Prefer ChatGPT live list when device auth is connected, else API-key /v1/models.
     *
     * @return array{source: string, models: list<array<string, mixed>>, rawCount?: int}
     */
    public function listModels(?string $preferredSource = null): array
    {
        $source = $preferredSource ?? 'auto';

        return match ($source) {
            'chatgpt', 'device', 'codex' => $this->wrap('chatgpt', $this->listChatGptModels()),
            'api', 'api_key', 'openai' => $this->wrap('api_key', $this->listApiKeyModels()),
            default => $this->listAuto(),
        };
    }

    /**
     * Models available on the ChatGPT / Codex subscription backend.
     *
     * @return list<array<string, mixed>>
     */
    public function listChatGptModels(): array
    {
        $credentials = $this->chatGptAuth->getValidCredentials();

        $headers = [
            'Authorization' => 'Bearer ' . $credentials->accessToken,
            'Accept' => 'application/json',
        ];
        if ($credentials->accountId !== null && $credentials->accountId !== '') {
            $headers['ChatGPT-Account-ID'] = $credentials->accountId;
        }
        if ($credentials->isFedramp) {
            $headers['X-OpenAI-Fedramp'] = 'true';
        }

        $url = self::CODEX_BASE . '/models?client_version=' . rawurlencode(self::CLIENT_VERSION);

        $response = $this->httpClient->request('GET', $url, [
            'headers' => $headers,
            'timeout' => 30,
        ]);

        $status = $response->getStatusCode();
        $raw = $response->getContent(false);
        if ($status < 200 || $status >= 300) {
            throw new ProviderHttpException(OpenAiProvider::ID, $status, $raw);
        }

        /** @var array<string, mixed>|list<mixed> $payload */
        $payload = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($payload)) {
            throw new AiException('ChatGPT models response is not a JSON object/array.');
        }

        $mapped = $this->mapChatGptModels($payload);

        if ($mapped === []) {
            $list = $this->extractModelList($payload);
            $this->logger->warning('FroshAI: ChatGPT /models returned 200 but mapped 0 models (raw list size {size}, top keys: {keys})', [
                'size' => \count($list),
                'keys' => implode(',', array_keys(\is_array($payload) && !array_is_list($payload) ? $payload : [])),
            ]);
        }

        return $mapped;
    }

    /**
     * Models from OpenAI platform API (usage-based key).
     *
     * @return list<array<string, mixed>>
     */
    public function listApiKeyModels(): array
    {
        $apiKey = $this->apiKey();
        if ($apiKey === null) {
            throw new AiException('OpenAI API key is not configured.');
        }

        $base = $this->apiBaseUrl();
        $headers = [
            'Authorization' => 'Bearer ' . $apiKey,
            'Accept' => 'application/json',
        ];
        $org = $this->systemConfigService->getString('FroshAI.config.openAiOrganization');
        if ($org !== '') {
            $headers['OpenAI-Organization'] = $org;
        }

        $response = $this->httpClient->request('GET', rtrim($base, '/') . '/models', [
            'headers' => $headers,
            'timeout' => 30,
        ]);

        $status = $response->getStatusCode();
        $raw = $response->getContent(false);
        if ($status < 200 || $status >= 300) {
            throw new ProviderHttpException(OpenAiProvider::ID, $status, $raw);
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);

        return $this->mapApiKeyModels($payload);
    }

    /**
     * @param array<string, mixed>|list<mixed> $payload
     *
     * @return list<array<string, mixed>>
     */
    public function mapChatGptModels(array $payload): array
    {
        $rows = [];
        $list = $this->extractModelList($payload);

        foreach ($list as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $slug = (string) ($item['slug'] ?? $item['id'] ?? $item['model'] ?? '');
            if ($slug === '') {
                continue;
            }

            $visibility = strtolower((string) ($item['visibility'] ?? 'list'));
            // Keep list + unknown; only drop explicit hide/none.
            if (\in_array($visibility, ['hide', 'none'], true)) {
                continue;
            }

            $context = null;
            if (isset($item['context_window'])) {
                $context = (int) $item['context_window'];
            } elseif (isset($item['max_context_window'])) {
                $context = (int) $item['max_context_window'];
            }

            $rows[] = [
                'id' => $slug,
                'name' => (string) ($item['display_name'] ?? $item['name'] ?? $slug),
                'description' => isset($item['description']) ? (string) $item['description'] : null,
                'providerId' => 'openai',
                'source' => 'chatgpt',
                'contextLimit' => $context,
                'supportedInApi' => (bool) ($item['supported_in_api'] ?? true),
                'priority' => (int) ($item['priority'] ?? 0),
                'capabilities' => ['text_generation'],
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $byPriority = ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0);
            if ($byPriority !== 0) {
                return $byPriority;
            }

            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $rows;
    }

    /**
     * Normalize various response envelopes into a list of model objects.
     *
     * @param array<string, mixed>|list<mixed> $payload
     *
     * @return list<mixed>
     */
    public function extractModelList(array $payload): array
    {
        // { "models": [ ... ] }  — Codex ModelsResponse
        if (isset($payload['models']) && \is_array($payload['models'])) {
            return array_values($payload['models']);
        }

        // { "data": [ ... ] }  — OpenAI-style
        if (isset($payload['data']) && \is_array($payload['data'])) {
            return array_values($payload['data']);
        }

        // Bare list
        if ($payload !== [] && array_is_list($payload)) {
            return $payload;
        }

        // Map keyed by slug: { "gpt-5.4": { ... }, ... }
        if ($payload !== [] && !array_is_list($payload)) {
            $first = reset($payload);
            if (\is_array($first) && (isset($first['slug']) || isset($first['display_name']) || isset($first['id']))) {
                $list = [];
                foreach ($payload as $key => $item) {
                    if (!\is_array($item)) {
                        continue;
                    }
                    if (!isset($item['slug']) && !isset($item['id']) && \is_string($key)) {
                        $item['slug'] = $key;
                    }
                    $list[] = $item;
                }

                return $list;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<array<string, mixed>>
     */
    public function mapApiKeyModels(array $payload): array
    {
        $rows = [];
        $list = \is_array($payload['data'] ?? null) ? $payload['data'] : [];

        foreach ($list as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $id = (string) ($item['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $lower = strtolower($id);
            if (str_contains($lower, 'embed')
                || str_contains($lower, 'whisper')
                || str_contains($lower, 'tts')
                || str_contains($lower, 'dall-e')
                || str_contains($lower, 'image')
                || str_contains($lower, 'moderation')
                || str_contains($lower, 'transcribe')
            ) {
                continue;
            }

            $rows[] = [
                'id' => $id,
                'name' => $id,
                'description' => null,
                'providerId' => 'openai',
                'source' => 'api_key',
                'contextLimit' => null,
                'ownedBy' => isset($item['owned_by']) ? (string) $item['owned_by'] : null,
                'capabilities' => ['text_generation'],
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcasecmp((string) $a['id'], (string) $b['id']));

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $models
     *
     * @return array{source: string, models: list<array<string, mixed>>, rawCount: int}
     */
    private function wrap(string $source, array $models): array
    {
        return [
            'source' => $source,
            'models' => $models,
            'rawCount' => \count($models),
        ];
    }

    /**
     * @return array{source: string, models: list<array<string, mixed>>, rawCount?: int}
     */
    private function listAuto(): array
    {
        if ($this->chatGptAuth->isConnected()) {
            try {
                return $this->wrap('chatgpt', $this->listChatGptModels());
            } catch (\Throwable $e) {
                $this->logger->warning('FroshAI: ChatGPT models fetch failed: {message}', [
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ]);
            }
        }

        if ($this->apiKey() !== null) {
            return $this->wrap('api_key', $this->listApiKeyModels());
        }

        throw new AiException('No live model source available. Connect ChatGPT or configure an API key.');
    }

    private function apiKey(): ?string
    {
        $value = $this->systemConfigService->getString('FroshAI.config.openAiApiKey');

        return $value !== '' ? $value : null;
    }

    private function apiBaseUrl(): string
    {
        $value = $this->systemConfigService->getString('FroshAI.config.openAiBaseUrl');

        return $value !== '' ? rtrim($value, '/') : 'https://api.openai.com/v1';
    }
}
