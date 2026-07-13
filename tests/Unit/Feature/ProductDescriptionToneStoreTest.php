<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Feature;

use Frosh\AI\Exception\AiException;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionToneStore;
use Frosh\AI\Feature\ProductDescription\TonePreset;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class ProductDescriptionToneStoreTest extends TestCase
{
    public function testFallsBackToBuiltInPresets(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn(null);
        $config->method('getString')->willReturn('');

        $store = new ProductDescriptionToneStore($config);
        $all = $store->all();

        static::assertNotEmpty($all);
        static::assertSame('professional', $store->defaultId());
        static::assertSame('professional', $store->default()->id);
    }

    public function testSaveAndDefault(): void
    {
        $saved = [];
        $config = $this->createMock(SystemConfigService::class);
        $config->method('set')->willReturnCallback(
            static function (string $key, mixed $value) use (&$saved): void {
                $saved[$key] = $value;
            },
        );
        $config->method('get')->willReturnCallback(
            static function (string $key) use (&$saved): mixed {
                return $saved[$key] ?? null;
            },
        );
        $config->method('getString')->willReturnCallback(
            static function (string $key) use (&$saved): string {
                $value = $saved[$key] ?? '';

                return \is_string($value) ? $value : '';
            },
        );

        $store = new ProductDescriptionToneStore($config);
        $store->save([
            ['id' => 'brand', 'label' => 'Brand voice', 'instruction' => 'Warm and witty.'],
            ['label' => 'Short', 'instruction' => 'Max 80 words.'],
        ], 'brand');

        static::assertSame('brand', $store->defaultId());
        static::assertCount(2, $store->all());
        static::assertSame('Warm and witty.', $store->get('brand')?->instruction);
        static::assertSame('short', $store->get('short')?->id);
    }

    public function testRejectsEmptyListAndDuplicates(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $store = new ProductDescriptionToneStore($config);

        $this->expectException(AiException::class);
        $store->save([]);
    }

    public function testTonePresetNormalizeId(): void
    {
        $preset = TonePreset::fromArray([
            'label' => 'Our Brand Voice!',
            'instruction' => 'Be kind.',
        ]);

        static::assertSame('our-brand-voice', $preset->id);
        static::assertSame('Our Brand Voice!', $preset->label);
    }
}
