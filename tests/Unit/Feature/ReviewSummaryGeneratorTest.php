<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Feature;

use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Client\AiClient;
use Frosh\AI\Client\ModelResolver;
use Frosh\AI\Client\ProviderRegistry;
use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use Frosh\AI\Feature\ReviewSummary\ReviewSummaryGenerator;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\Aggregate\ProductReview\ProductReviewEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

final class ReviewSummaryGeneratorTest extends TestCase
{
    public function testThrowsWhenFeaturesDisabled(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: false,
            featureOn: true,
            available: true,
            content: '{}',
        );

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('disabled');

        $generator->summarize('product-1');
    }

    public function testThrowsWhenFeatureFlagOff(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            featureOn: false,
            available: true,
            content: '{}',
        );

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('Review summary generation is disabled');

        $generator->summarize('product-1');
    }

    public function testThrowsWhenNoProviderAvailable(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            featureOn: true,
            available: false,
            content: '{}',
        );

        $this->expectException(AiException::class);

        $generator->summarize('product-1');
    }

    public function testThrowsWhenNoApprovedReviews(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            featureOn: true,
            available: true,
            content: '{}',
            reviews: [],
        );

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('no approved reviews');

        $generator->summarize('product-1');
    }

    public function testThrowsOnInvalidStructuredOutput(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            featureOn: true,
            available: true,
            content: 'not json at all',
        );

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('invalid review summary');

        $generator->summarize('product-1');
    }

    public function testReturnsStructuredSummary(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            featureOn: true,
            available: true,
            content: json_encode([
                'summary' => 'Customers love the fit, some complain about laces.',
                'pros' => ['Great fit', 'Lightweight'],
                'cons' => ['Laces wear out fast'],
                'themes' => ['fit', 'durability'],
                'reviewCount' => 2,
                'averageRating' => 4.25,
            ], \JSON_THROW_ON_ERROR),
        );

        $result = $generator->summarize('product-1');

        static::assertSame('Customers love the fit, some complain about laces.', $result['summary']);
        static::assertSame(['Great fit', 'Lightweight'], $result['pros']);
        static::assertSame(['Laces wear out fast'], $result['cons']);
        static::assertSame(['fit', 'durability'], $result['themes']);
        static::assertSame(2, $result['reviewCount']);
        static::assertSame(4.25, $result['averageRating']);
        static::assertSame('openai', $result['provider']);
        static::assertSame('gpt-4o', $result['model']);
    }

    public function testIsEnabledReflectsFlagsAndAvailability(): void
    {
        $enabled = $this->createGenerator(
            featuresEnabled: true,
            featureOn: true,
            available: true,
            content: '{}',
        );
        static::assertTrue($enabled->isEnabled());

        $noProvider = $this->createGenerator(
            featuresEnabled: true,
            featureOn: true,
            available: false,
            content: '{}',
        );
        static::assertFalse($noProvider->isEnabled());
    }

    /**
     * @param list<array{points: float|null, title: string, content: string}>|null $reviews
     */
    private function createGenerator(
        bool $featuresEnabled,
        bool $featureOn,
        bool $available,
        string $content,
        ?array $reviews = null,
    ): ReviewSummaryGenerator {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static function (string $key) use ($featuresEnabled): bool {
                return $key === 'FroshAI.config.featuresEnabled' ? $featuresEnabled : false;
            },
        );
        $config->method('getString')->willReturn('');
        $config->method('get')->willReturnCallback(
            static function (string $key) use ($featureOn): mixed {
                // null = per-feature defaults to on; explicit bool for our feature
                return $key === FeatureId::ReviewSummary->configKey() ? $featureOn : null;
            },
        );

        if ($reviews === null) {
            $reviews = [
                ['points' => 5.0, 'title' => 'Perfect fit', 'content' => 'These shoes fit like a glove and are super light.'],
                ['points' => 3.5, 'title' => 'Good but laces', 'content' => 'Comfortable, but the laces frayed after two weeks.'],
            ];
        }

        $entities = [];
        foreach ($reviews as $index => $row) {
            $review = new ProductReviewEntity();
            $review->setUniqueIdentifier('review-' . $index);
            $review->setPoints($row['points']);
            $review->setTitle($row['title']);
            $review->setContent($row['content']);
            $entities[] = $review;
        }

        $searchResult = new EntitySearchResult(
            'product_review',
            \count($entities),
            new EntityCollection($entities),
            null,
            new Criteria(),
            Context::createDefaultContext(),
        );

        $reviewRepository = $this->createMock(EntityRepository::class);
        $reviewRepository->method('search')->willReturn($searchResult);

        return new ReviewSummaryGenerator(
            $this->createAiClient($available, $content),
            $config,
            $reviewRepository,
            new FeatureFlags($config),
        );
    }

    private function createAiClient(bool $available, string $content): AiClient
    {
        $llm = new class($content) implements LlmClientInterface {
            public function __construct(private string $content)
            {
            }

            public function chat(ChatRequest $request): ChatResponse
            {
                return new ChatResponse($this->content, 'openai', 'gpt-4o');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                throw new \LogicException('not used');
            }
        };

        $provider = new class($llm, $available) implements AiProviderInterface {
            public function __construct(
                private LlmClientInterface $client,
                private bool $configured,
            ) {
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
                return $this->configured;
            }

            public function getClient(): LlmClientInterface
            {
                return $this->client;
            }

            public function getCapabilities(): array
            {
                return [Capability::TextGeneration, Capability::StructuredOutput];
            }

            public function getDescriptor(): ProviderDescriptor
            {
                return new ProviderDescriptor('openai', 'OpenAI', 'test');
            }

            public function getAdminStatus(?string $salesChannelId = null): array
            {
                return ['configured' => $this->configured, 'summary' => 'test', 'defaultModel' => 'gpt-4o'];
            }
        };

        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturn('');
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn(null);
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
}
