import template from './frosh-ai-provider-openai.html.twig';
import './frosh-ai-provider-openai.scss';

const { Mixin } = Shopware;

const DOMAIN = 'FroshAI.config';

/**
 * Provider-specific configuration panel for OpenAI.
 * Registered as frosh-ai-provider-openai and loaded by the generic provider detail shell.
 */
Shopware.Component.register('frosh-ai-provider-openai', {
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
            isStartingDeviceAuth: false,
            isDisconnectingDevice: false,
            openAiApiKey: '',
            openAiApiKeySet: false,
            openAiBaseUrl: 'https://api.openai.com/v1',
            openAiOrganization: '',
            openAiDefaultModel: 'gpt-4o',
            openAiAuthMode: 'auto',
            models: [],
            modelsSource: 'catalog',
            deviceSession: null,
            devicePollTimer: null,
            deviceExpiresAt: null,
            deviceSecondsLeft: 0,
            deviceCountdownTimer: null,
            chatGpt: {
                connected: false,
                email: null,
                planType: null,
            },
            effectiveAuthMode: null,
        };
    },

    computed: {
        isChatGptConnected() {
            return !!this.chatGpt.connected;
        },

        modelOptions() {
            const options = this.models.map((model) => {
                const context = model.contextLimit
                    ? ` · ${this.formatNumber(model.contextLimit)} ctx`
                    : '';

                return {
                    value: model.id,
                    label: `${model.name} (${model.id})${context}`,
                };
            });

            if (
                this.openAiDefaultModel &&
                !options.some(
                    (option) => option.value === this.openAiDefaultModel
                )
            ) {
                options.unshift({
                    value: this.openAiDefaultModel,
                    label: this.openAiDefaultModel,
                });
            }

            return options;
        },

        authModeOptions() {
            return [
                {
                    value: 'auto',
                    label: this.$tc('frosh-ai-settings.openai.authModeAuto'),
                },
                {
                    value: 'device',
                    label: this.$tc('frosh-ai-settings.openai.authModeDevice'),
                },
                {
                    value: 'api_key',
                    label: this.$tc('frosh-ai-settings.openai.authModeApiKey'),
                },
            ];
        },

        effectiveAuthLabel() {
            if (this.effectiveAuthMode === 'device') {
                return this.$tc('frosh-ai-settings.openai.effectiveDevice');
            }
            if (this.effectiveAuthMode === 'api_key') {
                return this.$tc('frosh-ai-settings.openai.effectiveApiKey');
            }

            return this.$tc('frosh-ai-settings.openai.effectiveNone');
        },

        deviceCodeDisplay() {
            return this.deviceSession?.userCode || '';
        },

        deviceVerificationUrl() {
            return (
                this.deviceSession?.verificationUrl ||
                'https://auth.openai.com/codex/device'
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
        this.loadModels();
    },

    beforeUnmount() {
        this.stopDevicePolling();
    },

    methods: {
        applyStatus(status) {
            this.openAiApiKeySet = !!status.hasApiKey;
            this.openAiBaseUrl = status.baseUrl || this.openAiBaseUrl;
            this.openAiOrganization = status.organization || '';
            this.openAiDefaultModel =
                status.defaultModel || this.openAiDefaultModel;
            this.openAiAuthMode = status.authMode || 'auto';
            this.effectiveAuthMode = status.effectiveAuthMode || null;

            const cg = status.chatGpt || {};
            this.chatGpt = {
                connected: !!cg.connected,
                email: cg.email || null,
                planType: cg.planType || null,
            };
        },

        async loadModels() {
            try {
                // Prefer live ChatGPT / API models when authenticated; falls back to models.dev.
                const response = await this.froshAiApiService.models(
                    'openai',
                    'text_generation',
                    'auto'
                );
                this.models = response.models || [];
                this.modelsSource = response.source || 'catalog';
            } catch (error) {
                // Non-fatal — model select still allows free-text via custom option.
                this.modelsSource = 'catalog';
            }
        },

        formatNumber(value) {
            return new Intl.NumberFormat(undefined, {
                notation: 'compact',
            }).format(value);
        },

        buildSavePayload() {
            const payload = {
                [`${DOMAIN}.openAiBaseUrl`]:
                    this.openAiBaseUrl || 'https://api.openai.com/v1',
                [`${DOMAIN}.openAiOrganization`]: this.openAiOrganization || '',
                [`${DOMAIN}.openAiDefaultModel`]:
                    this.openAiDefaultModel || 'gpt-4o',
                [`${DOMAIN}.openAiAuthMode`]: this.openAiAuthMode || 'auto',
            };

            if (this.openAiApiKey !== '') {
                payload[`${DOMAIN}.openAiApiKey`] = this.openAiApiKey;
            }

            return payload;
        },

        async onSave() {
            if (!this.canEdit) {
                return;
            }

            this.isSaving = true;

            try {
                await this.systemConfigApiService.saveValues(
                    this.buildSavePayload()
                );
                this.openAiApiKey = '';
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.saveSuccess'
                    ),
                });
                this.$emit('updated');
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.saveError'
                    ),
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
                await this.systemConfigApiService.saveValues(
                    this.buildSavePayload()
                );
                this.openAiApiKey = '';

                const result = await this.froshAiApiService.testConnection(
                    'openai',
                    this.openAiDefaultModel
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
                    this.$emit('updated');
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
                await this.froshAiApiService.refreshModels();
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
                this.$emit('updated');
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

        async onStartDeviceAuth() {
            if (!this.canEdit) {
                return;
            }

            this.isStartingDeviceAuth = true;
            this.stopDevicePolling();

            try {
                const session = await this.froshAiApiService.startDeviceAuth();
                if (!session.success && session.error) {
                    throw new Error(session.error);
                }

                this.deviceSession = {
                    verificationUrl: session.verificationUrl,
                    userCode: session.userCode,
                    deviceAuthId: session.deviceAuthId,
                    interval: session.interval || 5,
                    expiresIn: session.expiresIn || 900,
                };
                this.deviceExpiresAt =
                    Date.now() + this.deviceSession.expiresIn * 1000;
                this.startDeviceCountdown();
                this.startDevicePolling();

                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.deviceStarted'
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        error?.message ||
                        this.$tc(
                            'frosh-ai-settings.notifications.deviceStartError'
                        ),
                });
            } finally {
                this.isStartingDeviceAuth = false;
            }
        },

        startDevicePolling() {
            if (!this.deviceSession) {
                return;
            }

            const intervalMs =
                Math.max(2, this.deviceSession.interval || 5) * 1000;

            const tick = async () => {
                if (!this.deviceSession) {
                    return;
                }

                if (this.deviceExpiresAt && Date.now() > this.deviceExpiresAt) {
                    this.stopDevicePolling();
                    this.deviceSession = null;
                    this.createNotificationError({
                        message: this.$tc(
                            'frosh-ai-settings.notifications.deviceExpired'
                        ),
                    });
                    return;
                }

                try {
                    const result = await this.froshAiApiService.pollDeviceAuth(
                        this.deviceSession.deviceAuthId,
                        this.deviceSession.userCode
                    );

                    if (result.status === 'complete') {
                        this.stopDevicePolling();
                        this.deviceSession = null;
                        this.createNotificationSuccess({
                            message: this.$tc(
                                'frosh-ai-settings.notifications.deviceConnected',
                                0,
                                {
                                    email: result.credentials?.email || '',
                                }
                            ),
                        });
                        this.$emit('updated');
                        return;
                    }
                } catch (error) {
                    if (error?.response?.status >= 500) {
                        return;
                    }
                }

                this.devicePollTimer = window.setTimeout(tick, intervalMs);
            };

            this.devicePollTimer = window.setTimeout(tick, intervalMs);
        },

        startDeviceCountdown() {
            this.stopDeviceCountdown();
            const update = () => {
                if (!this.deviceExpiresAt) {
                    this.deviceSecondsLeft = 0;
                    return;
                }
                this.deviceSecondsLeft = Math.max(
                    0,
                    Math.ceil((this.deviceExpiresAt - Date.now()) / 1000)
                );
            };
            update();
            this.deviceCountdownTimer = window.setInterval(update, 1000);
        },

        stopDeviceCountdown() {
            if (this.deviceCountdownTimer) {
                window.clearInterval(this.deviceCountdownTimer);
                this.deviceCountdownTimer = null;
            }
        },

        stopDevicePolling() {
            if (this.devicePollTimer) {
                window.clearTimeout(this.devicePollTimer);
                this.devicePollTimer = null;
            }
            this.stopDeviceCountdown();
        },

        onCancelDeviceAuth() {
            this.stopDevicePolling();
            this.deviceSession = null;
        },

        async onDisconnectDevice() {
            if (!this.canEdit) {
                return;
            }

            this.isDisconnectingDevice = true;

            try {
                await this.froshAiApiService.disconnectDeviceAuth();
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.deviceDisconnected'
                    ),
                });
                this.$emit('updated');
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.deviceDisconnectError'
                    ),
                });
            } finally {
                this.isDisconnectingDevice = false;
            }
        },

        onCopyDeviceCode() {
            if (!this.deviceCodeDisplay || !navigator.clipboard) {
                return;
            }

            navigator.clipboard.writeText(this.deviceCodeDisplay).then(() => {
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.deviceCodeCopied'
                    ),
                });
            });
        },
    },
});
