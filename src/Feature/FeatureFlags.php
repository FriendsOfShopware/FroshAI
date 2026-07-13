<?php declare(strict_types=1);

namespace Frosh\AI\Feature;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Master switch + per-ability toggles.
 *
 * A feature is enabled only when:
 * 1. {@see featuresEnabled} (master) is true, and
 * 2. The per-feature flag is true (default true when never set).
 */
final class FeatureFlags
{
    public const MASTER_KEY = 'FroshAI.config.featuresEnabled';

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    public function isMasterEnabled(?string $salesChannelId = null): bool
    {
        return $this->systemConfigService->getBool(self::MASTER_KEY, $salesChannelId);
    }

    public function isEnabled(FeatureId $feature, ?string $salesChannelId = null): bool
    {
        if (!$this->isMasterEnabled($salesChannelId)) {
            return false;
        }

        return $this->isFeatureFlagOn($feature, $salesChannelId);
    }

    /**
     * Per-feature flag only (ignores master). Missing config → true.
     */
    public function isFeatureFlagOn(FeatureId $feature, ?string $salesChannelId = null): bool
    {
        $raw = $this->systemConfigService->get($feature->configKey(), $salesChannelId);
        if ($raw === null) {
            return true;
        }

        return (bool) $raw;
    }

    public function setMaster(bool $enabled, ?string $salesChannelId = null): void
    {
        $this->systemConfigService->set(self::MASTER_KEY, $enabled, $salesChannelId);
    }

    public function setFeature(FeatureId $feature, bool $enabled, ?string $salesChannelId = null): void
    {
        $this->systemConfigService->set($feature->configKey(), $enabled, $salesChannelId);
    }

    /**
     * Public snapshot for admin status / settings form.
     *
     * @return array{
     *     master: bool,
     *     features: list<array{id: string, label: string, enabled: bool, effective: bool}>
     * }
     */
    public function toPublicArray(?string $salesChannelId = null): array
    {
        $master = $this->isMasterEnabled($salesChannelId);
        $features = [];

        foreach (FeatureId::cases() as $feature) {
            $flag = $this->isFeatureFlagOn($feature, $salesChannelId);
            $features[] = [
                'id' => $feature->value,
                'label' => $feature->label(),
                'enabled' => $flag,
                'effective' => $master && $flag,
            ];
        }

        return [
            'master' => $master,
            'features' => $features,
        ];
    }
}
