<?php declare(strict_types=1);

namespace Frosh\AI\Feature;

/**
 * Merchant-toggleable Frosh AI abilities (features).
 * Distinct from model {@see \Frosh\AI\Enum\Capability} (text / image / …).
 */
enum FeatureId: string
{
    case ProductDescription = 'product_description';
    case ProductTitle = 'product_title';
    case ProductSeo = 'product_seo';
    case CategoryDescription = 'category_description';
    case ManufacturerDescription = 'manufacturer_description';
    case ReviewSummary = 'review_summary';
    case BulkGeneration = 'bulk_generation';
    case ImageGeneration = 'image_generation';
    case ImageEdit = 'image_edit';

    public function configKey(): string
    {
        return match ($this) {
            self::ProductDescription => 'FroshAI.config.featureProductDescription',
            self::ProductTitle => 'FroshAI.config.featureProductTitle',
            self::ProductSeo => 'FroshAI.config.featureProductSeo',
            self::CategoryDescription => 'FroshAI.config.featureCategoryDescription',
            self::ManufacturerDescription => 'FroshAI.config.featureManufacturerDescription',
            self::ReviewSummary => 'FroshAI.config.featureReviewSummary',
            self::BulkGeneration => 'FroshAI.config.featureBulkGeneration',
            self::ImageGeneration => 'FroshAI.config.featureImageGeneration',
            self::ImageEdit => 'FroshAI.config.featureImageEdit',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ProductDescription => 'Product description',
            self::ProductTitle => 'Product title',
            self::ProductSeo => 'Product SEO fields',
            self::CategoryDescription => 'Category description',
            self::ManufacturerDescription => 'Manufacturer description',
            self::ReviewSummary => 'Review summary',
            self::BulkGeneration => 'Bulk generation',
            self::ImageGeneration => 'Image generation',
            self::ImageEdit => 'Image editing',
        };
    }
}
