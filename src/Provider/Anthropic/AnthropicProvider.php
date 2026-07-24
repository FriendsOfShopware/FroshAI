<?php declare(strict_types=1);

namespace Frosh\AI\Provider\Anthropic;

use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Model\ProviderDescriptor;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Anthropic Claude (Messages API) — chat, vision, tool calling, structured output.
 *
 * Claude does not generate images; use OpenAI or Gemini for image features.
 *
 * @see https://docs.anthropic.com/en/api/messages
 */
final class AnthropicProvider implements AiProviderInterface
{
    public const ID = 'anthropic';

    public const DEFAULT_BASE_URL = 'https://api.anthropic.com';

    public const DEFAULT_TEXT_MODEL = 'claude-sonnet-4-5';

    private const CONFIG_PREFIX = 'FroshAI.config.';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function getName(): string
    {
        return 'Anthropic Claude';
    }

    public function isConfigured(?string $salesChannelId = null): bool
    {
        return $this->apiKey($salesChannelId) !== null;
    }

    public function getClient(): LlmClientInterface
    {
        $apiKey = $this->apiKey();
        if ($apiKey === null) {
            throw new ProviderNotConfiguredException(self::ID);
        }

        return new AnthropicClient(
            httpClient: $this->httpClient,
            apiKey: $apiKey,
            baseUrl: $this->baseUrl(),
            defaultTextModel: $this->defaultTextModel(),
            providerId: self::ID,
        );
    }

    public function getCapabilities(): array
    {
        return [
            Capability::TextGeneration,
            Capability::Vision,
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
            name: 'Anthropic Claude',
            description: 'Anthropic Messages API: chat, vision, tool calling and structured output (no image generation).',
            icon: 'regular-products',
            authMethods: ['api_key'],
            modelsDevId: 'anthropic',
            docsUrl: 'https://docs.anthropic.com/en/api/messages',
            capabilityLabels: array_map(
                static fn (Capability $c): string => $c->value,
                $this->getCapabilities(),
            ),
        );
    }

    public function getAdminStatus(?string $salesChannelId = null): array
    {
        $configured = $this->isConfigured($salesChannelId);

        return [
            'configured' => $configured,
            'hasApiKey' => $configured,
            'summary' => $configured ? 'API key' : 'Not configured',
            'baseUrl' => $this->baseUrl(),
            'defaultModel' => $this->defaultTextModel(),
        ];
    }

    private function apiKey(?string $salesChannelId = null): ?string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'anthropicApiKey', $salesChannelId);

        return $value !== '' ? $value : null;
    }

    private function baseUrl(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'anthropicBaseUrl');

        return $value !== '' ? rtrim($value, '/') : self::DEFAULT_BASE_URL;
    }

    private function defaultTextModel(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'anthropicDefaultModel');

        return $value !== '' ? $value : self::DEFAULT_TEXT_MODEL;
    }
}
