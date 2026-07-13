<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAiCompatible;

use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAi\OpenAiChatClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Dynamic provider wrapping a single OpenAI-compatible endpoint config.
 */
final class OpenAiCompatibleProvider implements AiProviderInterface
{
    public function __construct(
        private readonly OpenAiCompatibleEndpoint $endpoint,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public function getEndpoint(): OpenAiCompatibleEndpoint
    {
        return $this->endpoint;
    }

    public function getId(): string
    {
        return $this->endpoint->providerId();
    }

    public function getName(): string
    {
        return $this->endpoint->name;
    }

    public function isConfigured(?string $salesChannelId = null): bool
    {
        return $this->endpoint->isConfigured();
    }

    public function getClient(): LlmClientInterface
    {
        if (!$this->isConfigured()) {
            throw new ProviderNotConfiguredException($this->getId());
        }

        // Optional custom headers via decorated client is left for later;
        // organization header is handled by OpenAiChatClient.
        return new OpenAiChatClient(
            httpClient: $this->httpClient,
            apiKey: $this->endpoint->apiKey,
            baseUrl: $this->endpoint->baseUrl,
            organization: $this->endpoint->organization !== '' ? $this->endpoint->organization : null,
            defaultModel: $this->endpoint->defaultModel !== '' ? $this->endpoint->defaultModel : 'default',
            providerId: $this->getId(),
        );
    }

    public function getCapabilities(): array
    {
        return [
            Capability::TextGeneration,
            Capability::Vision,
            Capability::ToolCalling,
            Capability::StructuredOutput,
            Capability::Temperature,
        ];
    }

    public function getDescriptor(): ProviderDescriptor
    {
        return new ProviderDescriptor(
            id: $this->getId(),
            name: $this->endpoint->name,
            description: \sprintf(
                'OpenAI-compatible API at %s',
                $this->endpoint->baseUrl !== '' ? $this->endpoint->baseUrl : '—',
            ),
            icon: 'regular-plug',
            authMethods: ['api_key'],
            modelsDevId: null,
            docsUrl: null,
            capabilityLabels: array_map(
                static fn (Capability $c): string => $c->value,
                $this->getCapabilities(),
            ),
        );
    }

    public function getAdminStatus(?string $salesChannelId = null): array
    {
        $public = $this->endpoint->toPublicArray();

        return [
            'configured' => $this->isConfigured(),
            'summary' => $this->isConfigured()
                ? ($this->endpoint->defaultModel !== ''
                    ? $this->endpoint->baseUrl . ' · ' . $this->endpoint->defaultModel
                    : $this->endpoint->baseUrl)
                : 'Not configured',
            'endpoint' => $public,
            'baseUrl' => $this->endpoint->baseUrl,
            'defaultModel' => $this->endpoint->defaultModel,
            'hasApiKey' => $this->endpoint->apiKey !== '',
            'organization' => $this->endpoint->organization,
            'enabled' => $this->endpoint->enabled,
            'kind' => 'openai_compatible',
        ];
    }
}
