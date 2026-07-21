import template from './sw-category-basic-form.html.twig';
import './sw-category-basic-form.scss';

/**
 * Adds a "Generate description with AI" entry to the category form.
 *
 * Mirrors extension/sw-product-basic-form: availability is loaded in created(),
 * the trigger button opens the category generate modal.
 */
Shopware.Component.override('sw-category-basic-form', {
    template,

    inject: [
        'froshAiApiService',
        'acl',
    ],

    data() {
        return {
            froshAiAnyAvailable: false,
            froshAiShowGenerateModal: false,
        };
    },

    computed: {
        canOpenFroshAiGenerate() {
            // Assumption: 'category.editor' is the correct Shopware acl key for categories.
            return this.froshAiAnyAvailable
                && this.acl.can('category.editor')
                && this.allowEdit !== false;
        },
    },

    created() {
        this.loadFroshAiAvailability();
    },

    methods: {
        async loadFroshAiAvailability() {
            try {
                const status = await this.froshAiApiService.categoryDescriptionStatus();
                this.froshAiAnyAvailable = !!status.enabled;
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
