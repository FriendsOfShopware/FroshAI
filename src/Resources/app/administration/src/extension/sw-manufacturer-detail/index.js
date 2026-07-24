import template from './sw-manufacturer-detail.html.twig';
import './sw-manufacturer-detail.scss';

/**
 * Adds a "Generate description with AI" entry to the manufacturer detail form.
 *
 * NOTE: `sw-manufacturer-detail` exposes `manufacturer` as component data (not a
 * prop) and has no `allowEdit` prop — editability is governed by the
 * `product_manufacturer.editor` acl privilege, which this module itself uses.
 */
Shopware.Component.override('sw-manufacturer-detail', {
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
                this.acl.can('product_manufacturer.editor')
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
                    await this.froshAiApiService.manufacturerDescriptionStatus();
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
