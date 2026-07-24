import template from './frosh-ai-review-summary-modal.html.twig';
import './frosh-ai-review-summary-modal.scss';

/**
 * Product "Summarize reviews with AI" modal (read-only).
 *
 * Mirrors frosh-ai-manufacturer-generate-modal, but display-only: on open it
 * fetches the review summary for the given product id and renders summary,
 * pros/cons, themes, and stats. Nothing is persisted and there are no form
 * fields — the only footer action is Close.
 * Important: sw-modal moves its $el onto document.body. Do not wrap in
 * <teleport>.
 */
Shopware.Component.register('frosh-ai-review-summary-modal', {
    template,

    inject: ['froshAiApiService'],

    props: {
        productId: {
            type: String,
            required: true,
        },
    },

    emits: ['close'],

    data() {
        return {
            isLoading: false,
            summary: null,
            pros: [],
            cons: [],
            themes: [],
            reviewCount: null,
            averageRating: null,
            provider: null,
            model: null,
            fieldError: null,
        };
    },

    computed: {
        hasResult() {
            return this.summary !== null;
        },

        formattedAverageRating() {
            if (!Number.isFinite(this.averageRating)) {
                return '—';
            }

            return this.averageRating.toFixed(1);
        },
    },

    created() {
        this.loadSummary();
    },

    methods: {
        onClose() {
            this.$emit('close');
        },

        async loadSummary() {
            this.isLoading = true;
            this.fieldError = null;

            try {
                const result =
                    await this.froshAiApiService.productReviewSummary(
                        this.productId
                    );

                if (!result.success) {
                    throw new Error(
                        result.error || this.$tc('frosh-ai-review.modal.error')
                    );
                }

                this.summary = result.summary || null;
                this.pros = Array.isArray(result.pros) ? result.pros : [];
                this.cons = Array.isArray(result.cons) ? result.cons : [];
                this.themes = Array.isArray(result.themes) ? result.themes : [];
                this.reviewCount = Number.isFinite(result.reviewCount)
                    ? result.reviewCount
                    : null;
                this.averageRating = Number.isFinite(result.averageRating)
                    ? result.averageRating
                    : null;
                this.provider = result.provider || null;
                this.model = result.model || null;
            } catch (error) {
                this.fieldError =
                    error?.response?.data?.error ||
                    error?.message ||
                    this.$tc('frosh-ai-review.modal.error');
            } finally {
                this.isLoading = false;
            }
        },
    },
});
