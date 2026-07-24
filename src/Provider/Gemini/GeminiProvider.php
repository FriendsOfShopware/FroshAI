<?php declare(strict_types=1);

namespace Frosh\AI\Provider\Gemini;

use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Model\ProviderDescriptor;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google Gemini (AI Studio API key) — generateContent for chat and native image models.
 *
 * @see https://ai.google.dev/gemini-api/docs
 */
final class GeminiProvider implements AiProviderInterface
{
    public const ID = 'gemini';

    public const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    public const DEFAULT_TEXT_MODEL = 'gemini-2.5-flash';

    public const DEFAULT_IMAGE_MODEL = 'gemini-2.5-flash-image';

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
        return 'Google Gemini';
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

        return new GeminiClient(
            httpClient: $this->httpClient,
            apiKey: $apiKey,
            baseUrl: $this->baseUrl(),
            defaultTextModel: $this->defaultTextModel(),
            defaultImageModel: $this->defaultImageModel(),
            providerId: self::ID,
        );
    }

    public function getCapabilities(): array
    {
        return [
            Capability::TextGeneration,
            Capability::Vision,
            Capability::ImageGeneration,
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
            name: 'Google Gemini',
            description: 'Google AI Studio / Gemini API: chat (generateContent) and native image models.',
            icon: 'regular-products',
            authMethods: ['api_key'],
            modelsDevId: 'google',
            docsUrl: 'https://ai.google.dev/gemini-api/docs',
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
            'defaultImageModel' => $this->defaultImageModel(),
        ];
    }

    private function apiKey(?string $salesChannelId = null): ?string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'geminiApiKey', $salesChannelId);

        return $value !== '' ? $value : null;
    }

    private function baseUrl(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'geminiBaseUrl');

        return $value !== '' ? rtrim($value, '/') : self::DEFAULT_BASE_URL;
    }

    private function defaultTextModel(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'geminiDefaultModel');

        return $value !== '' ? $value : self::DEFAULT_TEXT_MODEL;
    }

    private function defaultImageModel(): string
    {
        $value = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'geminiDefaultImageModel');

        return $value !== '' ? $value : self::DEFAULT_IMAGE_MODEL;
    }
}
