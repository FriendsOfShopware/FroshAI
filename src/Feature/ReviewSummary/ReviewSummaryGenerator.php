<?php declare(strict_types=1);

namespace Frosh\AI\Feature\ReviewSummary;

use Frosh\AI\Client\AiClient;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use Frosh\AI\Message\ChatMessage;
use Shopware\Core\Content\Product\Aggregate\ProductReview\ProductReviewEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Summarizes a product's approved customer reviews (pros / cons / themes) via
 * the merchant's configured structured-output model.
 *
 * Only reviews with status = true (accepted) are considered, newest first,
 * capped at 50 reviews / ~500 chars of content each.
 */
final class ReviewSummaryGenerator
{
    public const FEATURE = 'review-summary';

    private const MAX_REVIEWS = 50;
    private const MAX_CONTENT_CHARS = 500;

    private const SCHEMA = [
        'name' => 'review_summary',
        'schema' => [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string'],
                'pros' => ['type' => 'array', 'items' => ['type' => 'string']],
                'cons' => ['type' => 'array', 'items' => ['type' => 'string']],
                'themes' => ['type' => 'array', 'items' => ['type' => 'string']],
                'reviewCount' => ['type' => 'integer'],
                'averageRating' => ['type' => 'number'],
            ],
            'required' => ['summary', 'pros', 'cons', 'themes', 'reviewCount', 'averageRating'],
        ],
    ];

    /**
     * @param EntityRepository<ProductReviewEntity> $reviewRepository
     */
    public function __construct(
        private readonly AiClient $ai,
        private readonly SystemConfigService $systemConfigService,
        private readonly EntityRepository $reviewRepository,
        private readonly FeatureFlags $featureFlags,
    ) {
    }

    public function isEnabled(?string $salesChannelId = null): bool
    {
        return $this->featureFlags->isEnabled(FeatureId::ReviewSummary, $salesChannelId)
            && $this->ai->isAvailable($salesChannelId);
    }

    /**
     * @return array{
     *     summary: string,
     *     pros: list<string>,
     *     cons: list<string>,
     *     themes: list<string>,
     *     reviewCount: int,
     *     averageRating: float,
     *     provider: string,
     *     model: string,
     * }
     */
    public function summarize(string $productId, ?Context $context = null, ?string $salesChannelId = null): array
    {
        if (!$this->featureFlags->isMasterEnabled($salesChannelId)) {
            throw new AiException('Frosh AI features are disabled. Enable them under Settings → Frosh AI.');
        }

        if (!$this->featureFlags->isFeatureFlagOn(FeatureId::ReviewSummary, $salesChannelId)) {
            throw new AiException('Review summary generation is disabled. Enable it under Settings → Frosh AI → Features.');
        }

        if (!$this->ai->isAvailable($salesChannelId)) {
            throw new NoProviderAvailableException();
        }

        $reviews = $this->loadApprovedReviews($productId, $context ?? Context::createDefaultContext());
        if ($reviews === []) {
            throw new AiException('This product has no approved reviews to summarize.');
        }

        $system = implode("\n", [
            'You are an e-commerce assistant summarizing customer reviews for a Shopware store.',
            'Return only JSON.',
            'Do not invent pros/cons not present in the reviews.',
            'Set reviewCount to the number of reviews provided and averageRating to the mean of the star ratings (1-5).',
        ]);

        $user = $this->buildUserPrompt($reviews);

        $response = $this->ai->chatStructured(
            [ChatMessage::system($system), ChatMessage::user($user)],
            self::SCHEMA,
            [
                'temperature' => 0.3,
                'maxTokens' => 2048,
                'metadata' => [
                    'extension' => 'FroshAI',
                    'feature' => self::FEATURE,
                    'entity' => 'product',
                    'entityId' => $productId,
                ],
            ],
        );

        if (!$response->isValid()) {
            throw new AiException('The AI returned an invalid review summary: ' . ($response->error ?? 'unknown error'));
        }

        $data = $response->data;

        return [
            'summary' => (string) ($data['summary'] ?? ''),
            'pros' => $this->stringList($data['pros'] ?? []),
            'cons' => $this->stringList($data['cons'] ?? []),
            'themes' => $this->stringList($data['themes'] ?? []),
            'reviewCount' => (int) ($data['reviewCount'] ?? \count($reviews)),
            'averageRating' => (float) ($data['averageRating'] ?? 0.0),
            'provider' => $response->raw->providerId,
            'model' => $response->raw->model,
        ];
    }

    /**
     * @return list<array{points: float|null, title: string, content: string}>
     */
    private function loadApprovedReviews(string $productId, Context $context): array
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('productId', $productId));
        $criteria->addFilter(new EqualsFilter('status', true));
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));
        $criteria->setLimit(self::MAX_REVIEWS);
        $criteria->addFields(['title', 'content', 'points']);

        $reviews = [];
        foreach ($this->reviewRepository->search($criteria, $context)->getEntities() as $review) {
            $reviews[] = [
                'points' => $review->getPoints(),
                'title' => trim((string) ($review->getTitle() ?? '')),
                'content' => trim((string) ($review->getContent() ?? '')),
            ];
        }

        return $reviews;
    }

    /**
     * @param list<array{points: float|null, title: string, content: string}> $reviews
     */
    private function buildUserPrompt(array $reviews): string
    {
        $lines = [
            \sprintf('Summarize the following %d customer reviews for one product:', \count($reviews)),
            '',
        ];

        foreach ($reviews as $index => $review) {
            $rating = $review['points'] !== null ? \sprintf('%g/5', $review['points']) : 'unrated';
            $lines[] = \sprintf('Review %d — Rating: %s', $index + 1, $rating);
            if ($review['title'] !== '') {
                $lines[] = 'Title: ' . $review['title'];
            }
            if ($review['content'] !== '') {
                $lines[] = 'Content: ' . mb_substr($review['content'], 0, self::MAX_CONTENT_CHARS);
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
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
}
