<?php declare(strict_types=1);

namespace Frosh\AI\ScheduledTask;

use Doctrine\DBAL\Connection;
use Frosh\AI\Entity\UsageLog\UsageLogDefinition;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: CleanupUsageLogsTask::class)]
final class CleanupUsageLogsHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        protected EntityRepository $scheduledTaskRepository,
        protected readonly LoggerInterface $logger,
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfigService,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $retentionDays = $this->systemConfigService->getInt('FroshAI.config.usageRetentionDays');

        if ($retentionDays <= 0) {
            return;
        }

        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify(\sprintf('-%d days', $retentionDays))
            ->format('Y-m-d H:i:s.v');

        $deleted = $this->connection->executeStatement(
            'DELETE FROM `' . UsageLogDefinition::ENTITY_NAME . '` WHERE `created_at` < :cutoff',
            ['cutoff' => $cutoff],
        );

        if ($deleted > 0) {
            $this->logger->info('Frosh AI usage log cleanup removed {count} rows older than {days} days', [
                'count' => $deleted,
                'days' => $retentionDays,
            ]);
        }
    }
}
