<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Client;

use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Client\AiClient;
use Frosh\AI\Client\ModelResolver;
use Frosh\AI\Client\ProviderRegistry;
use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Event\AiChatAfterEvent;
use Frosh\AI\Event\AiChatBeforeEvent;
use Frosh\AI\Event\AiChatFailedEvent;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

final class AiClientTest extends TestCase
{
    public function testChatDispatchesBeforeAndAfterEvents(): void
    {
        $dispatcher = new EventDispatcher();
        $beforeSeen = false;
        $afterSeen = false;

        $dispatcher->addListener(AiChatBeforeEvent::class, static function (AiChatBeforeEvent $event) use (&$beforeSeen): void {
            $beforeSeen = true;
            $req = $event->getRequest();
            $event->setRequest(new ChatRequest(
                messages: $req->messages,
                model: 'gpt-4o',
                provider: 'openai',
                metadata: array_merge($req->metadata, ['mutated' => true]),
            ));
        });

        $dispatcher->addListener(AiChatAfterEvent::class, static function (AiChatAfterEvent $event) use (&$afterSeen): void {
            $afterSeen = true;
            static::assertTrue($event->getRequest()->metadata['mutated'] ?? false);
            static::assertSame('ok', $event->getResponse()->content);
            static::assertGreaterThanOrEqual(0.0, $event->getDurationMs());
        });

        $llm = new class implements LlmClientInterface {
            public function chat(ChatRequest $request): ChatResponse
            {
                return new ChatResponse('ok', 'openai', 'gpt-4o');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                throw new \LogicException('not used');
            }
        };

        $client = $this->createAiClient($dispatcher, $llm, configured: true);
        $response = $client->chat(new ChatRequest(
            messages: [ChatMessage::user('hi')],
            provider: 'openai',
            model: 'gpt-4o',
        ));

        static::assertTrue($beforeSeen);
        static::assertTrue($afterSeen);
        static::assertSame('ok', $response->content);
        static::assertTrue($client->isAvailable());
    }

    public function testChatDispatchesFailedEvent(): void
    {
        $dispatcher = new EventDispatcher();
        $failedSeen = false;

        $dispatcher->addListener(AiChatFailedEvent::class, static function (AiChatFailedEvent $event) use (&$failedSeen): void {
            $failedSeen = true;
            static::assertSame('boom', $event->getException()->getMessage());
        });

        $llm = new class implements LlmClientInterface {
            public function chat(ChatRequest $request): ChatResponse
            {
                throw new \RuntimeException('boom');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                throw new \LogicException('not used');
            }
        };

        $client = $this->createAiClient($dispatcher, $llm, configured: true);

        try {
            $client->chat(new ChatRequest(
                messages: [ChatMessage::user('hi')],
                provider: 'openai',
                model: 'gpt-4o',
            ));
            static::fail('Expected exception');
        } catch (\RuntimeException $e) {
            static::assertSame('boom', $e->getMessage());
        }

        static::assertTrue($failedSeen);
    }

    private function createAiClient(
        EventDispatcher $dispatcher,
        LlmClientInterface $llm,
        bool $configured,
    ): AiClient {
        $provider = new class($llm, $configured) implements AiProviderInterface {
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
                return ['configured' => $this->configured, 'summary' => 'test'];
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
            $dispatcher,
            new FeatureFlags($config),
        );
    }
}
