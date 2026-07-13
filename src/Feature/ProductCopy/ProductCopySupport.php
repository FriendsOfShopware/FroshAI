<?php declare(strict_types=1);

namespace Frosh\AI\Feature\ProductCopy;

use Frosh\AI\Feature\ProductDescription\ProductDescriptionToneStore;
use Frosh\AI\Feature\ProductDescription\TonePreset;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\Language\LanguageEntity;

/**
 * Shared helpers for product title / description / SEO generation.
 */
final class ProductCopySupport
{
    /**
     * @param EntityRepository<LanguageEntity> $languageRepository
     */
    public function __construct(
        private readonly EntityRepository $languageRepository,
        private readonly ProductDescriptionToneStore $toneStore,
    ) {
    }

    public function resolveTonePreset(string $toneId, ?string $salesChannelId = null): TonePreset
    {
        $toneId = trim($toneId);
        if ($toneId !== '') {
            $preset = $this->toneStore->get($toneId, $salesChannelId);
            if ($preset !== null) {
                return $preset;
            }
        }

        return $this->toneStore->default($salesChannelId);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array{id: string|null, locale: string, name: string|null}
     */
    public function resolveLanguage(array $context, Context $shopwareContext): array
    {
        $locale = trim((string) ($context['language'] ?? ''));
        $name = trim((string) ($context['languageName'] ?? ''));
        $languageId = trim((string) ($context['languageId'] ?? ''));

        if ($languageId !== '' && ($locale === '' || $name === '')) {
            $criteria = new Criteria([$languageId]);
            $criteria->addAssociation('translationCode');
            $criteria->addAssociation('locale');

            /** @var LanguageEntity|null $language */
            $language = $this->languageRepository->search($criteria, $shopwareContext)->first();
            if ($language !== null) {
                if ($name === '') {
                    $name = $language->getName() ?? '';
                }
                if ($locale === '') {
                    $locale = $language->getTranslationCode()?->getCode()
                        ?? $language->getLocale()?->getCode()
                        ?? '';
                }
            }
        }

        if ($locale === '') {
            $locale = 'en-GB';
        }

        return [
            'id' => $languageId !== '' ? $languageId : null,
            'locale' => $locale,
            'name' => $name !== '' ? $name : null,
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function productName(array $context): string
    {
        return trim((string) ($context['name'] ?? ''));
    }

    /**
     * @param array<string, mixed> $context
     */
    public function hasProductSeed(array $context): bool
    {
        if ($this->productName($context) !== '') {
            return true;
        }

        $description = trim(strip_tags((string) ($context['existingDescription'] ?? $context['description'] ?? '')));
        if ($description !== '') {
            return true;
        }

        if (trim((string) ($context['productNumber'] ?? '')) !== '') {
            return true;
        }

        if (trim((string) ($context['manufacturer'] ?? '')) !== '') {
            return true;
        }

        if ($this->stringList($context['categories'] ?? null) !== []) {
            return true;
        }

        if ($this->stringList($context['properties'] ?? null) !== []) {
            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function buildProductFacts(array $context, ?string $preferName = null): string
    {
        $lines = ['Product data:'];

        $name = $preferName !== null ? trim($preferName) : $this->productName($context);
        if ($name !== '') {
            $lines[] = 'Name: ' . $name;
        }

        $productNumber = trim((string) ($context['productNumber'] ?? ''));
        if ($productNumber !== '') {
            $lines[] = 'Product number: ' . $productNumber;
        }

        $manufacturer = trim((string) ($context['manufacturer'] ?? ''));
        if ($manufacturer !== '') {
            $lines[] = 'Manufacturer: ' . $manufacturer;
        }

        $categories = $this->stringList($context['categories'] ?? null);
        if ($categories !== []) {
            $lines[] = 'Categories: ' . implode(', ', $categories);
        }

        $properties = $this->stringList($context['properties'] ?? null);
        if ($properties !== []) {
            $lines[] = 'Properties: ' . implode('; ', $properties);
        }

        $keywords = trim((string) ($context['keywords'] ?? ''));
        if ($keywords !== '') {
            $lines[] = 'Keywords: ' . $keywords;
        }

        $existing = trim(strip_tags((string) ($context['existingDescription'] ?? $context['description'] ?? '')));
        if ($existing !== '') {
            $lines[] = 'Description:';
            $lines[] = mb_substr($existing, 0, 2500);
        }

        $metaTitle = trim((string) ($context['existingMetaTitle'] ?? $context['metaTitle'] ?? ''));
        if ($metaTitle !== '') {
            $lines[] = 'Existing meta title: ' . mb_substr($metaTitle, 0, 200);
        }

        $metaDescription = trim((string) ($context['existingMetaDescription'] ?? $context['metaDescription'] ?? ''));
        if ($metaDescription !== '') {
            $lines[] = 'Existing meta description: ' . mb_substr($metaDescription, 0, 400);
        }

        $extra = trim((string) ($context['extraInstructions'] ?? ''));
        if ($extra !== '') {
            $lines[] = 'Additional merchant instructions (follow when possible):';
            $lines[] = mb_substr($extra, 0, 1500);
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    public function stringList(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $item) {
            if (!\is_string($item) && !is_numeric($item)) {
                continue;
            }
            $trimmed = trim((string) $item);
            if ($trimmed !== '') {
                $out[] = $trimmed;
            }
        }

        return $out;
    }

    public function languageLine(array $resolvedLanguage, string $artifact): string
    {
        if ($resolvedLanguage['name'] !== null && $resolvedLanguage['name'] !== '') {
            return \sprintf(
                'Write the entire %s in %s (locale %s). Do not mix languages.',
                $artifact,
                $resolvedLanguage['name'],
                $resolvedLanguage['locale'],
            );
        }

        return \sprintf(
            'Write the entire %s in locale %s. Do not mix languages.',
            $artifact,
            $resolvedLanguage['locale'],
        );
    }

    public function sanitizePlainText(string $text, int $maxLength = 500): string
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:\w+)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        $text = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = strip_tags($text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = trim($text, " \t\n\r\0\x0B\"'");

        if ($maxLength > 0 && mb_strlen($text) > $maxLength) {
            $text = rtrim(mb_substr($text, 0, $maxLength));
        }

        return $text;
    }

    public function sanitizeHtml(string $html): string
    {
        $html = trim($html);
        $html = preg_replace('/^```(?:html)?\s*/i', '', $html) ?? $html;
        $html = preg_replace('/\s*```$/', '', $html) ?? $html;
        $html = trim($html);

        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $allowed = '<p><br><ul><ol><li><strong><b><em><i><u><h2><h3><h4>';
        $html = strip_tags($html, $allowed);

        return trim($html);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function parseJsonObject(string $content): ?array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
        $content = preg_replace('/\s*```$/', '', $content) ?? $content;
        $content = trim($content);

        // Extract first JSON object if the model added prose.
        if (!str_starts_with($content, '{')) {
            if (preg_match('/\{.*\}/s', $content, $matches) === 1) {
                $content = $matches[0];
            }
        }

        try {
            $decoded = json_decode($content, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($decoded) ? $decoded : null;
    }
}
