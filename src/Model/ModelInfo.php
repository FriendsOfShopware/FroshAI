<?php declare(strict_types=1);

namespace Frosh\AI\Model;

use Frosh\AI\Enum\Capability;

/**
 * Snapshot of a model as known by the catalog (models.dev).
 */
final readonly class ModelInfo
{
    /**
     * @param list<Capability> $capabilities
     * @param list<string> $inputModalities
     * @param list<string> $outputModalities
     */
    public function __construct(
        public string $providerId,
        public string $id,
        public string $name,
        public ?string $description,
        public ?string $family,
        public array $capabilities,
        public array $inputModalities,
        public array $outputModalities,
        public ?int $contextLimit,
        public ?int $outputLimit,
        public ?float $inputCostPerMillion,
        public ?float $outputCostPerMillion,
        public bool $openWeights,
        public ?string $releaseDate,
        public ?string $knowledgeCutoff,
    ) {
    }

    public function hasCapability(Capability $capability): bool
    {
        return \in_array($capability, $this->capabilities, true);
    }

    /**
     * Fully qualified id "provider/model" (catalog key on models.dev models.json).
     */
    public function qualifiedId(): string
    {
        return $this->providerId . '/' . $this->id;
    }
}
