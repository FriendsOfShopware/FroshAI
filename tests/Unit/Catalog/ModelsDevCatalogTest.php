<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Catalog;

use Frosh\AI\Catalog\ModelsDevCatalog;
use Frosh\AI\Enum\Capability;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ModelsDevCatalogTest extends TestCase
{
    public function testParsePayloadMapsOpenAiModelsAndCapabilities(): void
    {
        $catalog = $this->createCatalog();

        $parsed = $catalog->parsePayload([
            'openai' => [
                'id' => 'openai',
                'name' => 'OpenAI',
                'models' => [
                    'gpt-4o' => [
                        'id' => 'gpt-4o',
                        'name' => 'GPT-4o',
                        'description' => 'Omni model',
                        'family' => 'gpt',
                        'tool_call' => true,
                        'structured_output' => true,
                        'reasoning' => false,
                        'temperature' => true,
                        'modalities' => [
                            'input' => ['text', 'image', 'pdf'],
                            'output' => ['text'],
                        ],
                        'limit' => ['context' => 128000, 'output' => 16384],
                        'cost' => ['input' => 2.5, 'output' => 10],
                        'open_weights' => false,
                        'release_date' => '2024-05-13',
                        'knowledge' => '2023-09',
                    ],
                    'text-embedding-3-small' => [
                        'id' => 'text-embedding-3-small',
                        'name' => 'text-embedding-3-small',
                        'modalities' => [
                            'input' => ['text'],
                            'output' => ['text'],
                        ],
                    ],
                    'gpt-image-1' => [
                        'id' => 'gpt-image-1',
                        'name' => 'GPT Image 1',
                        'modalities' => [
                            'input' => ['text', 'image'],
                            'output' => ['image'],
                        ],
                    ],
                ],
            ],
        ]);

        static::assertArrayHasKey('openai', $parsed);
        static::assertCount(3, $parsed['openai']);

        $gpt = $parsed['openai'][0];
        static::assertSame('openai', $gpt->providerId);
        static::assertSame('gpt-4o', $gpt->id);
        static::assertSame('GPT-4o', $gpt->name);
        static::assertSame(128000, $gpt->contextLimit);
        static::assertTrue($gpt->hasCapability(Capability::TextGeneration));
        static::assertTrue($gpt->hasCapability(Capability::Vision));
        static::assertTrue($gpt->hasCapability(Capability::ToolCalling));
        static::assertTrue($gpt->hasCapability(Capability::StructuredOutput));
        static::assertFalse($gpt->hasCapability(Capability::Embeddings));
        static::assertFalse($gpt->hasCapability(Capability::ImageGeneration));

        $embed = $parsed['openai'][1];
        static::assertTrue($embed->hasCapability(Capability::Embeddings));
        static::assertFalse($embed->hasCapability(Capability::TextGeneration));

        $image = $parsed['openai'][2];
        static::assertTrue($image->hasCapability(Capability::ImageGeneration));
        static::assertTrue($image->hasCapability(Capability::Vision));
    }

    public function testListModelsByCapabilityFilters(): void
    {
        $cache = $this->createCacheWithPayload([
            'openai' => [
                'id' => 'openai',
                'models' => [
                    'gpt-4o' => [
                        'id' => 'gpt-4o',
                        'name' => 'GPT-4o',
                        'tool_call' => true,
                        'modalities' => ['input' => ['text', 'image'], 'output' => ['text']],
                    ],
                    'text-embedding-3-small' => [
                        'id' => 'text-embedding-3-small',
                        'name' => 'embed',
                        'modalities' => ['input' => ['text'], 'output' => ['text']],
                    ],
                ],
            ],
        ]);

        $catalog = new ModelsDevCatalog(
            $this->createMock(HttpClientInterface::class),
            $cache,
            new NullLogger(),
        );

        $text = $catalog->listModelsByCapability(Capability::TextGeneration, 'openai');
        static::assertCount(1, $text);
        static::assertSame('gpt-4o', $text[0]->id);

        $vision = $catalog->listModelsByCapability(Capability::Vision, 'openai');
        static::assertCount(1, $vision);

        $embed = $catalog->listModelsByCapability(Capability::Embeddings, 'openai');
        static::assertCount(1, $embed);
        static::assertSame('text-embedding-3-small', $embed[0]->id);
    }

    private function createCatalog(): ModelsDevCatalog
    {
        return new ModelsDevCatalog(
            $this->createMock(HttpClientInterface::class),
            $this->createArrayCache(),
            new NullLogger(),
        );
    }

    private function createArrayCache(): CacheInterface
    {
        // Symfony Cache contracts: use ArrayAdapter via CacheInterface bridge when available.
        $adapter = new ArrayAdapter();

        return new class($adapter) implements CacheInterface {
            public function __construct(private ArrayAdapter $adapter)
            {
            }

            public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
            {
                $item = $this->adapter->getItem($key);
                if ($item->isHit()) {
                    return $item->get();
                }

                $value = $callback($item);
                $this->adapter->save($item->set($value));

                return $value;
            }

            public function delete(string $key): bool
            {
                return $this->adapter->deleteItem($key);
            }
        };
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createCacheWithPayload(array $payload): CacheInterface
    {
        $catalog = $this->createCatalog();
        $parsed = $catalog->parsePayload($payload);
        $cache = $this->createArrayCache();
        $cache->get('frosh_ai.models_dev.catalog', static fn () => $parsed);

        return $cache;
    }
}
