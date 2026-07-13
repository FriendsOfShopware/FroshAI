<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Client;

use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Client\ModelResolver;
use Frosh\AI\Client\ProviderRegistry;
use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Model\ModelInfo;
use Frosh\AI\Model\ModelPreference;
use Frosh\AI\Model\ProviderDescriptor;
use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpointStore;
use Frosh\AI\Request\ChatRequest;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;

final class ModelResolverTest extends TestCase
{
    public function testResolvesExplicitProviderAndModel(): void
    {
        $resolver = $this->resolver([
            $this->provider('openai', configured: true, capabilities: [Capability::TextGeneration, Capability::ImageGeneration]),
        ]);

        $resolved = $resolver->resolve(new ChatRequest(
            messages: [ChatMessage::user('x')],
            model: 'gpt-4o',
            provider: 'openai',
        ));

        static::assertSame('openai', $resolved['provider']);
        static::assertSame('gpt-4o', $resolved['model']);
        static::assertSame('text_generation', $resolved['capability']);
    }

    public function testResolvesFirstConfiguredPreference(): void
    {
        $resolver = $this->resolver([
            $this->provider('anthropic', configured: false),
            $this->provider('openai', configured: true),
        ]);

        $resolved = $resolver->resolve(new ChatRequest(
            messages: [ChatMessage::user('x')],
            preferences: ModelPreference::of([
                ['anthropic', 'claude-sonnet-4-6'],
                ['openai', 'gpt-4o'],
            ]),
        ));

        static::assertSame(['provider' => 'openai', 'model' => 'gpt-4o', 'capability' => 'text_generation'], $resolved);
    }

    public function testSkipsPreferenceWhenCatalogModelLacksCapability(): void
    {
        $catalog = $this->createMock(ModelCatalogInterface::class);
        $catalog->method('getModel')->willReturnCallback(
            static function (string $providerId, string $modelId): ?ModelInfo {
                if ($providerId === 'openai' && $modelId === 'gpt-4o') {
                    return new ModelInfo(
                        providerId: 'openai',
                        id: 'gpt-4o',
                        name: 'GPT-4o',
                        description: null,
                        family: null,
                        capabilities: [Capability::TextGeneration],
                        inputModalities: ['text'],
                        outputModalities: ['text'],
                        contextLimit: null,
                        outputLimit: null,
                        inputCostPerMillion: null,
                        outputCostPerMillion: null,
                        openWeights: false,
                        releaseDate: null,
                        knowledgeCutoff: null,
                    );
                }

                return null;
            },
        );

        $resolver = $this->resolver(
            [
                $this->provider('openai', configured: true, capabilities: [
                    Capability::TextGeneration,
                    Capability::ImageGeneration,
                ], defaultModel: 'gpt-image-1'),
            ],
            catalog: $catalog,
            configMap: [
                'FroshAI.config.defaultImageProvider' => 'openai',
                'FroshAI.config.defaultImageModel' => 'gpt-image-1',
            ],
        );

        $resolved = $resolver->resolve(new ChatRequest(
            messages: [ChatMessage::user('x')],
            preferences: ModelPreference::of([
                ['openai', 'gpt-4o'], // text-only in catalog
            ]),
            capability: Capability::ImageGeneration,
        ));

        // Preference skipped; shop image default wins.
        static::assertSame('openai', $resolved['provider']);
        static::assertSame('gpt-image-1', $resolved['model']);
        static::assertSame('image_generation', $resolved['capability']);
    }

    public function testUsesShopTextDefault(): void
    {
        $resolver = $this->resolver(
            [
                $this->provider('openai', configured: true),
                $this->provider('compat.ollama', configured: true, defaultModel: 'llama3.2'),
            ],
            configMap: [
                'FroshAI.config.defaultTextProvider' => 'compat.ollama',
                'FroshAI.config.defaultTextModel' => 'llama3.2',
            ],
        );

        $resolved = $resolver->resolve(new ChatRequest(
            messages: [ChatMessage::user('x')],
        ));

        static::assertSame('compat.ollama', $resolved['provider']);
        static::assertSame('llama3.2', $resolved['model']);
    }

    public function testThrowsWhenExplicitProviderNotConfigured(): void
    {
        $resolver = $this->resolver([
            $this->provider('openai', configured: false),
        ]);

        $this->expectException(ProviderNotConfiguredException::class);

        $resolver->resolve(new ChatRequest(
            messages: [ChatMessage::user('x')],
            provider: 'openai',
        ));
    }

    public function testThrowsWhenNothingAvailable(): void
    {
        $resolver = $this->resolver([
            $this->provider('openai', configured: false),
        ]);

        $this->expectException(NoProviderAvailableException::class);

        $resolver->resolve(new ChatRequest(messages: [ChatMessage::user('x')]));
    }

    /**
     * @param list<AiProviderInterface> $providers
     * @param array<string, string> $configMap
     */
    private function resolver(
        array $providers,
        ?ModelCatalogInterface $catalog = null,
        array $configMap = [],
    ): ModelResolver {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturnCallback(
            static function (string $key) use ($configMap): string {
                return $configMap[$key] ?? '';
            },
        );

        $store = new OpenAiCompatibleEndpointStore($config, new SecretEncryptor('test'));
        $registry = new ProviderRegistry($providers, $store, new MockHttpClient());
        $defaults = new CapabilityDefaultsStore($config);
        $catalog ??= $this->createMock(ModelCatalogInterface::class);
        $catalog->method('getModel')->willReturn(null);

        return new ModelResolver($registry, $defaults, $catalog);
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function provider(
        string $id,
        bool $configured,
        array $capabilities = [Capability::TextGeneration],
        string $defaultModel = 'gpt-4o',
    ): AiProviderInterface {
        return new class($id, $configured, $capabilities, $defaultModel) implements AiProviderInterface {
            /**
             * @param list<Capability> $capabilities
             */
            public function __construct(
                private string $id,
                private bool $configured,
                private array $capabilities,
                private string $defaultModel,
            ) {
            }

            public function getId(): string
            {
                return $this->id;
            }

            public function getName(): string
            {
                return $this->id;
            }

            public function isConfigured(?string $salesChannelId = null): bool
            {
                return $this->configured;
            }

            public function getClient(): LlmClientInterface
            {
                throw new \LogicException('not needed');
            }

            public function getCapabilities(): array
            {
                return $this->capabilities;
            }

            public function getDescriptor(): ProviderDescriptor
            {
                $modelsDev = str_starts_with($this->id, 'compat.') ? null : $this->id;

                return new ProviderDescriptor(
                    $this->id,
                    $this->id,
                    'test',
                    modelsDevId: $modelsDev,
                    capabilityLabels: array_map(
                        static fn (Capability $c): string => $c->value,
                        $this->capabilities,
                    ),
                );
            }

            public function getAdminStatus(?string $salesChannelId = null): array
            {
                return [
                    'configured' => $this->configured,
                    'summary' => $this->id,
                    'defaultModel' => $this->defaultModel,
                ];
            }
        };
    }
}
