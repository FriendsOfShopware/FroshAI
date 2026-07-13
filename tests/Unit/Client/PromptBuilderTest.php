<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Client;

use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Client\AiClient;
use Frosh\AI\Client\ModelResolver;
use Frosh\AI\Client\PromptBuilder;
use Frosh\AI\Client\ProviderRegistry;
use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Enum\MessageRole;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\GeneratedImage;
use Frosh\AI\Response\ImageResponse;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

final class PromptBuilderTest extends TestCase
{
    public function testBuildAssemblesRequest(): void
    {
        $ai = $this->createAiClient();
        $request = $ai->prompt('Hello')
            ->system('You are helpful')
            ->prefer('openai', 'gpt-4o')
            ->prefer('anthropic', 'claude-sonnet-4-6')
            ->temperature(0.3)
            ->maxTokens(100)
            ->withMetadata(['feature' => 'title-generation'])
            ->build();

        static::assertCount(2, $request->messages);
        static::assertSame(MessageRole::System, $request->messages[0]->role);
        static::assertSame(MessageRole::User, $request->messages[1]->role);
        static::assertSame(0.3, $request->temperature);
        static::assertSame(100, $request->maxTokens);
        static::assertSame('title-generation', $request->metadata['feature']);
        static::assertSame(
            [
                ['provider' => 'openai', 'model' => 'gpt-4o'],
                ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6'],
            ],
            $request->preferences->entries,
        );
        static::assertSame(Capability::TextGeneration, $request->capability);
    }

    public function testRequireCapabilitySetsRequestCapability(): void
    {
        $request = $this->createAiClient()->prompt('x')
            ->requireCapability(Capability::ImageGeneration)
            ->build();

        static::assertSame(Capability::ImageGeneration, $request->capability);
    }

    public function testGenerateTextDelegatesToClient(): void
    {
        $llm = new class implements LlmClientInterface {
            public function chat(ChatRequest $request): ChatResponse
            {
                return new ChatResponse(
                    content: 'Generated title',
                    providerId: 'openai',
                    model: 'gpt-4o',
                );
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
                return ['configured' => true, 'summary' => 'test'];
            }
        };

        $ai = $this->createAiClient([$provider]);

        $text = $ai->prompt('body')
            ->system('title only')
            ->prefer('openai', 'gpt-4o')
            ->generateText();

        static::assertSame('Generated title', $text);
    }

    public function testEmptyMessagesThrows(): void
    {
        $builder = new PromptBuilder($this->createAiClient());

        $this->expectException(\InvalidArgumentException::class);
        $builder->build();
    }

    public function testGenerateImageBuildsImageRequest(): void
    {
        $llm = new class implements LlmClientInterface {
            public ?ImageRequest $seen = null;

            public function chat(ChatRequest $request): ChatResponse
            {
                throw new \LogicException('not used');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                $this->seen = $request;

                return new ImageResponse(
                    images: [new GeneratedImage(b64Json: 'aaa')],
                    providerId: 'openai',
                    model: 'gpt-image-1',
                );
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
                return [Capability::TextGeneration, Capability::ImageGeneration];
            }

            public function getDescriptor(): ProviderDescriptor
            {
                return new ProviderDescriptor('openai', 'OpenAI', 'test');
            }

            public function getAdminStatus(?string $salesChannelId = null): array
            {
                return ['configured' => true, 'summary' => 'test'];
            }
        };

        $response = $this->createAiClient([$provider])->prompt('A red shoe')
            ->prefer('openai', 'gpt-image-1')
            ->imageSize('1024x1024')
            ->generateImage();

        static::assertFalse($response->isEmpty());
        static::assertSame('aaa', $response->first()?->b64Json);
        static::assertSame('A red shoe', $llm->seen?->prompt);
        static::assertSame('1024x1024', $llm->seen?->size);
        static::assertSame(Capability::ImageGeneration, $llm->seen?->capability);
    }

    /**
     * @param list<\Frosh\AI\Contract\AiProviderInterface> $providers
     */
    private function createAiClient(array $providers = []): AiClient
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturn('');
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn(null);
        $store = new OpenAiCompatibleEndpointStore($config, new SecretEncryptor('test'));
        $registry = new ProviderRegistry($providers, $store, new MockHttpClient());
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
