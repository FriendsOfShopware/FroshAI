import template from './frosh-ai-provider-gemini.html.twig';
import './frosh-ai-provider-gemini.scss';

const { Mixin } = Shopware;

const DOMAIN = 'FroshAI.config';

/**
 * Provider panel for Google Gemini (AI Studio API key).
 */
Shopware.Component.register('frosh-ai-provider-gemini', {
    template,

    inject: ['froshAiApiService', 'systemConfigApiService'],

    mixins: [Mixin.getByName('notification')],

    props: {
        provider: {
            type: Object,
            required: true,
        },
        status: {
            type: Object,
            default: () => ({}),
        },
        canEdit: {
            type: Boolean,
            default: false,
        },
    },

    data() {
        return {
            isSaving: false,
            isTesting: false,
            isRefreshingModels: false,
            geminiApiKey: '',
            geminiApiKeySet: false,
            geminiBaseUrl: 'https://generativelanguage.googleapis.com/v1beta',
            geminiDefaultModel: 'gemini-2.5-flash',
            geminiDefaultImageModel: 'gemini-2.5-flash-image',
            models: [],
            imageModels: [],
        };
    },

    computed: {
        textModelOptions() {
            return this.buildModelOptions(this.models, this.geminiDefaultModel);
        },

        imageModelOptions() {
            return this.buildModelOptions(
                this.imageModels,
                this.geminiDefaultImageModel
            );
        },
    },

    watch: {
        status: {
            immediate: true,
            deep: true,
            handler(value) {
                this.applyStatus(value || {});
            },
        },
    },

    created() {
        this.loadConfig();
        this.loadModels();
    },

    methods: {
        buildModelOptions(models, current) {
            const options = (models || []).map((model) => ({
                value: model.id,
                label: model.name ? `${model.name} (${model.id})` : model.id,
            }));

            if (
                current &&
                !options.some((option) => option.value === current)
            ) {
                options.unshift({ value: current, label: current });
            }

            return options;
        },

        applyStatus(status) {
            this.geminiApiKeySet = !!status.hasApiKey || !!status.configured;
            this.geminiBaseUrl =
                status.baseUrl ||
                'https://generativelanguage.googleapis.com/v1beta';
            if (status.defaultModel) {
                this.geminiDefaultModel = status.defaultModel;
            }
            if (status.defaultImageModel) {
                this.geminiDefaultImageModel = status.defaultImageModel;
            }
        },

        async loadConfig() {
            try {
                const values =
                    await this.systemConfigApiService.getValues(DOMAIN);
                if (values[`${DOMAIN}.geminiBaseUrl`]) {
                    this.geminiBaseUrl = values[`${DOMAIN}.geminiBaseUrl`];
                }
                if (values[`${DOMAIN}.geminiDefaultModel`]) {
                    this.geminiDefaultModel =
                        values[`${DOMAIN}.geminiDefaultModel`];
                }
                if (values[`${DOMAIN}.geminiDefaultImageModel`]) {
                    this.geminiDefaultImageModel =
                        values[`${DOMAIN}.geminiDefaultImageModel`];
                }
                // Password fields are not returned; status.hasApiKey indicates presence.
                this.geminiApiKeySet =
                    !!values[`${DOMAIN}.geminiApiKey`] ||
                    this.geminiApiKeySet ||
                    !!this.status?.hasApiKey;
            } catch (error) {
                // keep defaults
            }
        },

        async loadModels() {
            this.isRefreshingModels = true;
            try {
                const [textResponse, imageResponse] = await Promise.all([
                    this.froshAiApiService.models(
                        'gemini',
                        'text_generation',
                        'catalog'
                    ),
                    this.froshAiApiService.models(
                        'gemini',
                        'image_generation',
                        'catalog'
                    ),
                ]);
                this.models = textResponse.models || textResponse.items || [];
                this.imageModels =
                    imageResponse.models || imageResponse.items || [];
            } catch (error) {
                this.models = [];
                this.imageModels = [];
            } finally {
                this.isRefreshingModels = false;
            }
        },

        async onSave() {
            if (!this.canEdit) {
                return;
            }

            this.isSaving = true;
            try {
                const payload = {
                    [`${DOMAIN}.geminiBaseUrl`]: this.geminiBaseUrl,
                    [`${DOMAIN}.geminiDefaultModel`]: this.geminiDefaultModel,
                    [`${DOMAIN}.geminiDefaultImageModel`]:
                        this.geminiDefaultImageModel,
                };
                if (this.geminiApiKey) {
                    payload[`${DOMAIN}.geminiApiKey`] = this.geminiApiKey;
                }

                await this.systemConfigApiService.saveValues(payload);
                this.geminiApiKey = '';
                if (payload[`${DOMAIN}.geminiApiKey`]) {
                    this.geminiApiKeySet = true;
                }

                this.createNotificationSuccess({
                    message: this.$tc('frosh-ai-settings.gemini.saveSuccess'),
                });
                this.$emit('saved');
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.gemini.saveError'),
                });
            } finally {
                this.isSaving = false;
            }
        },

        async onTest() {
            this.isTesting = true;
            try {
                const result = await this.froshAiApiService.testConnection(
                    'gemini',
                    this.geminiDefaultModel || null
                );
                if (result.success === false) {
                    throw new Error(result.error || 'Test failed');
                }
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.gemini.testSuccess',
                        0,
                        {
                            model:
                                result.model || this.geminiDefaultModel || '—',
                        }
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        error?.message ||
                        this.$tc('frosh-ai-settings.gemini.testError'),
                });
            } finally {
                this.isTesting = false;
            }
        },
    },
});
