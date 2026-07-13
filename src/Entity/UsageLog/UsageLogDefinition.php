<?php declare(strict_types=1);

namespace Frosh\AI\Entity\UsageLog;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\CreatedAtField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\UpdatedAtField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class UsageLogDefinition extends EntityDefinition
{
    final public const ENTITY_NAME = 'frosh_ai_usage_log';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return UsageLogEntity::class;
    }

    public function getCollectionClass(): string
    {
        return UsageLogCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new StringField('type', 'type', 32))->addFlags(new Required(), new ApiAware()),
            (new StringField('status', 'status', 16))->addFlags(new Required(), new ApiAware()),
            (new StringField('provider', 'provider', 128))->addFlags(new ApiAware()),
            (new StringField('model', 'model', 255))->addFlags(new ApiAware()),
            (new StringField('capability', 'capability', 64))->addFlags(new ApiAware()),
            (new StringField('feature', 'feature', 128))->addFlags(new ApiAware()),
            // Property must not be named "extension" — clashes with Struct::getExtension().
            (new StringField('source_extension', 'sourceExtension', 128))->addFlags(new ApiAware()),
            (new StringField('entity', 'entity', 64))->addFlags(new ApiAware()),
            (new StringField('entity_id', 'entityId', 64))->addFlags(new ApiAware()),
            (new FloatField('duration_ms', 'durationMs'))->addFlags(new ApiAware()),
            (new IntField('prompt_tokens', 'promptTokens'))->addFlags(new ApiAware()),
            (new IntField('completion_tokens', 'completionTokens'))->addFlags(new ApiAware()),
            (new IntField('total_tokens', 'totalTokens'))->addFlags(new ApiAware()),
            (new StringField('error_message', 'errorMessage', 1000))->addFlags(new ApiAware()),
            (new JsonField('metadata', 'metadata'))->addFlags(new ApiAware()),
            new CreatedAtField(),
            new UpdatedAtField(),
        ]);
    }
}
