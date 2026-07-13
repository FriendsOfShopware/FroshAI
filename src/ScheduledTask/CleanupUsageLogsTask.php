<?php declare(strict_types=1);

namespace Frosh\AI\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

class CleanupUsageLogsTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'frosh_ai.cleanup_usage_logs';
    }

    public static function getDefaultInterval(): int
    {
        return self::DAILY;
    }
}
