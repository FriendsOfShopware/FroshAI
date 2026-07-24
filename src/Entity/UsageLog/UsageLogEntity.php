<?php declare(strict_types=1);

namespace Frosh\AI\Entity\UsageLog;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class UsageLogEntity extends Entity
{
    use EntityIdTrait;

    protected string $type = 'chat';

    protected string $status = 'success';

    protected ?string $provider = null;

    protected ?string $model = null;

    protected ?string $capability = null;

    protected ?string $feature = null;

    protected ?string $sourceExtension = null;

    protected ?string $entity = null;

    protected ?string $entityId = null;

    protected ?float $durationMs = null;

    protected int $promptTokens = 0;

    protected int $completionTokens = 0;

    protected int $totalTokens = 0;

    protected ?string $errorMessage = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $metadata = null;

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function getProvider(): ?string
    {
        return $this->provider;
    }

    public function setProvider(?string $provider): void
    {
        $this->provider = $provider;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): void
    {
        $this->model = $model;
    }

    public function getCapability(): ?string
    {
        return $this->capability;
    }

    public function setCapability(?string $capability): void
    {
        $this->capability = $capability;
    }

    public function getFeature(): ?string
    {
        return $this->feature;
    }

    public function setFeature(?string $feature): void
    {
        $this->feature = $feature;
    }

    public function getSourceExtension(): ?string
    {
        return $this->sourceExtension;
    }

    public function setSourceExtension(?string $sourceExtension): void
    {
        $this->sourceExtension = $sourceExtension;
    }

    public function getEntity(): ?string
    {
        return $this->entity;
    }

    public function setEntity(?string $entity): void
    {
        $this->entity = $entity;
    }

    public function getEntityId(): ?string
    {
        return $this->entityId;
    }

    public function setEntityId(?string $entityId): void
    {
        $this->entityId = $entityId;
    }

    public function getDurationMs(): ?float
    {
        return $this->durationMs;
    }

    public function setDurationMs(?float $durationMs): void
    {
        $this->durationMs = $durationMs;
    }

    public function getPromptTokens(): int
    {
        return $this->promptTokens;
    }

    public function setPromptTokens(int $promptTokens): void
    {
        $this->promptTokens = $promptTokens;
    }

    public function getCompletionTokens(): int
    {
        return $this->completionTokens;
    }

    public function setCompletionTokens(int $completionTokens): void
    {
        $this->completionTokens = $completionTokens;
    }

    public function getTotalTokens(): int
    {
        return $this->totalTokens;
    }

    public function setTotalTokens(int $totalTokens): void
    {
        $this->totalTokens = $totalTokens;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function setErrorMessage(?string $errorMessage): void
    {
        $this->errorMessage = $errorMessage;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    /**
     * @param array<string, mixed>|null $metadata
     */
    public function setMetadata(?array $metadata): void
    {
        $this->metadata = $metadata;
    }
}
