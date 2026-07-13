<?php declare(strict_types=1);

namespace Frosh\AI\Entity\UsageLog;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<UsageLogEntity>
 */
class UsageLogCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return UsageLogEntity::class;
    }
}
