import template from './frosh-ai-settings-playground.html.twig';
import './frosh-ai-settings-playground.scss';

const { Mixin } = Shopware;

Shopware.Component.register('frosh-ai-settings-playground', {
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
            isSending: false,
            providers: [],
            defaults: {},
            models: [],
            modelsSource: 'catalog',
            mode: 'text', // text | image | image-edit
            providerId: null,
            modelId: null,
            systemPrompt:
                'You are a helpful assistant for a Shopware merchant.',
            userPrompt: '',
            temperature: 0.7,
            maxTokens: 512,
            imageSize: '1024x1024',
            imageQuality: null,
            sourceImageDataUri: null,
            sourceImageName: null,
            isSavingMedia: false,
            result: null,
            error: null,
            imageFeatureEnabled: true,
            imageEditFeatureEnabled: true,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('frosh_ai_settings.editor');
        },

        isImageMode() {
            return this.mode === 'image' || this.mode === 'image-edit';
        },

        isImageEditMode() {
            return this.mode === 'image-edit';
        },

        modeOptions() {
            const options = [
                {
                    value: 'text',
                    label: this.$tc('frosh-ai-settings.playground.modeText'),
                },
            ];
            if (this.imageFeatureEnabled) {
                options.push({
                    value: 'image',
                    label: this.$tc('frosh-ai-settings.playground.modeImage'),
                });
            }
            if (this.imageEditFeatureEnabled) {
                options.push({
                    value: 'image-edit',
                    label: this.$tc(
                        'frosh-ai-settings.playground.modeImageEdit'
                    ),
                });
            }

            return options;
        },

        imageSizeOptions() {
            return [
                { value: '1024x1024', label: '1024×1024' },
                { value: '1024x1792', label: '1024×1792' },
                { value: '1792x1024', label: '1792×1024' },
                { value: '512x512', label: '512×512' },
            ];
        },

        configuredProviders() {
            return this.providers.filter((provider) => {
                if (!provider.configured) {
                    return false;
                }
                if (!this.isImageMode) {
                    return true;
                }

                return this.providerSupportsCapability(
                    provider,
                    'image_generation'
                );
            });
        },

        providerOptions() {
            return this.configuredProviders.map((provider) => ({
                value: provider.id,
                label: `${provider.name}${provider.summary ? ` — ${provider.summary}` : ''}`,
            }));
        },

        modelOptions() {
            const options = this.models.map((model) => {
                const ctx = model.contextLimit
                    ? ` · ${this.formatNumber(model.contextLimit)} ctx`
                    : '';

                return {
                    value: model.id,
                    label: `${model.name || model.id} (${model.id})${ctx}`,
                };
            });

            if (
                this.modelId &&
                !options.some((o) => o.value === this.modelId)
            ) {
                options.unshift({ value: this.modelId, label: this.modelId });
            }

            return options;
        },

        canSend() {
            if (
                !this.canEdit ||
                this.isSending ||
                this.userPrompt.trim() === ''
            ) {
                return false;
            }
            if (this.isImageEditMode && !this.sourceImageDataUri) {
                return false;
            }
            return true;
        },

        primaryActionLabel() {
            if (this.isImageEditMode) {
                return this.$tc('frosh-ai-settings.playground.editImage');
            }
            if (this.isImageMode) {
                return this.$tc('frosh-ai-settings.playground.generateImage');
            }
            return this.$tc('frosh-ai-settings.playground.send');
        },

        hasResult() {
            return !!this.result;
        },

        resultImages() {
            return this.result?.images || [];
        },

        isImageResult() {
            return this.hasResult && this.result?.kind === 'image';
        },
    },

    watch: {
        providerId(value) {
            if (value) {
                this.loadModels(value);
            } else {
                this.models = [];
                this.modelId = null;
            }
        },
        mode() {
            this.onModeChange();
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        providerSupportsCapability(provider, capability) {
            const labels =
                provider.capabilityLabels || provider.capabilities || [];
            if (!labels.length) {
                return (
                    capability === 'text_generation' || provider.id === 'openai'
                );
            }

            return labels.includes(capability);
        },

        resolveFeatureEnabled(status, featureId) {
            if (status?.featuresEnabled === false) {
                return false;
            }
            const list = status?.featureFlags?.features;
            if (!Array.isArray(list)) {
                return true;
            }
            const feature = list.find((row) => row.id === featureId);
            if (!feature) {
                return true;
            }

            return feature.effective !== false && feature.enabled !== false;
        },

        async createdComponent() {
            this.isLoading = true;

            try {
                const status = await this.froshAiApiService.status();
                this.providers = status.providers || [];
                this.defaults = status.defaults || {};
                this.imageFeatureEnabled =
                    this.resolveFeatureEnabled(status, 'image_generation') &&
                    status.imageGenerationAvailable !== false;
                this.imageEditFeatureEnabled =
                    this.resolveFeatureEnabled(status, 'image_edit') &&
                    status.imageEditAvailable !== false;
                if (this.mode === 'image' && !this.imageFeatureEnabled) {
                    this.mode = 'text';
                }
                if (
                    this.mode === 'image-edit' &&
                    !this.imageEditFeatureEnabled
                ) {
                    this.mode = 'text';
                }
                this.applyDefaultSelection();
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

        applyDefaultSelection() {
            const capability = this.isImageMode
                ? 'image_generation'
                : 'text_generation';
            const shopDefault = this.defaults[capability] || {};

            if (
                shopDefault.provider &&
                this.configuredProviders.some(
                    (p) => p.id === shopDefault.provider
                )
            ) {
                this.providerId = shopDefault.provider;
                this.modelId = shopDefault.model || null;
                return;
            }

            const first = this.configuredProviders[0];
            if (first) {
                this.providerId = first.id;
                if (!this.isImageMode && first.status?.defaultModel) {
                    this.modelId = first.status.defaultModel;
                }
            } else {
                this.providerId = null;
                this.modelId = null;
            }
        },

        async onModeChange() {
            this.onClear();
            this.applyDefaultSelection();
            if (this.providerId) {
                await this.loadModels(this.providerId);
            }
        },

        async loadModels(providerId) {
            const capability = this.isImageMode
                ? 'image_generation'
                : 'text_generation';

            try {
                if (String(providerId).startsWith('compat.')) {
                    if (this.isImageMode) {
                        this.models = [];
                        this.modelId = null;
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
                    this.models = response.models || [];
                    this.modelsSource = 'compatible';
                } else {
                    const modelsDevId =
                        this.providers.find((p) => p.id === providerId)
                            ?.modelsDevId || providerId;
                    const source = this.isImageMode
                        ? 'catalog'
                        : providerId === 'openai'
                          ? 'auto'
                          : 'catalog';
                    const response = await this.froshAiApiService.models(
                        modelsDevId,
                        capability,
                        source
                    );
                    this.models = response.models || [];
                    this.modelsSource = response.source || 'catalog';
                }

                if (
                    this.modelId &&
                    this.models.some((m) => m.id === this.modelId)
                ) {
                    return;
                }

                const shopDefault = this.defaults[capability] || {};
                if (
                    shopDefault.provider === providerId &&
                    shopDefault.model &&
                    this.models.some((m) => m.id === shopDefault.model)
                ) {
                    this.modelId = shopDefault.model;
                    return;
                }

                const provider = this.providers.find(
                    (p) => p.id === providerId
                );
                const preferred = !this.isImageMode
                    ? provider?.status?.defaultModel
                    : null;
                if (preferred && this.models.some((m) => m.id === preferred)) {
                    this.modelId = preferred;
                    return;
                }

                this.modelId = this.models[0]?.id || null;
            } catch (error) {
                this.models = [];
            }
        },

        formatNumber(value) {
            return new Intl.NumberFormat(undefined, {
                notation: 'compact',
            }).format(value);
        },

        async onSend() {
            if (!this.canSend) {
                return;
            }

            this.isSending = true;
            this.error = null;
            this.result = null;

            try {
                if (this.isImageMode) {
                    await this.sendImage();
                } else {
                    await this.sendText();
                }
            } catch (error) {
                this.error =
                    error?.response?.data?.error ||
                    error?.message ||
                    this.$tc('frosh-ai-settings.playground.sendError');
            } finally {
                this.isSending = false;
            }
        },

        async sendText() {
            const response = await this.froshAiApiService.playground({
                provider: this.providerId,
                model: this.modelId || null,
                system: this.systemPrompt,
                user: this.userPrompt,
                temperature: this.temperature,
                maxTokens: this.maxTokens > 0 ? this.maxTokens : null,
            });

            if (!response.success) {
                this.error =
                    response.error ||
                    this.$tc('frosh-ai-settings.playground.sendError');
                return;
            }

            this.result = { ...response, kind: 'text' };
        },

        async sendImage() {
            const payload = {
                provider: this.providerId || null,
                model: this.modelId || null,
                prompt: this.userPrompt,
                size: this.imageSize,
                quality: this.imageQuality || null,
                count: 1,
            };

            if (this.isImageEditMode) {
                if (!this.sourceImageDataUri) {
                    this.error = this.$tc(
                        'frosh-ai-settings.playground.needSourceImage'
                    );
                    return;
                }
                payload.sourceImages = [{ dataUri: this.sourceImageDataUri }];
            }

            const response =
                await this.froshAiApiService.playgroundImage(payload);

            if (!response.success) {
                this.error =
                    response.error ||
                    this.$tc('frosh-ai-settings.playground.sendError');
                return;
            }

            this.result = { ...response, kind: 'image' };
        },

        imagePreviewSrc(image) {
            if (image?.dataUri) {
                return image.dataUri;
            }
            if (image?.b64Json) {
                return `data:image/png;base64,${image.b64Json}`;
            }
            if (image?.url) {
                return image.url;
            }

            return null;
        },

        onPickSourceImage(event) {
            const file = event?.target?.files?.[0];
            if (!file) {
                return;
            }
            if (!String(file.type || '').startsWith('image/')) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.playground.invalidImageFile'
                    ),
                });
                return;
            }
            const maxBytes = 10 * 1024 * 1024;
            if (file.size > maxBytes) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.playground.imageTooLarge'
                    ),
                });
                return;
            }

            const reader = new FileReader();
            reader.onload = () => {
                this.sourceImageDataUri =
                    typeof reader.result === 'string' ? reader.result : null;
                this.sourceImageName = file.name || 'source';
            };
            reader.onerror = () => {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.playground.imageReadError'
                    ),
                });
            };
            reader.readAsDataURL(file);
        },

        onClearSourceImage() {
            this.sourceImageDataUri = null;
            this.sourceImageName = null;
        },

        useResultAsSource() {
            const first = this.resultImages[0];
            const src = this.imagePreviewSrc(first);
            if (!src) {
                return;
            }
            this.sourceImageDataUri = src;
            this.sourceImageName = 'edited-result';
            this.mode = 'image-edit';
            this.onClear();
        },

        async onSaveResultToMedia() {
            const first = this.resultImages[0];
            if (!first?.b64Json && !first?.dataUri) {
                this.createNotificationError({
                    message: this.$tc(
                        'frosh-ai-settings.playground.saveMediaError'
                    ),
                });
                return;
            }

            this.isSavingMedia = true;
            try {
                const response = await this.froshAiApiService.saveImageToMedia({
                    b64Json: first.b64Json || null,
                    dataUri: first.dataUri || this.imagePreviewSrc(first),
                    fileName: `frosh-ai-${Date.now()}`,
                    folder: 'product',
                    private: false,
                });
                if (!response.success) {
                    throw new Error(response.error || 'save failed');
                }
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.playground.saveMediaSuccess',
                        0,
                        {
                            fileName: response.fileName || response.mediaId,
                        }
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message:
                        error?.response?.data?.error ||
                        error?.message ||
                        this.$tc('frosh-ai-settings.playground.saveMediaError'),
                });
            } finally {
                this.isSavingMedia = false;
            }
        },

        onClear() {
            this.result = null;
            this.error = null;
        },

        onResetPrompt() {
            this.userPrompt = '';
            this.systemPrompt =
                'You are a helpful assistant for a Shopware merchant.';
            this.temperature = 0.7;
            this.maxTokens = 512;
            this.imageSize = '1024x1024';
            this.imageQuality = null;
            this.onClearSourceImage();
            this.onClear();
        },
    },
});
