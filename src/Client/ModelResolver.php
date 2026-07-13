<?php declare(strict_types=1);

namespace Frosh\AI\Client;

use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Model\ModelPreference;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;

/**
 * Picks the first usable provider/model pair for a request.
 *
 * Resolution order:
 * 1. Explicit provider (+ model / preference / shop default / provider fallback)
 * 2. Ordered {@see ModelPreference} entries that match the required capability
 * 3. Shop-level capability default ({@see CapabilityDefaultsStore})
 * 4. First configured provider that can serve the capability
 */
final class ModelResolver
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly CapabilityDefaultsStore $defaults,
        private readonly ModelCatalogInterface $catalog,
    ) {
    }

    /**
     * @return array{provider: string, model: string, capability: string}
     */
    public function resolve(ChatRequest $request): array
    {
        return $this->resolveSelection(
            provider: $request->provider,
            model: $request->model,
            preferences: $request->preferences,
            capability: $request->capability,
        );
    }

    /**
     * @return array{provider: string, model: string, capability: string}
     */
    public function resolveImage(ImageRequest $request): array
    {
        return $this->resolveSelection(
            provider: $request->provider,
            model: $request->model,
            preferences: $request->preferences,
            capability: Capability::ImageGeneration,
        );
    }

    /**
     * @return array{provider: string, model: string, capability: string}
     */
    public function resolveSelection(
        ?string $provider,
        ?string $model,
        ModelPreference $preferences,
        Capability $capability,
    ): array {
        $tried = [];

        if ($provider !== null && $provider !== '') {
            $providerId = $provider;
            $tried[] = $providerId;
            $providerInstance = $this->providers->get($providerId);

            if (!$providerInstance->isConfigured()) {
                throw new ProviderNotConfiguredException($providerId);
            }

            $resolvedModel = $model
                ?? $this->defaultModelFromPreferences($preferences, $providerId)
                ?? $this->shopDefaultModel($capability, $providerId)
                ?? $this->fallbackModel($providerInstance, $capability);

            return $this->result($providerId, $resolvedModel, $capability);
        }

        foreach ($preferences->entries as $entry) {
            $providerId = $entry['provider'];
            $modelId = $entry['model'];
            $tried[] = $providerId . '/' . $modelId;

            if (!$this->providers->has($providerId)) {
                continue;
            }

            $providerInstance = $this->providers->get($providerId);
            if (!$providerInstance->isConfigured()) {
                continue;
            }

            if (!$this->pairSupportsCapability($providerInstance, $modelId, $capability)) {
                continue;
            }

            return $this->result($providerId, $modelId, $capability);
        }

        $shopDefault = $this->defaults->get($capability);
        if ($shopDefault !== null && $shopDefault->isComplete() && $this->providers->has($shopDefault->providerId)) {
            $providerInstance = $this->providers->get($shopDefault->providerId);
            $tried[] = $shopDefault->providerId . '/' . $shopDefault->modelId . ' (shop default)';
            if ($providerInstance->isConfigured()
                && $this->pairSupportsCapability($providerInstance, $shopDefault->modelId, $capability)
            ) {
                return $this->result($shopDefault->providerId, $shopDefault->modelId, $capability);
            }
        }

        foreach ($this->providers->configured() as $providerInstance) {
            $providerId = $providerInstance->getId();
            $tried[] = $providerId;

            if (!$this->providerAdvertisesCapability($providerInstance, $capability)) {
                continue;
            }

            $resolvedModel = $this->shopDefaultModel($capability, $providerId)
                ?? $this->fallbackModel($providerInstance, $capability);

            if (!$this->pairSupportsCapability($providerInstance, $resolvedModel, $capability)) {
                // Last resort for text: still use provider fallback (unknown catalog models).
                if ($capability !== Capability::TextGeneration) {
                    continue;
                }
            }

            return $this->result($providerId, $resolvedModel, $capability);
        }

        throw new NoProviderAvailableException($tried);
    }

    /**
     * @return array{provider: string, model: string, capability: string}
     */
    private function result(string $providerId, string $modelId, Capability $capability): array
    {
        return [
            'provider' => $providerId,
            'model' => $modelId,
            'capability' => $capability->value,
        ];
    }

    private function defaultModelFromPreferences(ModelPreference $preferences, string $providerId): ?string
    {
        foreach ($preferences->entries as $entry) {
            if ($entry['provider'] === $providerId) {
                return $entry['model'];
            }
        }

        return null;
    }

    private function shopDefaultModel(Capability $capability, string $providerId): ?string
    {
        $default = $this->defaults->get($capability);
        if ($default === null || $default->providerId !== $providerId || $default->modelId === '') {
            return null;
        }

        return $default->modelId;
    }

    private function fallbackModel(AiProviderInterface $provider, Capability $capability): string
    {
        if ($capability === Capability::ImageGeneration) {
            return match ($provider->getId()) {
                'openai' => 'gpt-image-1',
                default => 'dall-e-3',
            };
        }

        $status = $provider->getAdminStatus();
        $fromStatus = $status['defaultModel'] ?? null;
        if (\is_string($fromStatus) && $fromStatus !== '') {
            return $fromStatus;
        }

        return match ($provider->getId()) {
            'openai' => 'gpt-4o',
            default => 'default',
        };
    }

    private function providerAdvertisesCapability(AiProviderInterface $provider, Capability $capability): bool
    {
        return \in_array($capability, $provider->getCapabilities(), true);
    }

    /**
     * Whether this provider/model pair can serve the capability.
     *
     * Catalog models are authoritative when present. Unknown models (live-only,
     * OpenAI-compatible endpoints) trust the provider's advertised capabilities.
     */
    private function pairSupportsCapability(
        AiProviderInterface $provider,
        string $modelId,
        Capability $capability,
    ): bool {
        if (!$this->providerAdvertisesCapability($provider, $capability)) {
            return false;
        }

        $catalogProviderId = $provider->getDescriptor()->modelsDevId ?? $provider->getId();
        $info = $this->catalog->getModel($catalogProviderId, $modelId);

        if ($info !== null) {
            return $info->hasCapability($capability);
        }

        return true;
    }
}
