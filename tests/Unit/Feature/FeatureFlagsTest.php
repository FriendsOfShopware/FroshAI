<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Feature;

use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class FeatureFlagsTest extends TestCase
{
    public function testMasterOffDisablesAll(): void
    {
        $flags = $this->flags(master: false, product: true, image: true);

        static::assertFalse($flags->isMasterEnabled());
        static::assertFalse($flags->isEnabled(FeatureId::ProductDescription));
        static::assertFalse($flags->isEnabled(FeatureId::ProductTitle));
        static::assertFalse($flags->isEnabled(FeatureId::ProductSeo));
        static::assertFalse($flags->isEnabled(FeatureId::CategoryDescription));
        static::assertFalse($flags->isEnabled(FeatureId::ManufacturerDescription));
        static::assertFalse($flags->isEnabled(FeatureId::ReviewSummary));
        static::assertFalse($flags->isEnabled(FeatureId::BulkGeneration));
        static::assertFalse($flags->isEnabled(FeatureId::ImageGeneration));
        static::assertFalse($flags->isEnabled(FeatureId::ImageEdit));
        static::assertTrue($flags->isFeatureFlagOn(FeatureId::ProductDescription));
    }

    public function testMasterOnUsesPerFeatureFlags(): void
    {
        $flags = $this->flags(master: true, product: true, image: false);

        static::assertTrue($flags->isEnabled(FeatureId::ProductDescription));
        static::assertFalse($flags->isEnabled(FeatureId::ImageGeneration));
    }

    public function testMissingFeatureKeyDefaultsToOn(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static fn (string $key): bool => $key === FeatureFlags::MASTER_KEY,
        );
        $config->method('get')->willReturn(null);

        $flags = new FeatureFlags($config);

        static::assertTrue($flags->isEnabled(FeatureId::ProductDescription));
        static::assertTrue($flags->isEnabled(FeatureId::ProductTitle));
        static::assertTrue($flags->isEnabled(FeatureId::ProductSeo));
        static::assertTrue($flags->isEnabled(FeatureId::CategoryDescription));
        static::assertTrue($flags->isEnabled(FeatureId::ManufacturerDescription));
        static::assertTrue($flags->isEnabled(FeatureId::ReviewSummary));
        static::assertTrue($flags->isEnabled(FeatureId::BulkGeneration));
        static::assertTrue($flags->isEnabled(FeatureId::ImageGeneration));
        static::assertTrue($flags->isEnabled(FeatureId::ImageEdit));
    }

    public function testPublicArray(): void
    {
        $flags = $this->flags(master: true, product: false, image: true);
        $public = $flags->toPublicArray();

        static::assertTrue($public['master']);
        static::assertCount(9, $public['features']);
        $byId = [];
        foreach ($public['features'] as $row) {
            $byId[$row['id']] = $row;
        }
        static::assertFalse($byId['product_description']['enabled']);
        static::assertFalse($byId['product_description']['effective']);
        static::assertTrue($byId['image_generation']['effective']);
        static::assertArrayHasKey('product_title', $byId);
        static::assertArrayHasKey('product_seo', $byId);
        static::assertArrayHasKey('category_description', $byId);
        static::assertArrayHasKey('manufacturer_description', $byId);
        static::assertArrayHasKey('review_summary', $byId);
        static::assertArrayHasKey('bulk_generation', $byId);
        static::assertArrayHasKey('image_edit', $byId);
    }

    private function flags(bool $master, bool $product, bool $image): FeatureFlags
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static function (string $key) use ($master): bool {
                return $key === FeatureFlags::MASTER_KEY ? $master : false;
            },
        );
        $config->method('get')->willReturnCallback(
            static function (string $key) use ($product, $image): mixed {
                return match ($key) {
                    FeatureId::ProductDescription->configKey() => $product,
                    FeatureId::ImageGeneration->configKey() => $image,
                    default => null,
                };
            },
        );

        return new FeatureFlags($config);
    }
}
