<?php declare(strict_types=1);

namespace Frosh\AI\Feature\ProductCopy;

use Frosh\AI\Client\AiClient;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use Shopware\Core\Framework\Context;

/**
 * Generates a plain-text product title (name) for the content language.
 */
final class ProductTitleGenerator
{
    public const FEATURE = 'product-title';

    public function __construct(
        private readonly AiClient $ai,
        private readonly FeatureFlags $featureFlags,
        private readonly ProductCopySupport $support,
    ) {
    }

    public function isEnabled(?string $salesChannelId = null): bool
    {
        return $this->featureFlags->isEnabled(FeatureId::ProductTitle, $salesChannelId)
            && $this->ai->isAvailable($salesChannelId);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array{title: string, provider: string, model: string, language: string, languageName: string|null, tone: string, toneLabel: string}
     */
    public function generate(array $context, ?Context $contextShopware = null, ?string $salesChannelId = null): array
    {
        if (!$this->featureFlags->isMasterEnabled($salesChannelId)) {
            throw new AiException('Frosh AI features are disabled. Enable them under Settings → Frosh AI.');
        }

        if (!$this->featureFlags->isFeatureFlagOn(FeatureId::ProductTitle, $salesChannelId)) {
            throw new AiException('Product title generation is disabled. Enable it under Settings → Frosh AI → Features.');
        }

        if (!$this->ai->isAvailable($salesChannelId)) {
            throw new NoProviderAvailableException();
        }

        if (!$this->support->hasProductSeed($context)) {
            throw new AiException('Add a product description, manufacturer, categories, or other product data before generating a title.');
        }

        $tonePreset = $this->support->resolveTonePreset(
            (string) ($context['tone'] ?? ''),
            $salesChannelId,
        );
        $resolvedLanguage = $this->support->resolveLanguage(
            $context,
            $contextShopware ?? Context::createDefaultContext(),
        );

        $maxChars = (int) ($context['maxChars'] ?? 80);
        $maxChars = max(20, min(150, $maxChars));

        $system = implode("\n", [
            '/no_think',
            'You are an e-commerce copywriter for a Shopware online store.',
            $this->support->languageLine($resolvedLanguage, 'product title'),
            \sprintf('Tone preset: %s (%s).', $tonePreset->label, $tonePreset->id),
            'Tone / style instructions: ' . $tonePreset->instruction,
            'Return only one product title as plain text (no quotes, no HTML, no markdown).',
            'Do not invent certifications, prices, or claims not supported by the product data.',
            \sprintf('Keep the title under %d characters when possible.', $maxChars),
            'Prefer clear, scannable titles over marketing slogans.',
        ]);

        $existingName = $this->support->productName($context);
        $user = $existingName !== ''
            ? "Improve or rewrite the product title using this product data.\n\n"
                . $this->support->buildProductFacts($context)
            : "Generate a product title using this product data.\n\n"
                . $this->support->buildProductFacts($context);

        $response = $this->ai->prompt($user)
            ->system($system)
            ->requireCapability(Capability::TextGeneration)
            ->temperature(0.5)
            ->maxTokens(256)
            ->withMetadata([
                'extension' => 'FroshAI',
                'feature' => self::FEATURE,
                'entity' => 'product',
                'entityId' => (string) ($context['productId'] ?? ''),
                'language' => $resolvedLanguage['locale'],
                'languageId' => $resolvedLanguage['id'],
                'tone' => $tonePreset->id,
            ])
            ->generate();

        $title = $this->support->sanitizePlainText($response->content, $maxChars + 20);
        if ($title === '') {
            throw new AiException('The AI returned an empty product title. Try another model or add more product data.');
        }

        return [
            'title' => $title,
            'provider' => $response->providerId,
            'model' => $response->model,
            'language' => $resolvedLanguage['locale'],
            'languageName' => $resolvedLanguage['name'],
            'tone' => $tonePreset->id,
            'toneLabel' => $tonePreset->label,
        ];
    }
}
