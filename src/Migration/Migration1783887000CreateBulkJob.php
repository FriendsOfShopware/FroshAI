<?php declare(strict_types=1);

namespace Frosh\AI\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * @internal
 */
class Migration1783887000CreateBulkJob extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1783887000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `frosh_ai_bulk_job` (
                `id` BINARY(16) NOT NULL,
                `type` VARCHAR(32) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `total` INT NOT NULL DEFAULT 0,
                `processed` INT NOT NULL DEFAULT 0,
                `succeeded` INT NOT NULL DEFAULT 0,
                `failed` INT NOT NULL DEFAULT 0,
                `entity_ids` JSON NULL,
                `errors` JSON NULL,
                `context` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                INDEX `idx.frosh_ai_bulk_job.status` (`status`),
                INDEX `idx.frosh_ai_bulk_job.created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);
    }
}
