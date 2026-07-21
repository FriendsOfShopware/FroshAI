import template from './sw-category-detail-menu.html.twig';
import './sw-category-detail-menu.scss';

/**
 * Adds a "Generate description with AI" entry to the category form.
 *
 * Mirrors extension/sw-product-basic-form: availability is loaded in created(),
 * the trigger button opens the category generate modal.
 *
 * NOTE: In Shopware 6.7 the category description editor lives in the
 * `sw-category-detail-menu` component (block `sw_category_detail_menu_description`),
 * not in a `sw-category-basic-form`. That component exposes a `category` prop
 * (no `allowEdit`); editability is governed by the `category.editor` acl privilege.
 */
Shopware.Component.override('sw-category-detail-menu', {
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
            return this.froshAiAnyAvailable
                && this.acl.can('category.editor');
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
