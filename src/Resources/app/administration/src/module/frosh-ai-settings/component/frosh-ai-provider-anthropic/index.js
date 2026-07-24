import template from './frosh-ai-provider-anthropic.html.twig';
import './frosh-ai-provider-anthropic.scss';

const { Mixin } = Shopware;

const DOMAIN = 'FroshAI.config';

/**
 * Provider panel for Anthropic Claude (API key).
 */
Shopware.Component.register('frosh-ai-provider-anthropic', {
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
            anthropicApiKey: '',
            anthropicApiKeySet: false,
            anthropicBaseUrl: 'https://api.anthropic.com',
            anthropicDefaultModel: 'claude-sonnet-4-5',
            models: [],
        };
    },

    computed: {
        textModelOptions() {
            return this.buildModelOptions(
                this.models,
                this.anthropicDefaultModel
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
            this.anthropicApiKeySet = !!status.hasApiKey || !!status.configured;
            this.anthropicBaseUrl =
                status.baseUrl || 'https://api.anthropic.com';
            if (status.defaultModel) {
                this.anthropicDefaultModel = status.defaultModel;
            }
        },

        async loadConfig() {
            try {
                const values =
                    await this.systemConfigApiService.getValues(DOMAIN);
                if (values[`${DOMAIN}.anthropicBaseUrl`]) {
                    this.anthropicBaseUrl =
                        values[`${DOMAIN}.anthropicBaseUrl`];
                }
                if (values[`${DOMAIN}.anthropicDefaultModel`]) {
                    this.anthropicDefaultModel =
                        values[`${DOMAIN}.anthropicDefaultModel`];
                }
                // Password fields are not returned; status.hasApiKey indicates presence.
                this.anthropicApiKeySet =
                    !!values[`${DOMAIN}.anthropicApiKey`] ||
                    this.anthropicApiKeySet ||
                    !!this.status?.hasApiKey;
            } catch (error) {
                // keep defaults
            }
        },

        async loadModels() {
            this.isRefreshingModels = true;
            try {
                const textResponse = await this.froshAiApiService.models(
                    'anthropic',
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
                    [`${DOMAIN}.anthropicBaseUrl`]: this.anthropicBaseUrl,
                    [`${DOMAIN}.anthropicDefaultModel`]:
                        this.anthropicDefaultModel,
                };
                if (this.anthropicApiKey) {
                    payload[`${DOMAIN}.anthropicApiKey`] = this.anthropicApiKey;
                }

                await this.systemConfigApiService.saveValues(payload);
                this.anthropicApiKey = '';
                if (payload[`${DOMAIN}.anthropicApiKey`]) {
                    this.anthropicApiKeySet = true;
                }

                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.anthropic.saveSuccess'
                    ),
                });
                this.$emit('saved');
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.anthropic.saveError'),
                });
            } finally {
                this.isSaving = false;
            }
        },

        async onTest() {
            this.isTesting = true;
            try {
                const result = await this.froshAiApiService.testConnection(
                    'anthropic',
                    this.anthropicDefaultModel || null
                );
                if (result.success === false) {
                    throw new Error(result.error || 'Test failed');
                }
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.anthropic.testSuccess',
                        0,
                        {
                            model:
                                result.model ||
                                this.anthropicDefaultModel ||
                                '—',
                        }
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        error?.message ||
                        this.$tc('frosh-ai-settings.anthropic.testError'),
                });
            } finally {
                this.isTesting = false;
            }
        },
    },
});
