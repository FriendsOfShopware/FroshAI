<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAi;

use Frosh\AI\Auth\ChatGptAuthService;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Model\ProviderDescriptor;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenAiProvider implements AiProviderInterface
{
    public const ID = 'openai';

    public const AUTH_MODE_API_KEY = 'api_key';

    public const AUTH_MODE_DEVICE = 'device';

    public const AUTH_MODE_AUTO = 'auto';

    private const CONFIG_PREFIX = 'FroshAI.config.';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SystemConfigService $systemConfigService,
        private readonly ChatGptAuthService $chatGptAuth,
    ) {
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function getName(): string
    {
        return 'OpenAI';
    }

    public function isConfigured(?string $salesChannelId = null): bool
    {
        return $this->resolveAuthMode($salesChannelId) !== null;
    }

    public function getClient(): LlmClientInterface
    {
        $mode = $this->resolveAuthMode();
        if ($mode === null) {
            throw new ProviderNotConfiguredException(self::ID);
        }

        $apiKey = $this->apiKey();
        $imageClient = $apiKey !== null
            ? new OpenAiImageClient(
                httpClient: $this->httpClient,
                apiKey: $apiKey,
                baseUrl: $this->baseUrl(),
                organization: $this->organization(),
                defaultModel: 'gpt-image-1',
                providerId: self::ID,
            )
            : null;

        if ($mode === self::AUTH_MODE_DEVICE) {
            return new OpenAiClient(
                chatClient: new ChatGptCodexClient(
                    httpClient: $this->httpClient,
                    authService: $this->chatGptAuth,
                    defaultModel: $this->defaultModel(),
                ),
                imageClient: $imageClient,
                providerId: self::ID,
            );
        }

        return new OpenAiClient(
            chatClient: new OpenAiChatClient(
                httpClient: $this->httpClient,
                apiKey: (string) $apiKey,
                baseUrl: $this->baseUrl(),
                organization: $this->organization(),
                defaultModel: $this->defaultModel(),
                providerId: self::ID,
            ),
            imageClient: $imageClient,
            providerId: self::ID,
        );
    }

    public function getCapabilities(): array
    {
        return [
            Capability::TextGeneration,
            Capability::Vision,
            Capability::ImageGeneration,
            Capability::Embeddings,
            Capability::ToolCalling,
            Capability::StructuredOutput,
            Capability::Reasoning,
            Capability::Temperature,
        ];
    }

    public function getDescriptor(): ProviderDescriptor
    {
        return new ProviderDescriptor(
            id: self::ID,
            name: 'OpenAI',
            description: 'Chat Completions via API key, or ChatGPT subscription via device login (Codex).',
            icon: 'regular-products',
            authMethods: [self::AUTH_MODE_API_KEY, self::AUTH_MODE_DEVICE],
            modelsDevId: 'openai',
            docsUrl: 'https://platform.openai.com/docs',
            capabilityLabels: array_map(
                static fn (Capability $c): string => $c->value,
                $this->getCapabilities(),
            ),
        );
    }

    public function getAdminStatus(?string $salesChannelId = null): array
    {
        $effective = $this->resolveAuthMode($salesChannelId);
        $chatGpt = $this->chatGptAuth->getPublicStatus();
        $hasKey = $this->apiKey($salesChannelId) !== null;
        $deviceConnected = $chatGpt !== null;

        $summary = match ($effective) {
            self::AUTH_MODE_DEVICE => (string) (
                $chatGpt['email']
                ?? $chatGpt['planType']
                ?? 'ChatGPT subscription'
            ),
            self::AUTH_MODE_API_KEY => 'API key',
            default => $deviceConnected
                ? 'ChatGPT available'
                : ($hasKey ? 'API key available' : 'Not configured'),
        };

        return [
            'configured' => $effective !== null,
            'effectiveAuthMode' => $effective,
            'authMode' => $this->configuredAuthMode($salesChannelId),
            'hasApiKey' => $hasKey,
            'deviceConnected' => $deviceConnected,
            'summary' => \is_string($summary) ? $summary : 'Configured',
            'chatGpt' => $chatGpt ?? ['connected' => false],
            'baseUrl' => $this->baseUrl(),
            'organization' => $this->organization() ?? '',
            'defaultModel' => $this->defaultModel(),
        ];
    }

    /**
     * Effective auth used for the next request: device | api_key | null.
     */
    public function getEffectiveAuthMode(?string $salesChannelId = null): ?string
    {
        return $this->resolveAuthMode($salesChannelId);
    }

    private function resolveAuthMode(?string $salesChannelId = null): ?string
    {
        $configured = $this->configuredAuthMode($salesChannelId);
        $hasDevice = $this->chatGptAuth->isConnected();
        $hasKey = $this->apiKey($salesChannelId) !== null;

        return match ($configured) {
            self::AUTH_MODE_DEVICE => $hasDevice ? self::AUTH_MODE_DEVICE : null,
            self::AUTH_MODE_API_KEY => $hasKey ? self::AUTH_MODE_API_KEY : null,
            default => $hasDevice ? self::AUTH_MODE_DEVICE : ($hasKey ? self::AUTH_MODE_API_KEY : null),
        };
    }

    private function configuredAuthMode(?string $salesChannelId = null): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'openAiAuthMode', $salesChannelId);

        return \in_array($value, [self::AUTH_MODE_AUTO, self::AUTH_MODE_API_KEY, self::AUTH_MODE_DEVICE], true)
            ? $value
            : self::AUTH_MODE_AUTO;
    }

    private function apiKey(?string $salesChannelId = null): ?string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'openAiApiKey', $salesChannelId);

        return $value !== '' ? $value : null;
    }

    private function baseUrl(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'openAiBaseUrl');

        return $value !== '' ? rtrim($value, '/') : 'https://api.openai.com/v1';
    }

    private function organization(): ?string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'openAiOrganization');

        return $value !== '' ? $value : null;
    }

    private function defaultModel(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'openAiDefaultModel');

        return $value !== '' ? $value : 'gpt-4o';
    }
}
