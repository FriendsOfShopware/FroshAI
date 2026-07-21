import template from './sw-manufacturer-detail.html.twig';
import './sw-manufacturer-detail.scss';

/**
 * Adds a "Generate description with AI" entry to the manufacturer detail form.
 *
 * Mirrors extension/sw-product-basic-form: availability is loaded in created(),
 * the trigger button opens the manufacturer generate modal.
 */
Shopware.Component.override('sw-manufacturer-detail', {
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
            // Assumption: 'product_manufacturer.editor' is the Shopware acl key used
            // by the manufacturer module. If the module registers a different key
            // (version-dependent), adjust here.
            return this.froshAiAnyAvailable
                && this.acl.can('product_manufacturer.editor')
                && this.allowEdit !== false;
        },
    },

    created() {
        this.loadFroshAiAvailability();
    },

    methods: {
        async loadFroshAiAvailability() {
            try {
                const status = await this.froshAiApiService.manufacturerDescriptionStatus();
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
