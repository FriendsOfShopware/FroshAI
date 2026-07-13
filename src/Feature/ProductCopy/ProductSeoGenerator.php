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
 * Generates SEO text fields for a product translation:
 * meta title, meta description, keywords, Open Graph title/description.
 */
final class ProductSeoGenerator
{
    public const FEATURE = 'product-seo';

    public function __construct(
        private readonly AiClient $ai,
        private readonly FeatureFlags $featureFlags,
        private readonly ProductCopySupport $support,
    ) {
    }

    public function isEnabled(?string $salesChannelId = null): bool
    {
        return $this->featureFlags->isEnabled(FeatureId::ProductSeo, $salesChannelId)
            && $this->ai->isAvailable($salesChannelId);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array{
     *     metaTitle: string,
     *     metaDescription: string,
     *     keywords: string,
     *     ogTitle: string,
     *     ogDescription: string,
     *     provider: string,
     *     model: string,
     *     language: string,
     *     languageName: string|null,
     *     tone: string,
     *     toneLabel: string
     * }
     */
    public function generate(array $context, ?Context $contextShopware = null, ?string $salesChannelId = null): array
    {
        if (!$this->featureFlags->isMasterEnabled($salesChannelId)) {
            throw new AiException('Frosh AI features are disabled. Enable them under Settings → Frosh AI.');
        }

        if (!$this->featureFlags->isFeatureFlagOn(FeatureId::ProductSeo, $salesChannelId)) {
            throw new AiException('Product SEO generation is disabled. Enable it under Settings → Frosh AI → Features.');
        }

        if (!$this->ai->isAvailable($salesChannelId)) {
            throw new NoProviderAvailableException();
        }

        $name = $this->support->productName($context);
        if ($name === '' && !$this->support->hasProductSeed($context)) {
            throw new AiException('Product name or other product data is required to generate SEO fields.');
        }

        if ($name === '') {
            throw new AiException('Product name is required to generate SEO fields.');
        }

        $tonePreset = $this->support->resolveTonePreset(
            (string) ($context['tone'] ?? ''),
            $salesChannelId,
        );
        $resolvedLanguage = $this->support->resolveLanguage(
            $context,
            $contextShopware ?? Context::createDefaultContext(),
        );

        $includeOg = ($context['includeOpenGraph'] ?? true) !== false;

        $system = implode("\n", [
            '/no_think',
            'You are an SEO copywriter for a Shopware online store.',
            $this->support->languageLine($resolvedLanguage, 'SEO copy'),
            \sprintf('Tone preset: %s (%s).', $tonePreset->label, $tonePreset->id),
            'Tone / style instructions: ' . $tonePreset->instruction,
            'Return ONLY a single JSON object (no markdown fences, no commentary) with these string keys:',
            'metaTitle — SERP title, ideally ≤ 60 characters',
            'metaDescription — SERP snippet, ideally 120–160 characters',
            'keywords — comma-separated search keywords (3–12 items)',
            'ogTitle — Open Graph share title (may match metaTitle)',
            'ogDescription — Open Graph share description (may match metaDescription)',
            'Do not invent certifications, prices, shipping promises, or claims not supported by the product data.',
            'Use plain text only inside the JSON strings (no HTML).',
        ]);

        $user = "Generate SEO fields for this product.\n\n"
            . $this->support->buildProductFacts($context, $name);

        $response = $this->ai->prompt($user)
            ->system($system)
            ->requireCapability(Capability::TextGeneration)
            ->temperature(0.45)
            ->maxTokens(1024)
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

        $decoded = $this->support->parseJsonObject($response->content);
        if ($decoded === null) {
            throw new AiException('The AI did not return valid SEO JSON. Try again or switch model.');
        }

        $metaTitle = $this->support->sanitizePlainText((string) ($decoded['metaTitle'] ?? ''), 80);
        $metaDescription = $this->support->sanitizePlainText((string) ($decoded['metaDescription'] ?? ''), 200);
        $keywords = $this->normalizeKeywords((string) ($decoded['keywords'] ?? ''));
        $ogTitle = $this->support->sanitizePlainText((string) ($decoded['ogTitle'] ?? $metaTitle), 95);
        $ogDescription = $this->support->sanitizePlainText((string) ($decoded['ogDescription'] ?? $metaDescription), 220);

        if ($metaTitle === '' && $metaDescription === '') {
            throw new AiException('The AI returned empty SEO fields. Try again with more product data.');
        }

        if (!$includeOg) {
            $ogTitle = '';
            $ogDescription = '';
        }

        return [
            'metaTitle' => $metaTitle,
            'metaDescription' => $metaDescription,
            'keywords' => $keywords,
            'ogTitle' => $ogTitle,
            'ogDescription' => $ogDescription,
            'provider' => $response->providerId,
            'model' => $response->model,
            'language' => $resolvedLanguage['locale'],
            'languageName' => $resolvedLanguage['name'],
            'tone' => $tonePreset->id,
            'toneLabel' => $tonePreset->label,
        ];
    }

    private function normalizeKeywords(string $keywords): string
    {
        $keywords = $this->support->sanitizePlainText($keywords, 400);
        if ($keywords === '') {
            return '';
        }

        $parts = preg_split('/[,;|]+/', $keywords) ?: [];
        $clean = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $clean[$part] = $part;
            if (\count($clean) >= 15) {
                break;
            }
        }

        return implode(', ', array_values($clean));
    }
}
