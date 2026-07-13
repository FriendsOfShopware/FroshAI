<?php declare(strict_types=1);

namespace Frosh\AI\Contract;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Model\ModelInfo;

/**
 * Source of model metadata (ids, labels, limits, capabilities).
 *
 * Primary implementation: models.dev (`https://models.dev/api.json`).
 */
interface ModelCatalogInterface
{
    /**
     * @return list<ModelInfo>
     */
    public function listModels(?string $providerId = null): array;

    public function getModel(string $providerId, string $modelId): ?ModelInfo;

    /**
     * @return list<ModelInfo>
     */
    public function listModelsByCapability(Capability $capability, ?string $providerId = null): array;

    /**
     * Force a refresh of the remote catalog (bypasses cache).
     */
    public function refresh(): void;
}
