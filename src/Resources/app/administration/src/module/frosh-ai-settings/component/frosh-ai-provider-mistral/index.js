import template from './frosh-ai-provider-mistral.html.twig';
import './frosh-ai-provider-mistral.scss';

const { Mixin } = Shopware;

const DOMAIN = 'FroshAI.config';

/**
 * Provider panel for Mistral (API key).
 */
Shopware.Component.register('frosh-ai-provider-mistral', {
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
            mistralApiKey: '',
            mistralApiKeySet: false,
            mistralBaseUrl: 'https://api.mistral.ai/v1',
            mistralDefaultModel: 'mistral-large-latest',
            models: [],
        };
    },

    computed: {
        textModelOptions() {
            return this.buildModelOptions(
                this.models,
                this.mistralDefaultModel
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
            this.mistralApiKeySet = !!status.hasApiKey || !!status.configured;
            this.mistralBaseUrl = status.baseUrl || 'https://api.mistral.ai/v1';
            if (status.defaultModel) {
                this.mistralDefaultModel = status.defaultModel;
            }
        },

        async loadConfig() {
            try {
                const values =
                    await this.systemConfigApiService.getValues(DOMAIN);
                if (values[`${DOMAIN}.mistralBaseUrl`]) {
                    this.mistralBaseUrl = values[`${DOMAIN}.mistralBaseUrl`];
                }
                if (values[`${DOMAIN}.mistralDefaultModel`]) {
                    this.mistralDefaultModel =
                        values[`${DOMAIN}.mistralDefaultModel`];
                }
                // Password fields are not returned; status.hasApiKey indicates presence.
                this.mistralApiKeySet =
                    !!values[`${DOMAIN}.mistralApiKey`] ||
                    this.mistralApiKeySet ||
                    !!this.status?.hasApiKey;
            } catch (error) {
                // keep defaults
            }
        },

        async loadModels() {
            this.isRefreshingModels = true;
            try {
                const textResponse = await this.froshAiApiService.models(
                    'mistral',
                    'text_generation',
                    'catalog'
                );
                this.models = textResponse.models || textResponse.items || [];
            } catch (error) {
                this.models = [];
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
                    [`${DOMAIN}.mistralBaseUrl`]: this.mistralBaseUrl,
                    [`${DOMAIN}.mistralDefaultModel`]: this.mistralDefaultModel,
                };
                if (this.mistralApiKey) {
                    payload[`${DOMAIN}.mistralApiKey`] = this.mistralApiKey;
                }

                await this.systemConfigApiService.saveValues(payload);
                this.mistralApiKey = '';
                if (payload[`${DOMAIN}.mistralApiKey`]) {
                    this.mistralApiKeySet = true;
                }

                this.createNotificationSuccess({
                    message: this.$tc('frosh-ai-settings.mistral.saveSuccess'),
                });
                this.$emit('saved');
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.mistral.saveError'),
                });
            } finally {
                this.isSaving = false;
            }
        },

        async onTest() {
            this.isTesting = true;
            try {
                const result = await this.froshAiApiService.testConnection(
                    'mistral',
                    this.mistralDefaultModel || null
                );
                if (result.success === false) {
                    throw new Error(result.error || 'Test failed');
                }
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.mistral.testSuccess',
                        0,
                        {
                            model:
                                result.model || this.mistralDefaultModel || '—',
                        }
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        error?.message ||
                        this.$tc('frosh-ai-settings.mistral.testError'),
                });
            } finally {
                this.isTesting = false;
            }
        },
    },
});
