<?php declare(strict_types=1);

namespace Frosh\AI\Entity\BulkJob;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\CreatedAtField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\UpdatedAtField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class BulkJobDefinition extends EntityDefinition
{
    final public const ENTITY_NAME = 'frosh_ai_bulk_job';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return BulkJobEntity::class;
    }

    public function getCollectionClass(): string
    {
        return BulkJobCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new StringField('type', 'type', 32))->addFlags(new Required(), new ApiAware()),
            (new StringField('status', 'status', 16))->addFlags(new Required(), new ApiAware()),
            (new IntField('total', 'total'))->addFlags(new ApiAware()),
            (new IntField('processed', 'processed'))->addFlags(new ApiAware()),
            (new IntField('succeeded', 'succeeded'))->addFlags(new ApiAware()),
            (new IntField('failed', 'failed'))->addFlags(new ApiAware()),
            (new JsonField('entity_ids', 'entityIds'))->addFlags(new ApiAware()),
            (new JsonField('errors', 'errors'))->addFlags(new ApiAware()),
            (new JsonField('context', 'context'))->addFlags(new ApiAware()),
            new CreatedAtField(),
            new UpdatedAtField(),
        ]);
    }
}
