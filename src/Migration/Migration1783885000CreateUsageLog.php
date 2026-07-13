<?php declare(strict_types=1);

namespace Frosh\AI\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * @internal
 */
class Migration1783885000CreateUsageLog extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1783885000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `frosh_ai_usage_log` (
                `id` BINARY(16) NOT NULL,
                `type` VARCHAR(32) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `provider` VARCHAR(128) NULL,
                `model` VARCHAR(255) NULL,
                `capability` VARCHAR(64) NULL,
                `feature` VARCHAR(128) NULL,
                `source_extension` VARCHAR(128) NULL,
                `entity` VARCHAR(64) NULL,
                `entity_id` VARCHAR(64) NULL,
                `duration_ms` DOUBLE NULL,
                `prompt_tokens` INT NOT NULL DEFAULT 0,
                `completion_tokens` INT NOT NULL DEFAULT 0,
                `total_tokens` INT NOT NULL DEFAULT 0,
                `error_message` VARCHAR(1000) NULL,
                `metadata` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                INDEX `idx.frosh_ai_usage_log.created_at` (`created_at`),
                INDEX `idx.frosh_ai_usage_log.type` (`type`),
                INDEX `idx.frosh_ai_usage_log.status` (`status`),
                INDEX `idx.frosh_ai_usage_log.provider` (`provider`),
                INDEX `idx.frosh_ai_usage_log.feature` (`feature`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);
    }
}
