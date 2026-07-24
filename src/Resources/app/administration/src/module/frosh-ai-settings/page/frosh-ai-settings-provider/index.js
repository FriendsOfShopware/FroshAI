import template from './frosh-ai-settings-provider.html.twig';
import './frosh-ai-settings-provider.scss';

const { Mixin } = Shopware;

Shopware.Component.register('frosh-ai-settings-provider', {
    template,

    inject: ['froshAiApiService', 'acl'],

    mixins: [Mixin.getByName('notification')],

    props: {
        providerId: {
            type: String,
            required: true,
        },
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.provider?.name || this.providerId),
        };
    },

    data() {
        return {
            isLoading: false,
            isSaving: false,
            isTesting: false,
            provider: null,
            status: null,
            componentName: null,
            componentMissing: false,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('frosh_ai_settings.editor');
        },

        hasProviderComponent() {
            if (!this.componentName) {
                return false;
            }

            // Prefer registry lookup; fall back to known built-in provider panels.
            try {
                const registry = Shopware.Component.getComponentRegistry?.();
                if (
                    registry?.has?.(this.componentName) ||
                    registry?.get?.(this.componentName)
                ) {
                    return true;
                }
            } catch (e) {
                // ignore
            }

            return [
                'frosh-ai-provider-openai',
                'frosh-ai-provider-openai-compatible',
                'frosh-ai-provider-gemini',
                'frosh-ai-provider-anthropic',
                'frosh-ai-provider-mistral',
            ].includes(this.componentName);
        },

        showProviderActions() {
            return (
                !this.isLoading && !!this.provider && this.hasProviderComponent
            );
        },

        statusVariant() {
            return this.provider?.configured ? 'success' : 'warning';
        },

        statusLabel() {
            return this.provider?.configured
                ? this.$tc('frosh-ai-settings.list.statusConfigured')
                : this.$tc('frosh-ai-settings.list.statusUnconfigured');
        },
    },

    watch: {
        providerId: {
            immediate: true,
            handler() {
                this.loadProvider();
            },
        },
    },

    methods: {
        async loadProvider() {
            this.isLoading = true;
            this.componentMissing = false;

            try {
                const detail = await this.froshAiApiService.provider(
                    this.providerId
                );
                this.provider = detail.provider;
                this.status = detail.status;
                this.componentName =
                    detail.component || `frosh-ai-provider-${this.providerId}`;
                this.componentMissing = !this.hasProviderComponent;
            } catch (error) {
                this.provider = null;
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.providerLoadError'
                    ),
                });
            } finally {
                this.isLoading = false;
            }
        },

        getProviderPanel() {
            const ref = this.$refs.providerPanel;
            // Vue 3 may wrap component refs
            return ref?.$ || ref || null;
        },

        async onSave() {
            const panel = this.getProviderPanel();
            if (!panel?.onSave || !this.canEdit) {
                return;
            }

            this.isSaving = true;
            try {
                await panel.onSave();
            } finally {
                this.isSaving = false;
            }
        },

        async onTestConnection() {
            const panel = this.getProviderPanel();
            if (!panel?.onTestConnection || !this.canEdit) {
                return;
            }

            this.isTesting = true;
            try {
                await panel.onTestConnection();
            } finally {
                this.isTesting = false;
            }
        },

        onProviderUpdated(payload = {}) {
            if (payload.provider) {
                this.provider = { ...this.provider, ...payload.provider };
            }
            if (payload.status) {
                this.status = payload.status;
            }
            // Soft refresh list-relevant fields
            this.loadProvider();
        },
    },
});
