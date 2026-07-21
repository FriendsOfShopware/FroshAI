<?php declare(strict_types=1);

namespace Frosh\AI\Entity\BulkJob;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<BulkJobEntity>
 */
class BulkJobCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return BulkJobEntity::class;
    }
}
