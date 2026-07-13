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
use Frosh\AI\Feature\ProductCopy\ProductSeoGenerator;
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

final class ProductSeoGeneratorTest extends TestCase
{
    public function testRequiresName(): void
    {
        $generator = $this->createGenerator('{}');

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('name');

        $generator->generate(['existingDescription' => 'Only desc']);
    }

    public function testParsesJsonAndNormalizesKeywords(): void
    {
        $json = <<<'JSON'
```json
{
  "metaTitle": "Red Sneaker | Acme",
  "metaDescription": "Lightweight red sneakers for everyday running.",
  "keywords": "sneaker, red, running; shoes",
  "ogTitle": "Red Sneaker",
  "ogDescription": "Run light with Acme."
}
```
JSON;

        $generator = $this->createGenerator($json);
        $result = $generator->generate([
            'name' => 'Red Sneaker',
            'manufacturer' => 'Acme',
            'language' => 'en-GB',
            'tone' => 'professional',
        ]);

        static::assertSame('Red Sneaker | Acme', $result['metaTitle']);
        static::assertStringContainsString('Lightweight', $result['metaDescription']);
        static::assertSame('sneaker, red, running, shoes', $result['keywords']);
        static::assertSame('Red Sneaker', $result['ogTitle']);
        static::assertSame('openai', $result['provider']);
    }

    public function testInvalidJsonThrows(): void
    {
        $generator = $this->createGenerator('not json at all');

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('JSON');

        $generator->generate(['name' => 'Sneaker']);
    }

    public function testCanSkipOpenGraph(): void
    {
        $json = json_encode([
            'metaTitle' => 'Title',
            'metaDescription' => 'Desc',
            'keywords' => 'a, b',
            'ogTitle' => 'OG',
            'ogDescription' => 'OG desc',
        ], \JSON_THROW_ON_ERROR);

        $generator = $this->createGenerator($json);
        $result = $generator->generate([
            'name' => 'Sneaker',
            'includeOpenGraph' => false,
        ]);

        static::assertSame('Title', $result['metaTitle']);
        static::assertSame('', $result['ogTitle']);
        static::assertSame('', $result['ogDescription']);
    }

    private function createGenerator(string $content): ProductSeoGenerator
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static fn (string $key): bool => $key === 'FroshAI.config.featuresEnabled',
        );
        $config->method('getString')->willReturn('professional');
        $config->method('get')->willReturn(null);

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

        return new ProductSeoGenerator(
            $this->createAiClient($content),
            new FeatureFlags($config),
            $support,
        );
    }

    private function createAiClient(string $content): AiClient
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
