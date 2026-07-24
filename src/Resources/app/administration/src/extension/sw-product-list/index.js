import template from './sw-product-list.html.twig';
import './sw-product-list.scss';

/**
 * Adds an "AI bulk generate" button to the product list smart bar. The button
 * opens the frosh-ai-bulk-generate-modal for the currently selected products
 * (sw-entity-listing selection map, keys = product ids).
 *
 * Availability: master switch + bulk_generation feature flag (via the features
 * endpoint), product.description-status as the provider check, and the
 * `product.editor` acl privilege.
 */
Shopware.Component.override('sw-product-list', {
    template,

    inject: ['froshAiApiService', 'acl'],

    data() {
        return {
            froshAiBulkAvailable: false,
            froshAiShowBulkModal: false,
        };
    },

    computed: {
        froshAiSelectedProductIds() {
            // `selection` comes from the listing mixin / sw-entity-listing and is
            // an object map of { [productId]: productEntity }.
            return Object.keys(this.selection || {});
        },

        canBulkGenerateFroshAi() {
            return (
                this.froshAiBulkAvailable &&
                this.acl.can('product.editor') &&
                this.froshAiSelectedProductIds.length > 0
            );
        },
    },

    created() {
        this.loadFroshAiBulkAvailability();
    },

    methods: {
        async loadFroshAiBulkAvailability() {
            try {
                const [features, productStatus] = await Promise.all([
                    this.froshAiApiService.getFeatureFlags(),
                    this.froshAiApiService.productDescriptionStatus(),
                ]);

                const featureList = Array.isArray(features?.features)
                    ? features.features
                    : [];
                const bulkFlag = featureList.find(
                    (feature) => feature && feature.id === 'bulk_generation'
                );
                const bulkEnabled =
                    !!features?.master && !!(bulkFlag && bulkFlag.enabled);

                this.froshAiBulkAvailable =
                    bulkEnabled && !!productStatus?.enabled;
            } catch (error) {
                this.froshAiBulkAvailable = false;
            }
        },

        onOpenFroshAiBulkGenerate() {
            if (!this.canBulkGenerateFroshAi) {
                return;
            }
            this.froshAiShowBulkModal = true;
        },

        onCloseFroshAiBulkGenerate() {
            this.froshAiShowBulkModal = false;
        },
    },
});
