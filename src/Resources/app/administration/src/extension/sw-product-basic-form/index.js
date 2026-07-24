import template from './sw-product-basic-form.html.twig';
import './sw-product-basic-form.scss';

/**
 * Adds a single "Generate with AI" entry that opens the shared product copy modal.
 */
Shopware.Component.override('sw-product-basic-form', {
    template,

    inject: ['froshAiApiService', 'acl'],

    data() {
        return {
            froshAiAnyAvailable: false,
            froshAiShowGenerateModal: false,
        };
    },

    computed: {
        canOpenFroshAiGenerate() {
            return (
                this.froshAiAnyAvailable &&
                this.acl.can('product.editor') &&
                this.allowEdit !== false
            );
        },
    },

    created() {
        this.loadFroshAiAvailability();
    },

    methods: {
        async loadFroshAiAvailability() {
            try {
                const status =
                    await this.froshAiApiService.productDescriptionStatus();
                this.froshAiAnyAvailable = !!(
                    status.enabled ||
                    status.titleEnabled ||
                    status.seoEnabled
                );
            } catch (error) {
                this.froshAiAnyAvailable = false;
            }
        },

        onOpenFroshAiGenerate() {
            if (!this.canOpenFroshAiGenerate) {
                return;
            }
            this.froshAiShowGenerateModal = true;
        },

        onCloseFroshAiGenerate() {
            this.froshAiShowGenerateModal = false;
        },
    },
});
