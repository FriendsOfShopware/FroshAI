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
use Frosh\AI\Feature\ProductCopy\ProductCopySupport;
use Frosh\AI\Feature\ProductCopy\ProductTitleGenerator;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionToneStore;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

final class ProductTitleGeneratorTest extends TestCase
{
    public function testThrowsWhenNoSeedData(): void
    {
        $generator = $this->createGenerator(true, true, 'Title');

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('product data');

        $generator->generate([]);
    }

    public function testGeneratesTitleFromDescription(): void
    {
        $generator = $this->createGenerator(true, true, "  \"Red Running Shoe\"  ");

        $result = $generator->generate([
            'existingDescription' => '<p>Lightweight runners for asphalt.</p>',
            'manufacturer' => 'Acme',
            'language' => 'en-GB',
            'languageName' => 'English',
            'tone' => 'professional',
        ]);

        static::assertSame('Red Running Shoe', $result['title']);
        static::assertSame('openai', $result['provider']);
        static::assertSame('en-GB', $result['language']);
        static::assertTrue($generator->isEnabled());
    }

    public function testFeatureFlagOff(): void
    {
        $generator = $this->createGenerator(true, true, 'X', productTitleEnabled: false);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('disabled');

        $generator->generate(['name' => 'Old']);
    }

    private function createGenerator(
        bool $featuresEnabled,
        bool $available,
        string $content,
        bool $productTitleEnabled = true,
    ): ProductTitleGenerator {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static fn (string $key): bool => $key === 'FroshAI.config.featuresEnabled' ? $featuresEnabled : false,
        );
        $config->method('getString')->willReturn('professional');
        $config->method('get')->willReturnCallback(
            static function (string $key) use ($productTitleEnabled): mixed {
                return match ($key) {
                    'FroshAI.config.featureProductTitle' => $productTitleEnabled,
                    default => null,
                };
            },
        );

        $empty = new EntitySearchResult(
            'language',
            0,
            new EntityCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext(),
        );
        $languageRepository = $this->createMock(EntityRepository::class);
        $languageRepository->method('search')->willReturn($empty);

        $toneStore = new ProductDescriptionToneStore($config);
        $support = new ProductCopySupport($languageRepository, $toneStore);

        return new ProductTitleGenerator(
            $this->createAiClient($available, $content),
            new FeatureFlags($config),
            $support,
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
                return [Capability::TextGeneration];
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
