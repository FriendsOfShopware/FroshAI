<?php declare(strict_types=1);

namespace Frosh\AI\Config;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Model\CapabilityDefault;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Merchant-selected default (provider, model) pairs per capability.
 *
 * Phase A: {@see Capability::TextGeneration} is the primary default
 * (legacy {@code openAiDefaultModel} remains a provider-level fallback).
 * Phase B: {@see Capability::ImageGeneration} is a separate shop default.
 */
final class CapabilityDefaultsStore
{
    private const CONFIG_PREFIX = 'FroshAI.config.';

    /**
     * @var array<string, array{provider: string, model: string}>
     */
    private const KEYS = [
        'text_generation' => [
            'provider' => 'defaultTextProvider',
            'model' => 'defaultTextModel',
        ],
        'image_generation' => [
            'provider' => 'defaultImageProvider',
            'model' => 'defaultImageModel',
        ],
    ];

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    /**
     * Capabilities that support shop-level defaults in the admin UI.
     *
     * @return list<Capability>
     */
    public static function configurableCapabilities(): array
    {
        return [
            Capability::TextGeneration,
            Capability::ImageGeneration,
        ];
    }

    public function get(Capability $capability, ?string $salesChannelId = null): ?CapabilityDefault
    {
        $keys = self::KEYS[$capability->value] ?? null;
        if ($keys === null) {
            return null;
        }

        $provider = trim($this->systemConfigService->getString(
            self::CONFIG_PREFIX . $keys['provider'],
            $salesChannelId,
        ));
        $model = trim($this->systemConfigService->getString(
            self::CONFIG_PREFIX . $keys['model'],
            $salesChannelId,
        ));

        // Phase A legacy: treat OpenAI provider default model as text default when unset.
        if ($capability === Capability::TextGeneration && ($provider === '' || $model === '')) {
            $legacyModel = trim($this->systemConfigService->getString(
                self::CONFIG_PREFIX . 'openAiDefaultModel',
                $salesChannelId,
            ));
            if ($provider === '') {
                $provider = 'openai';
            }
            if ($model === '' && $legacyModel !== '') {
                $model = $legacyModel;
            }
        }

        if ($provider === '' || $model === '') {
            return null;
        }

        return new CapabilityDefault($capability, $provider, $model);
    }

    public function set(
        Capability $capability,
        ?string $providerId,
        ?string $modelId,
        ?string $salesChannelId = null,
    ): void {
        $keys = self::KEYS[$capability->value] ?? null;
        if ($keys === null) {
            throw new \InvalidArgumentException(\sprintf(
                'Capability "%s" does not support shop-level defaults.',
                $capability->value,
            ));
        }

        $this->systemConfigService->set(
            self::CONFIG_PREFIX . $keys['provider'],
            $providerId !== null && trim($providerId) !== '' ? trim($providerId) : null,
            $salesChannelId,
        );
        $this->systemConfigService->set(
            self::CONFIG_PREFIX . $keys['model'],
            $modelId !== null && trim($modelId) !== '' ? trim($modelId) : null,
            $salesChannelId,
        );
    }

    /**
     * Public snapshot for admin status / settings form.
     *
     * @return array<string, array{provider: string|null, model: string|null, capability: string, label: string}>
     */
    public function toPublicArray(?string $salesChannelId = null): array
    {
        $out = [];
        foreach (self::configurableCapabilities() as $capability) {
            $resolved = $this->get($capability, $salesChannelId);
            $keys = self::KEYS[$capability->value];
            $storedProvider = trim($this->systemConfigService->getString(
                self::CONFIG_PREFIX . $keys['provider'],
                $salesChannelId,
            ));
            $storedModel = trim($this->systemConfigService->getString(
                self::CONFIG_PREFIX . $keys['model'],
                $salesChannelId,
            ));

            $out[$capability->value] = [
                'capability' => $capability->value,
                'label' => match ($capability) {
                    Capability::TextGeneration => 'Text',
                    Capability::ImageGeneration => 'Image',
                    default => $capability->value,
                },
                // Explicit form values (empty string if never set — admin may still show resolved).
                'provider' => $storedProvider !== '' ? $storedProvider : ($resolved?->providerId),
                'model' => $storedModel !== '' ? $storedModel : ($resolved?->modelId),
                'resolved' => $resolved?->toArray(),
            ];
        }

        return $out;
    }
}
