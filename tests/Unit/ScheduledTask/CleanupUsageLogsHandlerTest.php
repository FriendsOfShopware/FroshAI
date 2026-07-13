<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\ScheduledTask;

use Doctrine\DBAL\Connection;
use Frosh\AI\Entity\UsageLog\UsageLogDefinition;
use Frosh\AI\ScheduledTask\CleanupUsageLogsHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class CleanupUsageLogsHandlerTest extends TestCase
{
    public function testSkipsWhenRetentionIsZero(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::never())->method('executeStatement');

        $config = $this->createMock(SystemConfigService::class);
        $config->method('getInt')->with('FroshAI.config.usageRetentionDays')->willReturn(0);

        $handler = new CleanupUsageLogsHandler(
            $this->createMock(EntityRepository::class),
            new NullLogger(),
            $connection,
            $config,
        );

        $handler->run();
    }

    public function testDeletesRowsOlderThanRetention(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::once())
            ->method('executeStatement')
            ->with(
                static::stringContains(UsageLogDefinition::ENTITY_NAME),
                static::callback(static function (array $params): bool {
                    return isset($params['cutoff']) && \is_string($params['cutoff']);
                }),
            )
            ->willReturn(3);

        $config = $this->createMock(SystemConfigService::class);
        $config->method('getInt')->with('FroshAI.config.usageRetentionDays')->willReturn(30);

        $handler = new CleanupUsageLogsHandler(
            $this->createMock(EntityRepository::class),
            new NullLogger(),
            $connection,
            $config,
        );

        $handler->run();
    }
}
