<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Message;

use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Client\AiClient;
use Frosh\AI\Client\ModelResolver;
use Frosh\AI\Client\ProviderRegistry;
use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Entity\BulkJob\BulkJobEntity;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionGenerator;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionToneStore;
use Frosh\AI\Message\BulkGenerateHandler;
use Frosh\AI\Message\BulkGenerateMessage;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Event\NestedEventCollection;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

final class BulkGenerateHandlerTest extends TestCase
{
    public function testProcessesEachProductAndMarksJobCompleted(): void
    {
        $job = $this->createJob('job-1', ['p1', 'p2']);

        $jobUpdates = [];
        $bulkJobRepository = $this->createMock(EntityRepository::class);
        $bulkJobRepository->method('search')->willReturn($this->searchResult('frosh_ai_bulk_job', [$job], ['job-1']));
        $bulkJobRepository->method('update')->willReturnCallback(
            function (array $data, Context $context) use (&$jobUpdates) {
                $jobUpdates[] = $data;

                return self::writtenEvent();
            },
        );

        $productUpdates = [];
        $productRepository = $this->createMock(EntityRepository::class);
        $productRepository->method('search')->willReturnCallback(
            fn (Criteria $criteria): EntitySearchResult => $this->searchResult(
                'product',
                [$this->createProduct($criteria->getIds()[0])],
                $criteria->getIds(),
            ),
        );
        $productRepository->method('update')->willReturnCallback(
            function (array $data, Context $context) use (&$productUpdates) {
                $productUpdates[] = $data;

                return self::writtenEvent();
            },
        );

        $handler = new BulkGenerateHandler(
            $bulkJobRepository,
            $productRepository,
            $this->createGenerator(),
            new NullLogger(),
        );
        $handler(new BulkGenerateMessage('job-1'));

        static::assertCount(2, $productUpdates);
        static::assertSame('p1', $productUpdates[0][0]['id']);
        static::assertSame('<p>Description for p1</p>', $productUpdates[0][0]['description']);
        static::assertSame('p2', $productUpdates[1][0]['id']);

        // First update sets status to running, then one per product, then the final status.
        static::assertSame('running', $jobUpdates[0][0]['status']);

        $final = end($jobUpdates);
        static::assertSame('completed', $final[0]['status']);
        static::assertSame(2, $final[0]['processed']);
        static::assertSame(2, $final[0]['succeeded']);
        static::assertSame(0, $final[0]['failed']);
        static::assertSame([], $final[0]['errors']);
    }

    public function testGeneratorFailureRecordsErrorAndStillCompletesJob(): void
    {
        $job = $this->createJob('job-2', ['p1', 'p2']);

        $jobUpdates = [];
        $bulkJobRepository = $this->createMock(EntityRepository::class);
        $bulkJobRepository->method('search')->willReturn($this->searchResult('frosh_ai_bulk_job', [$job], ['job-2']));
        $bulkJobRepository->method('update')->willReturnCallback(
            function (array $data, Context $context) use (&$jobUpdates) {
                $jobUpdates[] = $data;

                return self::writtenEvent();
            },
        );

        $productUpdates = [];
        $productRepository = $this->createMock(EntityRepository::class);
        $productRepository->method('search')->willReturnCallback(
            fn (Criteria $criteria): EntitySearchResult => $this->searchResult(
                'product',
                [$this->createProduct($criteria->getIds()[0])],
                $criteria->getIds(),
            ),
        );
        $productRepository->method('update')->willReturnCallback(
            function (array $data, Context $context) use (&$productUpdates) {
                $productUpdates[] = $data;

                return self::writtenEvent();
            },
        );

        $handler = new BulkGenerateHandler(
            $bulkJobRepository,
            $productRepository,
            $this->createGenerator(failForProductId: 'p1'),
            new NullLogger(),
        );
        $handler(new BulkGenerateMessage('job-2'));

        static::assertCount(1, $productUpdates);
        static::assertSame('p2', $productUpdates[0][0]['id']);

        $final = end($jobUpdates);
        static::assertSame('completed', $final[0]['status']);
        static::assertSame(2, $final[0]['processed']);
        static::assertSame(1, $final[0]['succeeded']);
        static::assertSame(1, $final[0]['failed']);
        static::assertSame([['entityId' => 'p1', 'message' => 'AI exploded']], $final[0]['errors']);
    }

    public function testMissingJobIsSkipped(): void
    {
        $bulkJobRepository = $this->createMock(EntityRepository::class);
        $bulkJobRepository->method('search')->willReturn($this->searchResult('frosh_ai_bulk_job', [], ['missing']));
        $bulkJobRepository->expects(static::never())->method('update');

        $productRepository = $this->createMock(EntityRepository::class);
        $productRepository->expects(static::never())->method('search');

        $handler = new BulkGenerateHandler(
            $bulkJobRepository,
            $productRepository,
            $this->createGenerator(),
            new NullLogger(),
        );
        $handler(new BulkGenerateMessage('missing'));

        static::assertTrue(true); // no exception
    }

    /**
     * @param list<string> $productIds
     */
    private function createJob(string $id, array $productIds): BulkJobEntity
    {
        $job = new BulkJobEntity();
        $job->setId($id);
        $job->setUniqueIdentifier($id);
        $job->setType('product-description');
        $job->setStatus('queued');
        $job->setTotal(\count($productIds));
        $job->setEntityIds($productIds);
        $job->setErrors([]);
        $job->setContext(['tone' => 'professional']);

        return $job;
    }

    private function createProduct(string $id): ProductEntity
    {
        $product = new ProductEntity();
        $product->setId($id);
        $product->setUniqueIdentifier($id);
        $product->setName('Product ' . $id);
        $product->setProductNumber('SW-' . $id);

        return $product;
    }

    /**
     * @param list<object> $entities
     * @param list<string> $ids
     */
    private function searchResult(string $entity, array $entities, array $ids): EntitySearchResult
    {
        return new EntitySearchResult(
            $entity,
            \count($entities),
            new EntityCollection($entities),
            null,
            new Criteria($ids),
            Context::createDefaultContext(),
        );
    }

    /**
     * Builds a real generator (final, cannot be doubled) backed by a fake LLM
     * that echoes the product id from request metadata — or throws for one id.
     */
    private function createGenerator(?string $failForProductId = null): ProductDescriptionGenerator
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static fn (string $key): bool => $key === 'FroshAI.config.featuresEnabled',
        );
        $config->method('getString')->willReturnCallback(
            static fn (string $key): string => $key === 'FroshAI.config.productDescriptionDefaultTone' ? 'professional' : '',
        );
        // null = per-feature defaults to on
        $config->method('get')->willReturn(null);

        $emptyLanguages = new EntitySearchResult(
            'language',
            0,
            new EntityCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext(),
        );
        $languageRepository = $this->createMock(EntityRepository::class);
        $languageRepository->method('search')->willReturn($emptyLanguages);

        return new ProductDescriptionGenerator(
            $this->createAiClient($config, $failForProductId),
            $config,
            $languageRepository,
            new ProductDescriptionToneStore($config),
            new FeatureFlags($config),
        );
    }

    private function createAiClient(SystemConfigService $config, ?string $failForProductId): AiClient
    {
        $llm = new class($failForProductId) implements LlmClientInterface {
            public function __construct(private ?string $failForProductId)
            {
            }

            public function chat(ChatRequest $request): ChatResponse
            {
                $productId = (string) ($request->metadata['entityId'] ?? '');
                if ($productId !== '' && $productId === $this->failForProductId) {
                    throw new \RuntimeException('AI exploded');
                }

                return new ChatResponse('<p>Description for ' . $productId . '</p>', 'openai', 'gpt-4o');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                throw new \LogicException('not used');
            }
        };

        $provider = new class($llm) implements AiProviderInterface {
            public function __construct(private LlmClientInterface $client)
            {
            }

            public function getId(): string
            {
                return 'openai';
            }

            public function getName(): string
            {
                return 'OpenAI';
            }

            public function isConfigured(?string $salesChannelId = null): bool
            {
                return true;
            }

            public function getClient(): LlmClientInterface
            {
                return $this->client;
            }

            public function getCapabilities(): array
            {
                return [Capability::TextGeneration];
            }

            public function getDescriptor(): ProviderDescriptor
            {
                return new ProviderDescriptor('openai', 'OpenAI', 'test');
            }

            public function getAdminStatus(?string $salesChannelId = null): array
            {
                return ['configured' => true, 'summary' => 'test', 'defaultModel' => 'gpt-4o'];
            }
        };

        $store = new OpenAiCompatibleEndpointStore($config, new SecretEncryptor('test'));
        $registry = new ProviderRegistry([$provider], $store, new MockHttpClient());
        $catalog = $this->createMock(ModelCatalogInterface::class);
        $catalog->method('getModel')->willReturn(null);

        return new AiClient(
            $registry,
            new ModelResolver($registry, new CapabilityDefaultsStore($config), $catalog),
            $catalog,
            new EventDispatcher(),
            new FeatureFlags($config),
        );
    }

    private static function writtenEvent(): EntityWrittenContainerEvent
    {
        return new EntityWrittenContainerEvent(
            Context::createDefaultContext(),
            new NestedEventCollection(),
            [],
        );
    }
}
