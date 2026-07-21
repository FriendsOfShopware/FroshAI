<?php declare(strict_types=1);

namespace Frosh\AI\Message;

use Frosh\AI\Entity\BulkJob\BulkJobEntity;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionGenerator;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Processes a queued bulk job: generates a description per product id and
 * writes it back to the product. One failing product does not abort the batch.
 */
#[AsMessageHandler]
final class BulkGenerateHandler
{
    /**
     * @param EntityRepository<BulkJobEntity> $bulkJobRepository
     * @param EntityRepository<ProductEntity> $productRepository
     */
    public function __construct(
        private readonly EntityRepository $bulkJobRepository,
        private readonly EntityRepository $productRepository,
        private readonly ProductDescriptionGenerator $generator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(BulkGenerateMessage $message): void
    {
        $context = Context::createDefaultContext();

        $job = $this->loadJob($message->getJobId(), $context);
        if ($job === null) {
            $this->logger->warning('Bulk job not found, skipping.', ['jobId' => $message->getJobId()]);

            return;
        }

        $entityIds = $job->getEntityIds() ?? [];
        $errors = $job->getErrors() ?? [];
        $generatorContext = $job->getContext() ?? [];

        $processed = $job->getProcessed();
        $succeeded = $job->getSucceeded();
        $failed = $job->getFailed();

        $this->persist($job->getId(), ['status' => 'running'], $context);

        foreach ($entityIds as $productId) {
            if (!\is_string($productId) || $productId === '') {
                continue;
            }

            try {
                $product = $this->loadProduct($productId, $context);
                if ($product === null) {
                    throw new \RuntimeException(\sprintf('Product %s not found.', $productId));
                }

                $result = $this->generator->generate(\array_merge($generatorContext, [
                    'productId' => $productId,
                    'name' => $product->getName(),
                    'productNumber' => $product->getProductNumber(),
                    'existingDescription' => $product->getDescription(),
                ]), $context);

                $this->productRepository->update([[
                    'id' => $productId,
                    'description' => $result['description'],
                ]], $context);

                ++$succeeded;
            } catch (\Throwable $e) {
                ++$failed;
                $errors[] = ['entityId' => $productId, 'message' => $e->getMessage()];
                $this->logger->error('Bulk generation failed for product.', [
                    'jobId' => $job->getId(),
                    'productId' => $productId,
                    'error' => $e->getMessage(),
                ]);
            }

            ++$processed;

            $this->persist($job->getId(), [
                'processed' => $processed,
                'succeeded' => $succeeded,
                'failed' => $failed,
                'errors' => $errors,
            ], $context);
        }

        $this->persist($job->getId(), [
            'status' => $succeeded > 0 ? 'completed' : 'failed',
            'processed' => $processed,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'errors' => $errors,
        ], $context);
    }

    private function loadJob(string $jobId, Context $context): ?BulkJobEntity
    {
        /** @var BulkJobEntity|null $job */
        $job = $this->bulkJobRepository->search(new Criteria([$jobId]), $context)->first();

        return $job;
    }

    private function loadProduct(string $productId, Context $context): ?ProductEntity
    {
        /** @var ProductEntity|null $product */
        $product = $this->productRepository->search(new Criteria([$productId]), $context)->first();

        return $product;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function persist(string $jobId, array $data, Context $context): void
    {
        $this->bulkJobRepository->update([\array_merge(['id' => $jobId], $data)], $context);
    }
}
