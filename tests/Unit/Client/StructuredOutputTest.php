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

final class StructuredOutputTest extends TestCase
{
    private const SCHEMA = [
        'name' => 'product_summary',
        'schema' => [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['title'],
        ],
    ];

    public function testSchemaIsPassedThroughToChatRequest(): void
    {
        $seen = null;
        $llm = $this->llmReturning('{"title":"Shoe","tags":["red","sport"]}', $seen);

        $client = $this->createAiClient($llm);
        $result = $client->chatStructured(
            [ChatMessage::user('Summarise the product')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertNotNull($seen);
        static::assertSame(self::SCHEMA, $seen->responseSchema);
        static::assertSame(Capability::StructuredOutput, $seen->capability);
        static::assertSame('openai', $seen->provider);
        static::assertSame('gpt-4o', $seen->model);
        static::assertTrue($result->isValid());
    }

    public function testCleanJsonIsDecoded(): void
    {
        $llm = $this->llmReturning('{"title":"Shoe","tags":["red"]}');

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertTrue($result->isValid());
        static::assertNull($result->error);
        static::assertSame(['title' => 'Shoe', 'tags' => ['red']], $result->data);
        static::assertSame('Shoe', $result->get('title'));
        static::assertSame('missing', $result->get('nope', 'missing'));
        static::assertInstanceOf(ChatResponse::class, $result->raw);
    }

    public function testFencedJsonIsDecoded(): void
    {
        $llm = $this->llmReturning("Here is the summary:\n```json\n{\"title\":\"Shoe\"}\n```\nHope that helps!");

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertTrue($result->isValid());
        static::assertSame(['title' => 'Shoe'], $result->data);
    }

    public function testJsonEmbeddedInProseIsExtracted(): void
    {
        $llm = $this->llmReturning('Sure! The result is {"title": "Shoe", "note": "a } brace"} — done.');

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertTrue($result->isValid());
        static::assertSame('a } brace', $result->data['note']);
    }

    public function testTopLevelArraySchemaAcceptsList(): void
    {
        $llm = $this->llmReturning('[{"title":"A"},{"title":"B"}]');

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            ['type' => 'array'],
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertTrue($result->isValid());
        static::assertCount(2, $result->data);
    }

    public function testInvalidJsonYieldsInvalidStructuredResponse(): void
    {
        $llm = $this->llmReturning('I cannot answer that.');

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertFalse($result->isValid());
        static::assertNotNull($result->error);
        static::assertSame([], $result->data);
        static::assertSame('I cannot answer that.', $result->raw->content);
    }

    public function testEmptyContentYieldsInvalidStructuredResponse(): void
    {
        $llm = $this->llmReturning('   ');

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertFalse($result->isValid());
        static::assertSame('Provider returned empty content.', $result->error);
    }

    public function testTopLevelTypeMismatchIsInvalid(): void
    {
        $llm = $this->llmReturning('[{"title":"Shoe"}]');

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA, // expects object at the top level
            ['provider' => 'openai', 'model' => 'gpt-4o'],
        );

        static::assertFalse($result->isValid());
        static::assertStringContainsString('object', (string) $result->error);
    }

    public function testFacadeRoutesToResolvedProvider(): void
    {
        $called = 0;
        $llm = new class($called) implements LlmClientInterface {
            private int $calls;

            public function __construct(int &$calls)
            {
                $this->calls = &$calls;
            }

            public function chat(ChatRequest $request): ChatResponse
            {
                ++$this->calls;

                return new ChatResponse('{"title":"Shoe"}', 'openai', 'gpt-4o');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                throw new \LogicException('not used');
            }
        };

        $result = $this->createAiClient($llm)->chatStructured(
            [ChatMessage::user('hi')],
            self::SCHEMA,
            ['provider' => 'openai', 'model' => 'gpt-4o', 'metadata' => ['feature' => 'test']],
        );

        static::assertSame(1, $called);
        static::assertSame('openai', $result->raw->providerId);
        static::assertTrue($result->isValid());
    }

    private function llmReturning(string $content, ?ChatRequest &$seen = null): LlmClientInterface
    {
        return new class($content, $seen) implements LlmClientInterface {
            private ?ChatRequest $seen;

            public function __construct(
                private string $content,
                ?ChatRequest &$seen,
            ) {
                $this->seen = &$seen;
            }

            public function chat(ChatRequest $request): ChatResponse
            {
                $this->seen = $request;

                return new ChatResponse($this->content, 'openai', 'gpt-4o');
            }

            public function generateImage(ImageRequest $request): ImageResponse
            {
                throw new \LogicException('not used');
            }
        };
    }

    private function createAiClient(LlmClientInterface $llm): AiClient
    {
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
                return [Capability::TextGeneration, Capability::StructuredOutput];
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
