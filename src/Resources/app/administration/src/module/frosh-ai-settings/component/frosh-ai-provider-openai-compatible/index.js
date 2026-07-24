import template from './frosh-ai-provider-openai-compatible.html.twig';
import './frosh-ai-provider-openai-compatible.scss';

const { Mixin } = Shopware;

/**
 * Config panel for a merchant-defined OpenAI-compatible endpoint
 * (Ollama, OpenRouter, Azure, LiteLLM, …).
 */
Shopware.Component.register('frosh-ai-provider-openai-compatible', {
    template,

    inject: ['froshAiApiService'],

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
            isDeleting: false,
            name: '',
            baseUrl: '',
            apiKey: '',
            hasApiKey: false,
            organization: '',
            defaultModel: '',
            enabled: true,
            models: [],
        };
    },

    computed: {
        endpointId() {
            return (
                this.status?.endpoint?.id ||
                this.provider?.id?.replace(/^compat\./, '') ||
                ''
            );
        },

        modelOptions() {
            const options = this.models.map((model) => ({
                value: model.id,
                label: model.name || model.id,
            }));

            if (
                this.defaultModel &&
                !options.some((o) => o.value === this.defaultModel)
            ) {
                options.unshift({
                    value: this.defaultModel,
                    label: this.defaultModel,
                });
            }

            return options;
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
        this.loadModels();
    },

    methods: {
        applyStatus(status) {
            const endpoint = status.endpoint || {};
            this.name = endpoint.name || this.provider?.name || '';
            this.baseUrl = endpoint.baseUrl || status.baseUrl || '';
            this.hasApiKey = !!(endpoint.hasApiKey || status.hasApiKey);
            this.apiKey = '';
            this.organization =
                endpoint.organization || status.organization || '';
            this.defaultModel =
                endpoint.defaultModel || status.defaultModel || '';
            this.enabled = endpoint.enabled !== false;
        },

        async loadModels() {
            if (!this.endpointId) {
                return;
            }

            try {
                const response =
                    await this.froshAiApiService.compatibleEndpointModels(
                        this.endpointId
                    );
                this.models = response.models || [];
            } catch (error) {
                this.models = [];
            }
        },

        buildPayload() {
            return {
                id: this.endpointId,
                name: this.name,
                baseUrl: this.baseUrl,
                organization: this.organization,
                defaultModel: this.defaultModel,
                enabled: this.enabled,
                ...(this.apiKey !== '' ? { apiKey: this.apiKey } : {}),
            };
        },

        async onSave() {
            if (!this.canEdit || !this.endpointId) {
                return;
            }

            this.isSaving = true;

            try {
                await this.froshAiApiService.updateCompatibleEndpoint(
                    this.endpointId,
                    this.buildPayload()
                );
                this.apiKey = '';
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.saveSuccess'
                    ),
                });
                this.$emit('updated');
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        this.$tc('frosh-ai-settings.notifications.saveError'),
                });
            } finally {
                this.isSaving = false;
            }
        },

        async onTestConnection() {
            if (!this.canEdit) {
                return;
            }

            this.isTesting = true;

            try {
                await this.onSave();
                const result = await this.froshAiApiService.testConnection(
                    this.provider.id,
                    this.defaultModel || null
                );

                if (result.success) {
                    this.createNotificationSuccess({
                        message: this.$tc(
                            'frosh-ai-settings.notifications.testSuccess',
                            0,
                            {
                                model: result.model,
                            }
                        ),
                    });
                } else {
                    this.createNotificationError({
                        message:
                            result.error ||
                            this.$tc(
                                'frosh-ai-settings.notifications.testError'
                            ),
                    });
                }
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        error?.message ||
                        this.$tc('frosh-ai-settings.notifications.testError'),
                });
            } finally {
                this.isTesting = false;
            }
        },

        async onRefreshModels() {
            this.isRefreshingModels = true;
            try {
                await this.loadModels();
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.refreshSuccess',
                        0,
                        {
                            count: this.models.length,
                        }
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.refreshError'
                    ),
                });
            } finally {
                this.isRefreshingModels = false;
            }
        },

        async onDelete() {
            if (!this.canEdit || !this.endpointId) {
                return;
            }

            this.isDeleting = true;
            try {
                await this.froshAiApiService.deleteCompatibleEndpoint(
                    this.endpointId
                );
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.compatible.deleteSuccess'
                    ),
                });
                this.$router.push({ name: 'frosh.ai.settings.index' });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        this.$tc('frosh-ai-settings.compatible.deleteError'),
                });
            } finally {
                this.isDeleting = false;
            }
        },
    },
});
