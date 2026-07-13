<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Config;

use Frosh\AI\Config\CapabilityDefaultsStore;
use Frosh\AI\Enum\Capability;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class CapabilityDefaultsStoreTest extends TestCase
{
    public function testFallsBackToOpenAiDefaultModelForText(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturnCallback(static function (string $key): string {
            return match ($key) {
                'FroshAI.config.openAiDefaultModel' => 'gpt-4o-mini',
                default => '',
            };
        });

        $store = new CapabilityDefaultsStore($config);
        $default = $store->get(Capability::TextGeneration);

        static::assertNotNull($default);
        static::assertSame('openai', $default->providerId);
        static::assertSame('gpt-4o-mini', $default->modelId);
    }

    public function testExplicitTextDefaultWins(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturnCallback(static function (string $key): string {
            return match ($key) {
                'FroshAI.config.defaultTextProvider' => 'compat.ollama',
                'FroshAI.config.defaultTextModel' => 'llama3.2',
                'FroshAI.config.openAiDefaultModel' => 'gpt-4o',
                default => '',
            };
        });

        $store = new CapabilityDefaultsStore($config);
        $default = $store->get(Capability::TextGeneration);

        static::assertNotNull($default);
        static::assertSame('compat.ollama', $default->providerId);
        static::assertSame('llama3.2', $default->modelId);
    }

    public function testImageHasNoLegacyFallback(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturn('');

        $store = new CapabilityDefaultsStore($config);

        static::assertNull($store->get(Capability::ImageGeneration));
    }

    public function testSetPersistsKeys(): void
    {
        $saved = [];
        $config = $this->createMock(SystemConfigService::class);
        $config->method('set')->willReturnCallback(
            static function (string $key, mixed $value) use (&$saved): void {
                $saved[$key] = $value;
            },
        );
        $config->method('getString')->willReturnCallback(
            static function (string $key) use (&$saved): string {
                $value = $saved[$key] ?? '';

                return \is_string($value) ? $value : '';
            },
        );

        $store = new CapabilityDefaultsStore($config);
        $store->set(Capability::ImageGeneration, 'openai', 'gpt-image-1');

        static::assertSame('openai', $saved['FroshAI.config.defaultImageProvider']);
        static::assertSame('gpt-image-1', $saved['FroshAI.config.defaultImageModel']);
        static::assertSame('openai', $store->get(Capability::ImageGeneration)?->providerId);
    }
}
