<?php declare(strict_types=1);

namespace Frosh\AI\Provider\Mistral;

use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Model\ProviderDescriptor;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Mistral (OpenAI-compatible Chat Completions) — EU-hosted chat, vision, tool
 * calling and structured output. Mistral text models do not generate images.
 *
 * @see https://docs.mistral.ai/api/
 */
final class MistralProvider implements AiProviderInterface
{
    public const ID = 'mistral';

    public const DEFAULT_BASE_URL = 'https://api.mistral.ai/v1';

    public const DEFAULT_MODEL = 'mistral-large-latest';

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
        return 'Mistral';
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

        return new MistralClient(
            httpClient: $this->httpClient,
            apiKey: $apiKey,
            baseUrl: $this->baseUrl(),
            defaultModel: $this->defaultModel(),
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
            name: 'Mistral',
            description: 'Mistral (EU-hosted, OpenAI-compatible): chat, vision, tool calling and structured output (no image generation).',
            icon: 'regular-products',
            authMethods: ['api_key'],
            modelsDevId: 'mistral',
            docsUrl: 'https://docs.mistral.ai/api/',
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
            'defaultModel' => $this->defaultModel(),
        ];
    }

    private function apiKey(?string $salesChannelId = null): ?string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'mistralApiKey', $salesChannelId);

        return $value !== '' ? $value : null;
    }

    private function baseUrl(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'mistralBaseUrl');

        return $value !== '' ? rtrim($value, '/') : self::DEFAULT_BASE_URL;
    }

    private function defaultModel(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'mistralDefaultModel');

        return $value !== '' ? $value : self::DEFAULT_MODEL;
    }
}
