import template from './sw-product-detail-reviews.html.twig';
import './sw-product-detail-reviews.scss';

/**
 * Adds a "Summarize reviews with AI" trigger to the product detail Reviews tab.
 *
 * Mirrors extension/sw-category-detail-menu and extension/sw-manufacturer-detail:
 * availability is loaded in created(), the trigger button opens a read-only
 * summary modal. This is a display-only feature — nothing is persisted.
 *
 * NOTE: In Shopware 6.7 the reviews tab lives in the `sw-product-detail-reviews`
 * component (block `sw_product_detail_reviews`). The current product is exposed
 * via the `product` computed property of the parent component, which reads
 * `Shopware.Store.get('swProductDetail').product`; the product id posted to the
 * backend is `this.product.id`. Editability is governed by the `product.editor`
 * acl privilege.
 */
Shopware.Component.override('sw-product-detail-reviews', {
    template,

    inject: [
        'froshAiApiService',
        'acl',
    ],

    data() {
        return {
            froshAiSummaryEnabled: false,
            froshAiShowSummaryModal: false,
        };
    },

    computed: {
        canSummarizeFroshAiReviews() {
            return this.froshAiSummaryEnabled
                && this.acl.can('product.editor');
        },
    },

    created() {
        this.loadFroshAiAvailability();
    },

    methods: {
        async loadFroshAiAvailability() {
            try {
                const status = await this.froshAiApiService.productReviewSummaryStatus();
                this.froshAiSummaryEnabled = !!status.enabled;
            } catch (error) {
                this.froshAiSummaryEnabled = false;
            }
        },

        onOpenFroshAiReviewSummary() {
            if (!this.canSummarizeFroshAiReviews) {
                return;
            }
            this.froshAiShowSummaryModal = true;
        },

        onCloseFroshAiReviewSummary() {
            this.froshAiShowSummaryModal = false;
        },
    },
});
