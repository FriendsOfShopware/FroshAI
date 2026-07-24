<?php declare(strict_types=1);

namespace Frosh\AI\Entity\BulkJob;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class BulkJobEntity extends Entity
{
    use EntityIdTrait;

    protected string $type = 'product-description';

    protected string $status = 'queued';

    protected int $total = 0;

    protected int $processed = 0;

    protected int $succeeded = 0;

    protected int $failed = 0;

    /**
     * @var list<string>|null
     */
    protected ?array $entityIds = null;

    /**
     * @var list<array{entityId: string, message: string}>|null
     */
    protected ?array $errors = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $context = null;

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

    public function getTotal(): int
    {
        return $this->total;
    }

    public function setTotal(int $total): void
    {
        $this->total = $total;
    }

    public function getProcessed(): int
    {
        return $this->processed;
    }

    public function setProcessed(int $processed): void
    {
        $this->processed = $processed;
    }

    public function getSucceeded(): int
    {
        return $this->succeeded;
    }

    public function setSucceeded(int $succeeded): void
    {
        $this->succeeded = $succeeded;
    }

    public function getFailed(): int
    {
        return $this->failed;
    }

    public function setFailed(int $failed): void
    {
        $this->failed = $failed;
    }

    /**
     * @return list<string>|null
     */
    public function getEntityIds(): ?array
    {
        return $this->entityIds;
    }

    /**
     * @param list<string>|null $entityIds
     */
    public function setEntityIds(?array $entityIds): void
    {
        $this->entityIds = $entityIds;
    }

    /**
     * @return list<array{entityId: string, message: string}>|null
     */
    public function getErrors(): ?array
    {
        return $this->errors;
    }

    /**
     * @param list<array{entityId: string, message: string}>|null $errors
     */
    public function setErrors(?array $errors): void
    {
        $this->errors = $errors;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getContext(): ?array
    {
        return $this->context;
    }

    /**
     * @param array<string, mixed>|null $context
     */
    public function setContext(?array $context): void
    {
        $this->context = $context;
    }
}
