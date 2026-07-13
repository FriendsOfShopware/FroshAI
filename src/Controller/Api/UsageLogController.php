<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Doctrine\DBAL\Connection;
use Frosh\AI\Entity\UsageLog\UsageLogDefinition;
use Frosh\AI\Entity\UsageLog\UsageLogEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class UsageLogController extends AbstractController
{
    private const EXPORT_MAX_ROWS = 10_000;

    /**
     * @param EntityRepository<UsageLogEntity> $usageLogRepository
     */
    public function __construct(
        private readonly EntityRepository $usageLogRepository,
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/usage',
        name: 'api.action.frosh_ai.usage.list',
        methods: ['GET'],
    )]
    public function list(Request $request, Context $context): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 25)));

        $criteria = new Criteria();
        $criteria->setLimit($limit);
        $criteria->setOffset(($page - 1) * $limit);
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));
        $criteria->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_EXACT);
        $this->applyFilters($criteria, $request);

        $result = $this->usageLogRepository->search($criteria, $context);

        $items = [];
        /** @var UsageLogEntity $entity */
        foreach ($result->getEntities() as $entity) {
            $items[] = $this->serialize($entity);
        }

        return new JsonResponse([
            'total' => $result->getTotal(),
            'page' => $page,
            'limit' => $limit,
            'items' => $items,
            'stats' => $this->stats(),
            'facets' => $this->facets(),
            'retentionDays' => $this->retentionDays(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/usage/stats',
        name: 'api.action.frosh_ai.usage.stats',
        methods: ['GET'],
    )]
    public function statsOnly(): JsonResponse
    {
        return new JsonResponse([
            'stats' => $this->stats(),
            'facets' => $this->facets(),
            'retentionDays' => $this->retentionDays(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/usage/export',
        name: 'api.action.frosh_ai.usage.export',
        methods: ['GET'],
    )]
    public function export(Request $request, Context $context): StreamedResponse
    {
        $criteria = new Criteria();
        $criteria->setLimit(self::EXPORT_MAX_ROWS);
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));
        $this->applyFilters($criteria, $request);

        $result = $this->usageLogRepository->search($criteria, $context);

        $filename = \sprintf('frosh-ai-usage-%s.csv', (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d'));

        $response = new StreamedResponse(function () use ($result): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'id',
                'createdAt',
                'type',
                'status',
                'provider',
                'model',
                'capability',
                'feature',
                'sourceExtension',
                'entity',
                'entityId',
                'durationMs',
                'promptTokens',
                'completionTokens',
                'totalTokens',
                'errorMessage',
            ]);

            /** @var UsageLogEntity $entity */
            foreach ($result->getEntities() as $entity) {
                fputcsv($out, [
                    $entity->getId(),
                    $entity->getCreatedAt()?->format(\DATE_ATOM) ?? '',
                    $entity->getType(),
                    $entity->getStatus(),
                    $entity->getProvider() ?? '',
                    $entity->getModel() ?? '',
                    $entity->getCapability() ?? '',
                    $entity->getFeature() ?? '',
                    $entity->getSourceExtension() ?? '',
                    $entity->getEntity() ?? '',
                    $entity->getEntityId() ?? '',
                    $entity->getDurationMs() ?? '',
                    $entity->getPromptTokens() ?? '',
                    $entity->getCompletionTokens() ?? '',
                    $entity->getTotalTokens() ?? '',
                    $entity->getErrorMessage() ?? '',
                ]);
            }

            fclose($out);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', \sprintf('attachment; filename="%s"', $filename));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route(
        path: '/api/_action/frosh-ai/usage',
        name: 'api.action.frosh_ai.usage.purge',
        methods: ['DELETE'],
    )]
    public function purge(Request $request): JsonResponse
    {
        $olderThanDays = $request->query->getInt('olderThanDays', 0);

        if ($olderThanDays > 0) {
            $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                ->modify(\sprintf('-%d days', $olderThanDays))
                ->format('Y-m-d H:i:s.v');

            $deleted = $this->connection->executeStatement(
                'DELETE FROM `' . UsageLogDefinition::ENTITY_NAME . '` WHERE `created_at` < :cutoff',
                ['cutoff' => $cutoff],
            );
        } else {
            $deleted = $this->connection->executeStatement(
                'DELETE FROM `' . UsageLogDefinition::ENTITY_NAME . '`',
            );
        }

        return new JsonResponse([
            'success' => true,
            'deleted' => $deleted,
        ]);
    }

    private function applyFilters(Criteria $criteria, Request $request): void
    {
        $status = $request->query->getString('status');
        $type = $request->query->getString('type');
        $feature = $request->query->getString('feature');
        $provider = $request->query->getString('provider');

        if ($status !== '') {
            $criteria->addFilter(new EqualsFilter('status', $status));
        }
        if ($type !== '') {
            $criteria->addFilter(new EqualsFilter('type', $type));
        }
        if ($feature !== '') {
            $criteria->addFilter(new EqualsFilter('feature', $feature));
        }
        if ($provider !== '') {
            $criteria->addFilter(new EqualsFilter('provider', $provider));
        }
    }

    /**
     * @return array{features: list<string>, providers: list<string>}
     */
    private function facets(): array
    {
        $table = UsageLogDefinition::ENTITY_NAME;

        try {
            /** @var list<string|null> $features */
            $features = $this->connection->fetchFirstColumn(
                "SELECT DISTINCT `feature` FROM `{$table}` WHERE `feature` IS NOT NULL AND `feature` != '' ORDER BY `feature` ASC"
            );
            /** @var list<string|null> $providers */
            $providers = $this->connection->fetchFirstColumn(
                "SELECT DISTINCT `provider` FROM `{$table}` WHERE `provider` IS NOT NULL AND `provider` != '' ORDER BY `provider` ASC"
            );
        } catch (\Throwable) {
            return ['features' => [], 'providers' => []];
        }

        return [
            'features' => array_values(array_filter($features, static fn ($v) => \is_string($v) && $v !== '')),
            'providers' => array_values(array_filter($providers, static fn ($v) => \is_string($v) && $v !== '')),
        ];
    }

    private function retentionDays(): int
    {
        return max(0, $this->systemConfigService->getInt('FroshAI.config.usageRetentionDays'));
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(): array
    {
        $table = UsageLogDefinition::ENTITY_NAME;

        try {
            /** @var array<string, mixed>|false $row */
            $row = $this->connection->fetchAssociative(<<<SQL
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                    COALESCE(SUM(prompt_tokens), 0) AS promptTokens,
                    COALESCE(SUM(completion_tokens), 0) AS completionTokens,
                    COALESCE(SUM(total_tokens), 0) AS totalTokens,
                    COALESCE(AVG(duration_ms), 0) AS avgDurationMs
                FROM `{$table}`
            SQL);
        } catch (\Throwable) {
            return [
                'total' => 0,
                'success' => 0,
                'failed' => 0,
                'promptTokens' => 0,
                'completionTokens' => 0,
                'totalTokens' => 0,
                'avgDurationMs' => 0.0,
            ];
        }

        if ($row === false) {
            $row = [];
        }

        return [
            'total' => (int) ($row['total'] ?? 0),
            'success' => (int) ($row['success'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'promptTokens' => (int) ($row['promptTokens'] ?? 0),
            'completionTokens' => (int) ($row['completionTokens'] ?? 0),
            'totalTokens' => (int) ($row['totalTokens'] ?? 0),
            'avgDurationMs' => round((float) ($row['avgDurationMs'] ?? 0), 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(UsageLogEntity $entity): array
    {
        return [
            'id' => $entity->getId(),
            'type' => $entity->getType(),
            'status' => $entity->getStatus(),
            'provider' => $entity->getProvider(),
            'model' => $entity->getModel(),
            'capability' => $entity->getCapability(),
            'feature' => $entity->getFeature(),
            'extension' => $entity->getSourceExtension(),
            'sourceExtension' => $entity->getSourceExtension(),
            'entity' => $entity->getEntity(),
            'entityId' => $entity->getEntityId(),
            'durationMs' => $entity->getDurationMs(),
            'promptTokens' => $entity->getPromptTokens(),
            'completionTokens' => $entity->getCompletionTokens(),
            'totalTokens' => $entity->getTotalTokens(),
            'errorMessage' => $entity->getErrorMessage(),
            'metadata' => $entity->getMetadata(),
            'createdAt' => $entity->getCreatedAt()?->format(\DATE_ATOM),
        ];
    }
}
