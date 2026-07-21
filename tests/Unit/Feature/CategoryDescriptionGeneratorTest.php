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
use Frosh\AI\Feature\CategoryDescription\CategoryDescriptionGenerator;
use Frosh\AI\Feature\FeatureFlags;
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
use Shopware\Core\System\Language\LanguageEntity;
use Shopware\Core\System\Locale\LocaleEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

final class CategoryDescriptionGeneratorTest extends TestCase
{
    public function testThrowsWhenFeaturesDisabled(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: false,
            available: true,
            content: '<p>x</p>',
        );

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('disabled');

        $generator->generate(['name' => 'Sneaker']);
    }

    public function testThrowsWhenNameMissing(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            available: true,
            content: '<p>x</p>',
        );

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('name');

        $generator->generate(['name' => '  ']);
    }

    public function testGenerateUsesToneInstructionAndLanguage(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            available: true,
            content: "```html\n<p>Great <script>alert(1)</script>category</p>\n```",
        );

        $result = $generator->generate([
            'name' => 'Running Shoes',
            'parentCategories' => ['Catalog', 'Shoes'],
            'keywords' => 'running, shoes, sport',
            'metaTitle' => 'Running Shoes',
            'metaDescription' => 'Shop running shoes',
            'tone' => 'casual',
            'languageId' => 'lang-de',
            'language' => 'de-DE',
            'languageName' => 'Deutsch',
            'categoryId' => 'abc',
        ]);

        static::assertSame('openai', $result['provider']);
        static::assertSame('gpt-4o', $result['model']);
        static::assertSame('de-DE', $result['language']);
        static::assertSame('Deutsch', $result['languageName']);
        static::assertSame('casual', $result['tone']);
        static::assertSame('Casual', $result['toneLabel']);
        static::assertStringContainsString('<p>Great category</p>', $result['description']);
        static::assertStringNotContainsString('script', $result['description']);
    }

    public function testResolvesLocaleFromLanguageId(): void
    {
        $locale = new LocaleEntity();
        $locale->setUniqueIdentifier('loc-1');
        $locale->setCode('fr-FR');

        $language = new LanguageEntity();
        $language->setUniqueIdentifier('lang-fr');
        $language->setId('lang-fr');
        $language->setName('Français');
        $language->setTranslationCode($locale);

        $result = new EntitySearchResult(
            'language',
            1,
            new EntityCollection([$language]),
            null,
            new Criteria(['lang-fr']),
            Context::createDefaultContext(),
        );

        $repo = $this->createMock(EntityRepository::class);
        $repo->method('search')->willReturn($result);

        $generator = $this->createGenerator(
            featuresEnabled: true,
            available: true,
            content: '<p>Chaussure</p>',
            languageRepository: $repo,
        );

        $out = $generator->generate([
            'name' => 'Sneaker',
            'languageId' => 'lang-fr',
        ]);

        static::assertSame('fr-FR', $out['language']);
        static::assertSame('Français', $out['languageName']);
    }

    public function testDefaultToneFromStore(): void
    {
        $generator = $this->createGenerator(
            featuresEnabled: true,
            available: true,
            content: '<p>x</p>',
            defaultTone: 'luxury',
        );

        static::assertSame('luxury', $generator->defaultTone());
        static::assertTrue($generator->isEnabled());
        static::assertNotEmpty($generator->availableTones());
    }

    private function createGenerator(
        bool $featuresEnabled,
        bool $available,
        string $content,
        string $defaultTone = 'professional',
        ?EntityRepository $languageRepository = null,
    ): CategoryDescriptionGenerator {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static function (string $key) use ($featuresEnabled): bool {
                return $key === 'FroshAI.config.featuresEnabled' ? $featuresEnabled : false;
            },
        );
        $config->method('getString')->willReturnCallback(
            static function (string $key) use ($defaultTone): string {
                return match ($key) {
                    'FroshAI.config.productDescriptionDefaultTone' => $defaultTone,
                    default => '',
                };
            },
        );
        // null = per-feature defaults to on
        $config->method('get')->willReturn(null);

        if ($languageRepository === null) {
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
        }

        $toneStore = new ProductDescriptionToneStore($config);
        $featureFlags = new FeatureFlags($config);

        return new CategoryDescriptionGenerator(
            $this->createAiClient($available, $content),
            $config,
            $languageRepository,
            $toneStore,
            $featureFlags,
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
