import template from './frosh-ai-settings-product.html.twig';
import './frosh-ai-settings-product.scss';

const { Mixin } = Shopware;

Shopware.Component.register('frosh-ai-settings-product', {
    template,

    inject: ['froshAiApiService', 'acl'],

    mixins: [Mixin.getByName('notification')],

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    data() {
        return {
            isLoading: false,
            isSavingTones: false,
            isResettingTones: false,
            productTones: [],
            productDefaultTone: 'professional',
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('frosh_ai_settings.editor');
        },

        productDefaultToneOptions() {
            return (this.productTones || []).map((tone) => ({
                value: tone.id,
                label: tone.label || tone.id,
            }));
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        async createdComponent() {
            this.isLoading = true;
            try {
                await this.loadProductTones();
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.loadError'
                    ),
                });
            } finally {
                this.isLoading = false;
            }
        },

        async loadProductTones() {
            try {
                const response =
                    await this.froshAiApiService.getProductDescriptionTones();
                this.applyProductTones(response);
            } catch (error) {
                this.productTones = [
                    {
                        id: 'professional',
                        label: 'Professional',
                        instruction: '',
                    },
                    { id: 'casual', label: 'Casual', instruction: '' },
                    { id: 'luxury', label: 'Luxury', instruction: '' },
                    { id: 'technical', label: 'Technical', instruction: '' },
                    { id: 'playful', label: 'Playful', instruction: '' },
                ];
                this.productDefaultTone = 'professional';
            }
        },

        applyProductTones(response) {
            const tones = Array.isArray(response?.tones) ? response.tones : [];
            this.productTones = tones.map((tone) => ({
                id: tone.id || '',
                label: tone.label || tone.id || '',
                instruction: tone.instruction || '',
            }));
            this.productDefaultTone =
                response?.defaultTone ||
                this.productTones[0]?.id ||
                'professional';
        },

        onAddProductTone() {
            this.productTones.push({
                id: '',
                label: '',
                instruction: '',
            });
        },

        onRemoveProductTone(index) {
            if (this.productTones.length <= 1) {
                return;
            }
            const removed = this.productTones.splice(index, 1)[0];
            if (removed && removed.id === this.productDefaultTone) {
                this.productDefaultTone = this.productTones[0]?.id || '';
            }
        },

        async onSaveProductTones() {
            if (!this.canEdit) {
                return;
            }

            this.isSavingTones = true;
            try {
                const response =
                    await this.froshAiApiService.saveProductDescriptionTones({
                        tones: this.productTones.map((tone) => ({
                            id: tone.id,
                            label: tone.label,
                            instruction: tone.instruction,
                        })),
                        defaultTone: this.productDefaultTone,
                    });
                this.applyProductTones(response);
                this.createNotificationSuccess({
                    message: this.$tc('frosh-ai-settings.tones.saveSuccess'),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        this.$tc('frosh-ai-settings.tones.saveError'),
                });
            } finally {
                this.isSavingTones = false;
            }
        },

        async onResetProductTones() {
            if (!this.canEdit) {
                return;
            }

            this.isResettingTones = true;
            try {
                const response =
                    await this.froshAiApiService.resetProductDescriptionTones();
                this.applyProductTones(response);
                this.createNotificationSuccess({
                    message: this.$tc('frosh-ai-settings.tones.resetSuccess'),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        this.$tc('frosh-ai-settings.tones.resetError'),
                });
            } finally {
                this.isResettingTones = false;
            }
        },
    },
});
