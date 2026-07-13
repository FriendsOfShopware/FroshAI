<?php declare(strict_types=1);

namespace Frosh\AI\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Rename `extension` → `source_extension` (Struct::getExtension clash).
 *
 * @internal
 */
class Migration1783886000RenameUsageLogExtensionColumn extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1783886000;
    }

    public function update(Connection $connection): void
    {
        $columns = $connection->fetchAllAssociative('SHOW COLUMNS FROM `frosh_ai_usage_log`');
        $names = array_column($columns, 'Field');

        if (\in_array('extension', $names, true) && !\in_array('source_extension', $names, true)) {
            $connection->executeStatement('
                ALTER TABLE `frosh_ai_usage_log`
                CHANGE COLUMN `extension` `source_extension` VARCHAR(128) NULL
            ');
        }
    }
}
