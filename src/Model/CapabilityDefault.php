<?php declare(strict_types=1);

namespace Frosh\AI\Model;

use Frosh\AI\Enum\Capability;

/**
 * Shop-level default provider + model for a single capability.
 */
final readonly class CapabilityDefault
{
    public function __construct(
        public Capability $capability,
        public string $providerId,
        public string $modelId,
    ) {
    }

    public function isComplete(): bool
    {
        return $this->providerId !== '' && $this->modelId !== '';
    }

    /**
     * @return array{capability: string, provider: string, model: string}
     */
    public function toArray(): array
    {
        return [
            'capability' => $this->capability->value,
            'provider' => $this->providerId,
            'model' => $this->modelId,
        ];
    }
}
