import template from './frosh-ai-settings-index.html.twig';
import './frosh-ai-settings-index.scss';

const { Mixin } = Shopware;

const DOMAIN = 'FroshAI.config';

Shopware.Component.register('frosh-ai-settings-index', {
    template,

    inject: ['froshAiApiService', 'systemConfigApiService', 'acl'],

    mixins: [Mixin.getByName('notification')],

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    data() {
        return {
            isLoading: false,
            isSaving: false,
            isRefreshingModels: false,
            isLoadingTextModels: false,
            isLoadingImageModels: false,
            featuresEnabled: false,
            featureFlags: [
                { id: 'product_description', enabled: true },
                { id: 'image_generation', enabled: true },
            ],
            providers: [],
            stats: {
                providerCount: 0,
                configuredCount: 0,
            },
            defaults: {
                text_generation: { provider: null, model: null },
                image_generation: { provider: null, model: null },
            },
            textModels: [],
            imageModels: [],
            term: '',
            filter: 'all', // all | configured | unconfigured
            showCreateModal: false,
            isCreating: false,
            isTestingCreate: false,
            isLoadingCreateModels: false,
            createTestOk: null,
            createTestMessage: '',
            createModels: [],
            createForm: {
                id: '',
                name: '',
                baseUrl: 'http://127.0.0.1:11434/v1',
                apiKey: '',
                defaultModel: '',
            },
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('frosh_ai_settings.editor');
        },

        configuredProviders() {
            return this.providers.filter((provider) => provider.configured);
        },

        textProviderOptions() {
            return this.configuredProviders
                .filter((provider) =>
                    this.providerSupportsCapability(provider, 'text_generation')
                )
                .map((provider) => ({
                    value: provider.id,
                    label: provider.name,
                }));
        },

        imageProviderOptions() {
            return this.configuredProviders
                .filter((provider) =>
                    this.providerSupportsCapability(
                        provider,
                        'image_generation'
                    )
                )
                .map((provider) => ({
                    value: provider.id,
                    label: provider.name,
                }));
        },

        textModelOptions() {
            return this.buildModelOptions(
                this.textModels,
                this.defaults.text_generation?.model
            );
        },

        imageModelOptions() {
            return this.buildModelOptions(
                this.imageModels,
                this.defaults.image_generation?.model
            );
        },

        createModelOptions() {
            const options = this.createModels.map((modelId) => ({
                value: modelId,
                label: modelId,
            }));

            if (
                this.createForm.defaultModel &&
                !options.some(
                    (option) => option.value === this.createForm.defaultModel
                )
            ) {
                options.unshift({
                    value: this.createForm.defaultModel,
                    label: this.createForm.defaultModel,
                });
            }

            return options;
        },

        filterOptions() {
            return [
                {
                    value: 'all',
                    label: this.$tc('frosh-ai-settings.list.filterAll'),
                },
                {
                    value: 'configured',
                    label: this.$tc('frosh-ai-settings.list.filterConfigured'),
                },
                {
                    value: 'unconfigured',
                    label: this.$tc(
                        'frosh-ai-settings.list.filterUnconfigured'
                    ),
                },
            ];
        },

        /**
         * Providers card subtitle: card description + live configured counts.
         */
        providersSubtitle() {
            const configured = Number(
                this.stats?.configuredCount ??
                    this.providers.filter((provider) => provider.configured)
                        .length
            );
            const total = Number(
                this.stats?.providerCount ?? this.providers.length
            );

            let stats = this.$tc('frosh-ai-settings.list.stats', configured, {
                configured,
                total,
            });

            // Shopware snippet engines sometimes leave {placeholders} untouched.
            if (stats.includes('{configured}') || stats.includes('{total}')) {
                stats = stats
                    .replaceAll('{configured}', String(configured))
                    .replaceAll('{total}', String(total));
            }

            return `${this.$tc('frosh-ai-settings.list.cardSubtitle')} · ${stats}`;
        },

        filteredProviders() {
            const term = this.term.trim().toLowerCase();

            return this.providers.filter((provider) => {
                if (this.filter === 'configured' && !provider.configured) {
                    return false;
                }
                if (this.filter === 'unconfigured' && provider.configured) {
                    return false;
                }
                if (!term) {
                    return true;
                }

                const haystack = [
                    provider.name,
                    provider.id,
                    provider.description,
                    provider.summary,
                    ...(provider.authMethods || []),
                    ...(provider.capabilityLabels || []),
                ]
                    .join(' ')
                    .toLowerCase();

                return haystack.includes(term);
            });
        },

        columns() {
            return [
                {
                    property: 'name',
                    label: this.$tc('frosh-ai-settings.list.columns.name'),
                    rawData: true,
                    primary: true,
                    allowResize: true,
                },
                {
                    property: 'configured',
                    label: this.$tc('frosh-ai-settings.list.columns.status'),
                    rawData: true,
                    allowResize: true,
                    width: '140px',
                },
                {
                    property: 'summary',
                    label: this.$tc('frosh-ai-settings.list.columns.summary'),
                    rawData: true,
                    allowResize: true,
                },
                {
                    property: 'modelCount',
                    label: this.$tc('frosh-ai-settings.list.columns.models'),
                    rawData: true,
                    allowResize: true,
                    width: '110px',
                    align: 'right',
                },
                {
                    property: 'authMethods',
                    label: this.$tc('frosh-ai-settings.list.columns.auth'),
                    rawData: true,
                    allowResize: true,
                    width: '180px',
                },
            ];
        },
    },

    watch: {
        'defaults.text_generation.provider'(value, previous) {
            if (value === previous || this.isLoading) {
                return;
            }
            this.loadCapabilityModels('text_generation');
        },
        'defaults.image_generation.provider'(value, previous) {
            if (value === previous || this.isLoading) {
                return;
            }
            this.loadCapabilityModels('image_generation');
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        async createdComponent() {
            this.isLoading = true;

            try {
                await Promise.all([this.loadConfig(), this.loadStatus()]);
                await Promise.all([
                    this.loadCapabilityModels('text_generation'),
                    this.loadCapabilityModels('image_generation'),
                ]);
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

        async loadConfig() {
            const values = await this.systemConfigApiService.getValues(DOMAIN);
            this.featuresEnabled = !!values[`${DOMAIN}.featuresEnabled`];
            this.applyFeatureFlagsFromConfig(values);
        },

        async loadStatus() {
            const status = await this.froshAiApiService.status();
            this.providers = status.providers || [];
            this.stats = status.stats || {
                providerCount: this.providers.length,
                configuredCount: this.providers.filter((p) => p.configured)
                    .length,
            };
            if (typeof status.featuresEnabled === 'boolean') {
                this.featuresEnabled = status.featuresEnabled;
            }
            if (status.featureFlags) {
                this.applyFeatureFlags(status.featureFlags);
            }
            if (status.defaults) {
                this.applyDefaults(status.defaults);
            }
        },

        applyFeatureFlagsFromConfig(values) {
            const map = {
                product_description: `${DOMAIN}.featureProductDescription`,
                product_title: `${DOMAIN}.featureProductTitle`,
                product_seo: `${DOMAIN}.featureProductSeo`,
                image_generation: `${DOMAIN}.featureImageGeneration`,
                image_edit: `${DOMAIN}.featureImageEdit`,
            };
            this.featureFlags = Object.entries(map).map(([id, key]) => ({
                id,
                enabled:
                    values[key] === undefined || values[key] === null
                        ? true
                        : !!values[key],
            }));
        },

        applyFeatureFlags(payload) {
            if (typeof payload.master === 'boolean') {
                this.featuresEnabled = payload.master;
            }
            const list = Array.isArray(payload.features)
                ? payload.features
                : [];
            if (!list.length) {
                return;
            }
            this.featureFlags = list.map((feature) => ({
                id: feature.id,
                enabled: feature.enabled !== false,
            }));
        },

        featureFlagLabel(feature) {
            const key = `frosh-ai-settings.general.features.${feature.id}`;
            const translated = this.$tc(key);
            return translated === key
                ? feature.label || feature.id
                : translated;
        },

        featureFlagHelp(feature) {
            const key = `frosh-ai-settings.general.featuresHelp.${feature.id}`;
            const translated = this.$tc(key);
            return translated === key ? '' : translated;
        },

        applyDefaults(defaults) {
            const text = defaults.text_generation || {};
            const image = defaults.image_generation || {};
            this.defaults = {
                text_generation: {
                    provider: text.provider || null,
                    model: text.model || null,
                },
                image_generation: {
                    provider: image.provider || null,
                    model: image.model || null,
                },
            };
        },

        providerSupportsCapability(provider, capability) {
            const labels =
                provider.capabilityLabels || provider.capabilities || [];
            if (!labels.length) {
                // Unknown — allow for text, deny image unless openai.
                return (
                    capability === 'text_generation' || provider.id === 'openai'
                );
            }

            return labels.includes(capability);
        },

        buildModelOptions(models, selected) {
            const options = (models || []).map((model) => {
                const id = typeof model === 'string' ? model : model.id;
                const name =
                    typeof model === 'string' ? model : model.name || model.id;
                const ctx = model?.contextLimit
                    ? ` · ${new Intl.NumberFormat(undefined, { notation: 'compact' }).format(model.contextLimit)} ctx`
                    : '';

                return {
                    value: id,
                    label:
                        name === id ? `${id}${ctx}` : `${name} (${id})${ctx}`,
                };
            });

            if (
                selected &&
                !options.some((option) => option.value === selected)
            ) {
                options.unshift({ value: selected, label: selected });
            }

            return options;
        },

        /**
         * @param {'text_generation'|'image_generation'} capability
         */
        async loadCapabilityModels(capability) {
            const slot =
                capability === 'image_generation'
                    ? 'image_generation'
                    : 'text_generation';
            const providerId = this.defaults[slot]?.provider;
            const loadingKey =
                slot === 'image_generation'
                    ? 'isLoadingImageModels'
                    : 'isLoadingTextModels';
            const modelsKey =
                slot === 'image_generation' ? 'imageModels' : 'textModels';

            if (!providerId) {
                this[modelsKey] = [];
                return;
            }

            this[loadingKey] = true;

            try {
                let models = [];

                if (String(providerId).startsWith('compat.')) {
                    // Compatible endpoints only expose chat models.
                    if (capability !== 'text_generation') {
                        this[modelsKey] = [];
                        return;
                    }
                    const endpointId = String(providerId).replace(
                        /^compat\./,
                        ''
                    );
                    const response =
                        await this.froshAiApiService.compatibleEndpointModels(
                            endpointId
                        );
                    models = (response.models || []).map((row) => ({
                        id: row.id || row,
                        name: row.name || row.id || row,
                        capabilities: ['text_generation'],
                    }));
                } else {
                    const modelsDevId =
                        this.providers.find((p) => p.id === providerId)
                            ?.modelsDevId || providerId;
                    const source =
                        capability === 'image_generation'
                            ? 'catalog'
                            : providerId === 'openai'
                              ? 'auto'
                              : 'catalog';
                    const response = await this.froshAiApiService.models(
                        modelsDevId,
                        capability,
                        source
                    );
                    models = response.models || [];
                }

                this[modelsKey] = models;

                const current = this.defaults[slot].model;
                if (current && models.some((m) => (m.id || m) === current)) {
                    return;
                }
                if (!current && models[0]) {
                    this.defaults[slot].model = models[0].id || models[0];
                }
            } catch (error) {
                this[modelsKey] = [];
            } finally {
                this[loadingKey] = false;
            }
        },

        providerRoute(providerId) {
            return {
                name: 'frosh.ai.settings.provider',
                params: { providerId },
            };
        },

        statusVariant(provider) {
            return provider.configured ? 'success' : 'neutral';
        },

        statusLabel(provider) {
            return provider.configured
                ? this.$tc('frosh-ai-settings.list.statusConfigured')
                : this.$tc('frosh-ai-settings.list.statusUnconfigured');
        },

        authMethodLabel(method) {
            const key = `frosh-ai-settings.list.authMethod.${method}`;
            const translated = this.$tc(key);
            return translated === key ? method : translated;
        },

        async onSaveGeneral() {
            if (!this.canEdit) {
                return;
            }

            this.isSaving = true;

            try {
                const featureMap = {};
                this.featureFlags.forEach((feature) => {
                    featureMap[feature.id] = !!feature.enabled;
                });

                await Promise.all([
                    this.froshAiApiService.saveFeatureFlags({
                        master: this.featuresEnabled,
                        features: featureMap,
                    }),
                    this.froshAiApiService.saveDefaults({
                        text_generation: {
                            provider:
                                this.defaults.text_generation.provider || null,
                            model: this.defaults.text_generation.model || null,
                        },
                        image_generation: {
                            provider:
                                this.defaults.image_generation.provider || null,
                            model: this.defaults.image_generation.model || null,
                        },
                    }),
                ]);
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.saveSuccess'
                    ),
                });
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

        async onRefreshModels() {
            this.isRefreshingModels = true;

            try {
                await this.froshAiApiService.refreshModels();
                await this.loadStatus();
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.notifications.refreshSuccess',
                        0,
                        {
                            count: this.stats.providerCount,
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

        onAddCompatible() {
            this.createForm = {
                id: '',
                name: '',
                baseUrl: 'http://127.0.0.1:11434/v1',
                apiKey: '',
                defaultModel: '',
            };
            this.resetCreateTestResult();
            this.showCreateModal = true;
            // Prefill default base URL often points at local Ollama — try loading models.
            this.loadCreateModels();
        },

        onCloseCreateModal() {
            this.showCreateModal = false;
            this.resetCreateTestResult();
        },

        resetCreateTestResult() {
            this.createTestOk = null;
            this.createTestMessage = '';
            this.isTestingCreate = false;
            this.isLoadingCreateModels = false;
            this.createModels = [];
        },

        buildCreatePayload() {
            return {
                name: this.createForm.name || this.createForm.id || 'Custom',
                id: this.createForm.id || this.createForm.name || 'endpoint',
                baseUrl: (this.createForm.baseUrl || '').trim(),
                apiKey: this.createForm.apiKey,
                defaultModel: this.createForm.defaultModel,
                enabled: true,
            };
        },

        applyCreateModels(models, { preferDefault = true } = {}) {
            const ids = (models || [])
                .map((entry) => (typeof entry === 'string' ? entry : entry?.id))
                .filter((id) => typeof id === 'string' && id !== '');

            this.createModels = ids;

            if (preferDefault && !this.createForm.defaultModel && ids.length) {
                this.createForm.defaultModel = ids[0];
            }

            // Drop selection if it is no longer offered and we have live options.
            if (
                this.createForm.defaultModel &&
                ids.length &&
                !ids.includes(this.createForm.defaultModel)
            ) {
                this.createForm.defaultModel = ids[0];
            }

            return ids;
        },

        /**
         * Load models from the draft endpoint (GET {baseUrl}/models via probe API).
         * Does not show toasts — callers decide how to surface success/errors.
         *
         * @returns {Promise<{ success: boolean, models: string[], error?: string }>}
         */
        async loadCreateModels() {
            const baseUrl = (this.createForm.baseUrl || '').trim();
            if (!baseUrl) {
                this.createModels = [];
                return {
                    success: false,
                    models: [],
                    error: 'Base URL is required.',
                };
            }

            this.isLoadingCreateModels = true;

            try {
                const result =
                    await this.froshAiApiService.testCompatibleEndpoint(
                        this.buildCreatePayload()
                    );

                if (result.success) {
                    const rawModels = Array.isArray(result.models)
                        ? result.models
                        : result.sampleModel
                          ? [result.sampleModel]
                          : [];
                    const ids = this.applyCreateModels(rawModels);
                    return { success: true, models: ids };
                }

                this.createModels = [];

                return {
                    success: false,
                    models: [],
                    error:
                        result.error ||
                        this.$tc('frosh-ai-settings.compatible.testError'),
                };
            } catch (error) {
                this.createModels = [];

                return {
                    success: false,
                    models: [],
                    error:
                        error?.response?.data?.error ||
                        this.$tc('frosh-ai-settings.compatible.testError'),
                };
            } finally {
                this.isLoadingCreateModels = false;
            }
        },

        async onCreateConnectionFieldsBlur() {
            if (!(this.createForm.baseUrl || '').trim()) {
                return;
            }

            await this.loadCreateModels();
        },

        async onTestCreateCompatible() {
            const baseUrl = (this.createForm.baseUrl || '').trim();
            if (!baseUrl) {
                return;
            }

            this.isTestingCreate = true;
            this.createTestOk = null;
            this.createTestMessage = '';

            try {
                const result = await this.loadCreateModels();

                if (result.success) {
                    const count = result.models.length;
                    this.createTestOk = true;
                    this.createTestMessage = this.$tc(
                        'frosh-ai-settings.compatible.testSuccess',
                        count,
                        { count }
                    );
                    this.createNotificationSuccess({
                        message: this.createTestMessage,
                    });
                } else {
                    this.createTestOk = false;
                    this.createTestMessage =
                        result.error ||
                        this.$tc('frosh-ai-settings.compatible.testError');
                    this.createNotificationError({
                        message: this.createTestMessage,
                    });
                }
            } finally {
                this.isTestingCreate = false;
            }
        },

        async onCreateCompatible() {
            if (!this.canEdit) {
                return;
            }

            this.isCreating = true;

            try {
                const payload = this.buildCreatePayload();
                const result =
                    await this.froshAiApiService.createCompatibleEndpoint(
                        payload
                    );
                this.showCreateModal = false;
                this.resetCreateTestResult();
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.compatible.createSuccess'
                    ),
                });

                const providerId =
                    result.providerId ||
                    `compat.${result.endpoint?.id || payload.id}`;
                this.$router.push({
                    name: 'frosh.ai.settings.provider',
                    params: { providerId },
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        this.$tc('frosh-ai-settings.compatible.createError'),
                });
            } finally {
                this.isCreating = false;
            }
        },
    },
});
