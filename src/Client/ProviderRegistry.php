<?php declare(strict_types=1);

namespace Frosh\AI\Client;

use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Collects tagged {@see AiProviderInterface} implementations plus dynamic
 * OpenAI-compatible endpoints from config.
 */
final class ProviderRegistry
{
    /**
     * @var array<string, AiProviderInterface>
     */
    private array $providers = [];

    /**
     * Provider ids loaded from {@see OpenAiCompatibleEndpointStore} only.
     * Tagged/static providers are never removed on reload.
     *
     * @var list<string>
     */
    private array $dynamicProviderIds = [];

    /**
     * @param iterable<AiProviderInterface> $providers
     */
    public function __construct(
        iterable $providers,
        private readonly OpenAiCompatibleEndpointStore $compatibleEndpointStore,
        private readonly HttpClientInterface $httpClient,
    ) {
        foreach ($providers as $provider) {
            $this->providers[$provider->getId()] = $provider;
        }

        $this->reloadCompatibleEndpoints();
    }

    /**
     * Rebuild dynamic OpenAI-compatible providers from the current store.
     * Call after create/update/delete in admin API.
     */
    public function reloadCompatibleEndpoints(): void
    {
        foreach ($this->dynamicProviderIds as $id) {
            unset($this->providers[$id]);
        }
        $this->dynamicProviderIds = [];

        foreach ($this->compatibleEndpointStore->all() as $endpoint) {
            $provider = new OpenAiCompatibleProvider($endpoint, $this->httpClient);
            $id = $provider->getId();
            $this->providers[$id] = $provider;
            $this->dynamicProviderIds[] = $id;
        }
    }

    public function get(string $id): AiProviderInterface
    {
        if (!isset($this->providers[$id])) {
            throw new AiException(\sprintf('Unknown AI provider "%s".', $id));
        }

        return $this->providers[$id];
    }

    public function has(string $id): bool
    {
        return isset($this->providers[$id]);
    }

    /**
     * @return array<string, AiProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @return array<string, AiProviderInterface>
     */
    public function configured(?string $salesChannelId = null): array
    {
        return array_filter(
            $this->providers,
            static fn (AiProviderInterface $provider): bool => $provider->isConfigured($salesChannelId),
        );
    }
}
