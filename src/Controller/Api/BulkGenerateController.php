<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Client\AiClient;
use Frosh\AI\Entity\BulkJob\BulkJobEntity;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use Frosh\AI\Message\BulkGenerateMessage;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class BulkGenerateController extends AbstractController
{
    /**
     * @param EntityRepository<BulkJobEntity> $bulkJobRepository
     */
    public function __construct(
        private readonly EntityRepository $bulkJobRepository,
        private readonly MessageBusInterface $messageBus,
        private readonly FeatureFlags $featureFlags,
        private readonly AiClient $ai,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/bulk-generate',
        name: 'api.action.frosh_ai.product.bulk_generate',
        methods: ['POST'],
    )]
    public function enqueue(Request $request, Context $context): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        $productIds = $this->stringList($payload['productIds'] ?? null);
        if ($productIds === []) {
            return new JsonResponse(['success' => false, 'error' => 'productIds must be a non-empty list.'], 400);
        }

        if (!$this->featureFlags->isMasterEnabled()) {
            return new JsonResponse(['success' => false, 'error' => 'Frosh AI features are disabled. Enable them under Settings → Frosh AI.'], 400);
        }

        if (!$this->featureFlags->isFeatureFlagOn(FeatureId::BulkGeneration)) {
            return new JsonResponse(['success' => false, 'error' => 'Bulk generation is disabled. Enable it under Settings → Frosh AI → Features.'], 400);
        }

        if (!$this->ai->isAvailable()) {
            return new JsonResponse(['success' => false, 'error' => 'No AI provider is configured. Open Settings → Frosh AI.'], 400);
        }

        $jobContext = array_filter([
            'tone' => $payload['tone'] ?? null,
            'language' => $payload['language'] ?? null,
            'languageId' => $payload['languageId'] ?? null,
            'languageName' => $payload['languageName'] ?? null,
            'maxWords' => $payload['maxWords'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);

        $jobId = Uuid::randomHex();

        try {
            $this->bulkJobRepository->create([[
                'id' => $jobId,
                'type' => 'product-description',
                'status' => 'queued',
                'total' => \count($productIds),
                'processed' => 0,
                'succeeded' => 0,
                'failed' => 0,
                'entityIds' => $productIds,
                'errors' => [],
                'context' => $jobContext,
            ]], $context);

            $this->messageBus->dispatch(new BulkGenerateMessage($jobId));
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'jobId' => $jobId,
            'total' => \count($productIds),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/bulk-job/{jobId}',
        name: 'api.action.frosh_ai.bulk_job.status',
        methods: ['GET'],
    )]
    public function status(string $jobId, Context $context): JsonResponse
    {
        /** @var BulkJobEntity|null $job */
        $job = $this->bulkJobRepository->search(new Criteria([$jobId]), $context)->first();

        if ($job === null) {
            return new JsonResponse(['success' => false, 'error' => 'Bulk job not found.'], 404);
        }

        return new JsonResponse([
            'success' => true,
            'jobId' => $job->getId(),
            'type' => $job->getType(),
            'status' => $job->getStatus(),
            'total' => $job->getTotal(),
            'processed' => $job->getProcessed(),
            'succeeded' => $job->getSucceeded(),
            'failed' => $job->getFailed(),
            'errors' => $job->getErrors() ?? [],
        ]);
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $item) {
            if (!\is_string($item)) {
                continue;
            }
            $trimmed = trim($item);
            if ($trimmed !== '' && Uuid::isValid($trimmed)) {
                $out[] = $trimmed;
            }
        }

        return array_values(array_unique($out));
    }
}
