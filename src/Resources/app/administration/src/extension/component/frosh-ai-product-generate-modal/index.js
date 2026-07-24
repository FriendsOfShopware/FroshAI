import template from './frosh-ai-product-generate-modal.html.twig';
import './frosh-ai-product-generate-modal.scss';

const { Mixin } = Shopware;

const FIELD_KEYS = [
    'title',
    'description',
    'metaTitle',
    'metaDescription',
    'keywords',
    'openGraph',
];

const STORAGE_PREFIX = 'frosh-ai.product-generate';

/**
 * Product "Generate with AI" modal.
 *
 * Important: sw-modal moves its $el onto document.body. Do not wrap in <teleport>,
 * and do not mutate the product entity until after the modal is closed (otherwise
 * Vue hits insertBefore / processCommentNode errors while reconciling the form).
 */
Shopware.Component.register('frosh-ai-product-generate-modal', {
    template,

    inject: ['froshAiApiService', 'acl'],

    mixins: [Mixin.getByName('notification')],

    props: {
        product: {
            type: Object,
            required: true,
        },
        allowEdit: {
            type: Boolean,
            required: false,
            default: true,
        },
        /**
         * 'general' → title + description preselected
         * 'seo' → SEO fields preselected
         */
        preset: {
            type: String,
            required: false,
            default: 'general',
            validator: (value) => ['general', 'seo'].includes(value),
        },
    },

    emits: ['close', 'generated'],

    data() {
        return {
            isLoadingStatus: false,
            isGenerating: false,
            titleEnabled: false,
            descriptionEnabled: false,
            seoEnabled: false,
            tones: [],
            defaultTone: 'professional',
            tone: 'professional',
            extraInstructions: '',
            fillEmptyOnly: true,
            fields: {
                title: false,
                description: false,
                metaTitle: false,
                metaDescription: false,
                keywords: false,
                openGraph: false,
            },
            fieldError: null,
            progressText: '',
        };
    },

    computed: {
        canEdit() {
            return this.allowEdit && this.acl.can('product.editor');
        },

        anyFeatureAvailable() {
            return (
                this.titleEnabled || this.descriptionEnabled || this.seoEnabled
            );
        },

        storageKey() {
            return `${STORAGE_PREFIX}.${this.preset}`;
        },

        fieldLabelTitle() {
            return this.labelWithFilled('title');
        },
        fieldLabelDescription() {
            return this.labelWithFilled('description');
        },
        fieldLabelMetaTitle() {
            return this.labelWithFilled('metaTitle');
        },
        fieldLabelMetaDescription() {
            return this.labelWithFilled('metaDescription');
        },
        fieldLabelKeywords() {
            return this.labelWithFilled('keywords');
        },
        fieldLabelOpenGraph() {
            return this.labelWithFilled('openGraph');
        },

        toneOptions() {
            if (this.tones.length) {
                return this.tones.map((tone) => ({
                    value: tone.id,
                    label: tone.label || tone.id,
                }));
            }

            return [
                {
                    value: 'professional',
                    label: this.$tc(
                        'frosh-ai-product.modal.tones.professional'
                    ),
                },
                {
                    value: 'casual',
                    label: this.$tc('frosh-ai-product.modal.tones.casual'),
                },
                {
                    value: 'luxury',
                    label: this.$tc('frosh-ai-product.modal.tones.luxury'),
                },
                {
                    value: 'technical',
                    label: this.$tc('frosh-ai-product.modal.tones.technical'),
                },
                {
                    value: 'playful',
                    label: this.$tc('frosh-ai-product.modal.tones.playful'),
                },
            ];
        },

        contentLanguage() {
            const storeLanguage = Shopware.Store.get('context')?.api?.language;
            const languageId =
                Shopware.Context?.api?.languageId || storeLanguage?.id || null;

            const locale =
                storeLanguage?.translationCode?.code ||
                storeLanguage?.locale?.code ||
                null;

            const name =
                storeLanguage?.name || storeLanguage?.translated?.name || null;

            return {
                id: languageId,
                locale,
                name,
            };
        },

        languageHint() {
            const { locale, name } = this.contentLanguage;
            if (name && locale) {
                return this.$tc('frosh-ai-product.modal.languageHintNamed', 0, {
                    name,
                    locale,
                });
            }
            if (locale) {
                return this.$tc(
                    'frosh-ai-product.modal.languageHintLocale',
                    0,
                    { locale }
                );
            }

            return this.$tc('frosh-ai-product.modal.languageHintFallback');
        },

        selectedFieldKeys() {
            return FIELD_KEYS.filter((key) => this.fields[key]);
        },

        selectedFieldCount() {
            return this.selectedFieldKeys.length;
        },

        effectiveFieldKeys() {
            return this.selectedFieldKeys.filter((key) => {
                if (!this.fillEmptyOnly) {
                    return true;
                }
                return !this.fieldHasContent(key);
            });
        },

        fieldsToOverwrite() {
            if (this.fillEmptyOnly) {
                return [];
            }
            return this.selectedFieldKeys.filter((key) =>
                this.fieldHasContent(key)
            );
        },

        willSkipAllSelected() {
            return (
                this.selectedFieldCount > 0 &&
                this.effectiveFieldKeys.length === 0
            );
        },

        showOverwriteHint() {
            return this.fieldsToOverwrite.length > 0 && !this.fillEmptyOnly;
        },

        overwriteHintText() {
            return this.$tc('frosh-ai-product.modal.overwriteHint', 0, {
                fields: this.fieldsToOverwrite
                    .map((key) =>
                        this.$tc(`frosh-ai-product.modal.fields.${key}`)
                    )
                    .join(', '),
            });
        },

        anySeoFieldSelected() {
            return this.effectiveFieldKeys.some((key) =>
                [
                    'metaTitle',
                    'metaDescription',
                    'keywords',
                    'openGraph',
                ].includes(key)
            );
        },

        willGenerateTitle() {
            return this.effectiveFieldKeys.includes('title');
        },

        willGenerateDescription() {
            return this.effectiveFieldKeys.includes('description');
        },

        generateButtonLabel() {
            return this.isGenerating
                ? this.$tc('frosh-ai-product.modal.generating')
                : this.$tc('frosh-ai-product.modal.generate');
        },

        hasSeedData() {
            const product = this.product || {};
            const name = product.name || product.translated?.name || '';
            const description =
                product.description || product.translated?.description || '';
            const manufacturer =
                product.manufacturer?.name ||
                product.manufacturer?.translated?.name ||
                '';
            const productNumber = product.productNumber || '';

            if (
                String(name).trim() ||
                String(description)
                    .replace(/<[^>]+>/g, '')
                    .trim() ||
                String(manufacturer).trim() ||
                String(productNumber).trim()
            ) {
                return true;
            }

            if (
                product.categories &&
                typeof product.categories.forEach === 'function'
            ) {
                let has = false;
                product.categories.forEach(() => {
                    has = true;
                });
                if (has) {
                    return true;
                }
            }

            return false;
        },

        canSubmit() {
            if (!this.canEdit || this.isGenerating || this.isLoadingStatus) {
                return false;
            }
            if (!this.anyFeatureAvailable || this.selectedFieldCount === 0) {
                return false;
            }
            if (this.willSkipAllSelected) {
                return false;
            }

            const effective = this.effectiveFieldKeys;
            if (effective.includes('title') && !this.titleEnabled) {
                return false;
            }
            if (effective.includes('description') && !this.descriptionEnabled) {
                return false;
            }
            if (this.anySeoFieldSelected && !this.seoEnabled) {
                return false;
            }
            if (effective.includes('title') && !this.hasSeedData) {
                return false;
            }

            const name =
                this.product?.name || this.product?.translated?.name || '';
            const needsName =
                effective.includes('description') || this.anySeoFieldSelected;
            if (
                needsName &&
                !String(name).trim() &&
                !effective.includes('title')
            ) {
                return false;
            }

            if (!this.hasSeedData && !effective.includes('title')) {
                return false;
            }

            return true;
        },
    },

    watch: {
        fields: {
            deep: true,
            handler() {
                if (!this.isGenerating) {
                    this.persistPreferences();
                }
            },
        },
        fillEmptyOnly() {
            if (!this.isGenerating) {
                this.persistPreferences();
            }
        },
        tone() {
            if (!this.isGenerating) {
                this.persistPreferences();
            }
        },
    },

    created() {
        this.bootstrap();
    },

    methods: {
        async bootstrap() {
            this.extraInstructions = '';
            this.fieldError = null;
            this.progressText = '';
            await this.loadStatus();
            this.restoreOrApplyDefaults();
        },

        labelWithFilled(key) {
            const base = this.$tc(`frosh-ai-product.modal.fields.${key}`);
            if (!this.fieldHasContent(key)) {
                return base;
            }
            return `${base} (${this.$tc('frosh-ai-product.modal.badgeFilled')})`;
        },

        fieldHasContent(key) {
            const product = this.product || {};
            const plain = (value) =>
                String(value || '')
                    .replace(/<[^>]+>/g, '')
                    .trim();

            switch (key) {
                case 'title':
                    return (
                        plain(product.name || product.translated?.name) !== ''
                    );
                case 'description':
                    return (
                        plain(
                            product.description ||
                                product.translated?.description
                        ) !== ''
                    );
                case 'metaTitle':
                    return (
                        plain(
                            product.metaTitle || product.translated?.metaTitle
                        ) !== ''
                    );
                case 'metaDescription':
                    return (
                        plain(
                            product.metaDescription ||
                                product.translated?.metaDescription
                        ) !== ''
                    );
                case 'keywords':
                    return (
                        plain(
                            product.keywords || product.translated?.keywords
                        ) !== ''
                    );
                case 'openGraph': {
                    const ogTitle = plain(
                        product.ogTitle || product.translated?.ogTitle
                    );
                    const ogDescription = plain(
                        product.ogDescription ||
                            product.translated?.ogDescription
                    );
                    return ogTitle !== '' || ogDescription !== '';
                }
                default:
                    return false;
            }
        },

        async loadStatus() {
            this.isLoadingStatus = true;
            try {
                const status =
                    await this.froshAiApiService.productDescriptionStatus();
                this.titleEnabled = !!status.titleEnabled;
                this.descriptionEnabled = !!status.enabled;
                this.seoEnabled = !!status.seoEnabled;
                this.tones = Array.isArray(status.tones) ? status.tones : [];
                const defaultTone =
                    status.defaultTone || this.tones[0]?.id || 'professional';
                this.defaultTone = defaultTone;
                this.tone = defaultTone;
            } catch (error) {
                this.titleEnabled = false;
                this.descriptionEnabled = false;
                this.seoEnabled = false;
                this.createNotificationError({
                    message: this.$tc('frosh-ai-product.modal.loadError'),
                });
            } finally {
                this.isLoadingStatus = false;
            }
        },

        restoreOrApplyDefaults() {
            const stored = this.readPreferences();
            if (stored) {
                this.fillEmptyOnly = stored.fillEmptyOnly !== false;
                if (stored.tone && typeof stored.tone === 'string') {
                    this.tone = stored.tone;
                }
                this.fields = this.sanitizeFieldSelection(stored.fields || {});
                if (this.selectedFieldCount > 0) {
                    return;
                }
            }

            this.applyPresetDefaults();
        },

        sanitizeFieldSelection(raw) {
            return {
                title: !!(raw.title && this.titleEnabled),
                description: !!(raw.description && this.descriptionEnabled),
                metaTitle: !!(raw.metaTitle && this.seoEnabled),
                metaDescription: !!(raw.metaDescription && this.seoEnabled),
                keywords: !!(raw.keywords && this.seoEnabled),
                openGraph: !!(raw.openGraph && this.seoEnabled),
            };
        },

        applyPresetDefaults() {
            const isSeo = this.preset === 'seo';
            this.fields = {
                title: !isSeo && this.titleEnabled,
                description: !isSeo && this.descriptionEnabled,
                metaTitle: isSeo && this.seoEnabled,
                metaDescription: isSeo && this.seoEnabled,
                keywords: isSeo && this.seoEnabled,
                openGraph: isSeo && this.seoEnabled,
            };

            if (this.selectedFieldCount === 0) {
                this.fields = {
                    title: this.titleEnabled,
                    description: this.descriptionEnabled,
                    metaTitle: this.seoEnabled,
                    metaDescription: this.seoEnabled,
                    keywords: this.seoEnabled,
                    openGraph: this.seoEnabled,
                };
            }

            this.persistPreferences();
        },

        readPreferences() {
            try {
                const raw = window.localStorage.getItem(this.storageKey);
                if (!raw) {
                    return null;
                }
                const parsed = JSON.parse(raw);
                return parsed && typeof parsed === 'object' ? parsed : null;
            } catch (e) {
                return null;
            }
        },

        persistPreferences() {
            try {
                window.localStorage.setItem(
                    this.storageKey,
                    JSON.stringify({
                        fields: { ...this.fields },
                        fillEmptyOnly: this.fillEmptyOnly,
                        tone: this.tone,
                    })
                );
            } catch (e) {
                // ignore
            }
        },

        onClose() {
            if (this.isGenerating) {
                return;
            }
            this.persistPreferences();
            this.$emit('close');
        },

        buildPayload(draft = {}, extra = {}) {
            const product = this.product || {};
            const name =
                draft.name ?? product.name ?? product.translated?.name ?? '';
            const categories = [];
            if (
                product.categories &&
                typeof product.categories.forEach === 'function'
            ) {
                product.categories.forEach((category) => {
                    const label = category.name || category.translated?.name;
                    if (label) {
                        categories.push(label);
                    }
                });
            }

            const properties = [];
            if (
                product.properties &&
                typeof product.properties.forEach === 'function'
            ) {
                product.properties.forEach((option) => {
                    const group =
                        option.group?.name ||
                        option.group?.translated?.name ||
                        '';
                    const value = option.name || option.translated?.name || '';
                    if (value) {
                        properties.push(group ? `${group}: ${value}` : value);
                    }
                });
            }

            const contentLanguage = this.contentLanguage;
            const extraInstructions = String(
                this.extraInstructions || ''
            ).trim();

            return {
                productId: product.id || null,
                name,
                productNumber: product.productNumber || null,
                manufacturer:
                    product.manufacturer?.name ||
                    product.manufacturer?.translated?.name ||
                    null,
                categories,
                properties,
                keywords:
                    draft.keywords ??
                    product.keywords ??
                    product.translated?.keywords ??
                    null,
                existingDescription:
                    draft.description ??
                    product.description ??
                    product.translated?.description ??
                    null,
                existingMetaTitle:
                    draft.metaTitle ??
                    product.metaTitle ??
                    product.translated?.metaTitle ??
                    null,
                existingMetaDescription:
                    draft.metaDescription ??
                    product.metaDescription ??
                    product.translated?.metaDescription ??
                    null,
                tone: this.tone || this.defaultTone,
                languageId: contentLanguage.id,
                language: contentLanguage.locale,
                languageName: contentLanguage.name,
                extraInstructions: extraInstructions || null,
                ...extra,
            };
        },

        languageLabel(result) {
            return (
                result?.languageName ||
                result?.language ||
                this.contentLanguage.name ||
                this.contentLanguage.locale ||
                '—'
            );
        },

        /**
         * Prefer the Pinia product entity so writes still work after this modal is destroyed.
         */
        resolveProductEntity() {
            try {
                const fromStore =
                    Shopware.Store.get('swProductDetail')?.product;
                if (fromStore && fromStore.id) {
                    return fromStore;
                }
            } catch (e) {
                // store not available outside product detail
            }
            return this.product || null;
        },

        applyProductUpdates(updates) {
            const product = this.resolveProductEntity();
            if (!product || !updates) {
                return;
            }

            Object.keys(updates).forEach((field) => {
                const value = updates[field];
                if (value === undefined || value === null) {
                    return;
                }
                product[field] = value;
                if (
                    product.translated &&
                    typeof product.translated === 'object'
                ) {
                    product.translated[field] = value;
                }
            });
        },

        confirmOverwriteIfNeeded() {
            if (this.fieldsToOverwrite.length === 0) {
                return true;
            }

            // eslint-disable-next-line no-alert
            return window.confirm(
                this.$tc('frosh-ai-product.modal.overwriteConfirm', 0, {
                    fields: this.fieldsToOverwrite
                        .map((key) =>
                            this.$tc(`frosh-ai-product.modal.fields.${key}`)
                        )
                        .join(', '),
                })
            );
        },

        wait(ms) {
            return new Promise((resolve) => {
                window.setTimeout(resolve, ms);
            });
        },

        async onGenerate() {
            if (!this.canSubmit) {
                return;
            }

            if (!this.confirmOverwriteIfNeeded()) {
                return;
            }

            this.persistPreferences();
            this.isGenerating = true;
            this.fieldError = null;
            this.progressText = '';

            const generated = [];
            const updates = {};
            const draft = {};
            let skipped =
                this.selectedFieldKeys.length - this.effectiveFieldKeys.length;
            let lastResult = null;
            let modelLabel = '—';
            let step = 0;
            const total = [
                this.willGenerateTitle,
                this.willGenerateDescription,
                this.anySeoFieldSelected,
            ].filter(Boolean).length;

            const setProgress = (label) => {
                step += 1;
                this.progressText = this.$tc(
                    'frosh-ai-product.modal.progressDetail',
                    0,
                    {
                        step,
                        total,
                        label,
                    }
                );
            };

            try {
                if (this.willGenerateTitle) {
                    setProgress(
                        this.$tc('frosh-ai-product.modal.fields.title')
                    );
                    const result =
                        await this.froshAiApiService.generateProductTitle(
                            this.buildPayload(draft, { maxChars: 80 })
                        );
                    if (!result.success || !result.title) {
                        throw new Error(
                            result.error ||
                                this.$tc('frosh-ai-product.modal.error')
                        );
                    }
                    updates.name = result.title;
                    draft.name = result.title;
                    generated.push('title');
                    lastResult = result;
                    modelLabel = result.model || modelLabel;
                }

                if (this.willGenerateDescription) {
                    setProgress(
                        this.$tc('frosh-ai-product.modal.fields.description')
                    );
                    const name =
                        draft.name ||
                        this.product?.name ||
                        this.product?.translated?.name ||
                        '';
                    if (!String(name).trim()) {
                        throw new Error(
                            this.$tc('frosh-ai-product.modal.needName')
                        );
                    }
                    const result =
                        await this.froshAiApiService.generateProductDescription(
                            this.buildPayload(draft, { maxWords: 180 })
                        );
                    if (!result.success || !result.description) {
                        throw new Error(
                            result.error ||
                                this.$tc('frosh-ai-product.modal.error')
                        );
                    }
                    updates.description = result.description;
                    draft.description = result.description;
                    generated.push('description');
                    lastResult = result;
                    modelLabel = result.model || modelLabel;
                }

                if (this.anySeoFieldSelected) {
                    setProgress(this.$tc('frosh-ai-product.modal.seoStep'));
                    const seoKeys = this.effectiveFieldKeys.filter((key) =>
                        [
                            'metaTitle',
                            'metaDescription',
                            'keywords',
                            'openGraph',
                        ].includes(key)
                    );

                    const name =
                        draft.name ||
                        this.product?.name ||
                        this.product?.translated?.name ||
                        '';
                    if (!String(name).trim()) {
                        throw new Error(
                            this.$tc('frosh-ai-product.modal.needName')
                        );
                    }

                    const result =
                        await this.froshAiApiService.generateProductSeo(
                            this.buildPayload(draft, {
                                includeOpenGraph: seoKeys.includes('openGraph'),
                            })
                        );
                    if (!result.success) {
                        throw new Error(
                            result.error ||
                                this.$tc('frosh-ai-product.modal.error')
                        );
                    }

                    if (seoKeys.includes('metaTitle') && result.metaTitle) {
                        updates.metaTitle = result.metaTitle;
                        generated.push('metaTitle');
                    }
                    if (
                        seoKeys.includes('metaDescription') &&
                        result.metaDescription
                    ) {
                        updates.metaDescription = result.metaDescription;
                        generated.push('metaDescription');
                    }
                    if (seoKeys.includes('keywords') && result.keywords) {
                        updates.keywords = result.keywords;
                        generated.push('keywords');
                    }
                    if (seoKeys.includes('openGraph')) {
                        if (result.ogTitle) {
                            updates.ogTitle = result.ogTitle;
                        }
                        if (result.ogDescription) {
                            updates.ogDescription = result.ogDescription;
                        }
                        generated.push('openGraph');
                    }

                    lastResult = result;
                    modelLabel = result.model || modelLabel;
                }

                if (!generated.length) {
                    throw new Error(
                        skipped > 0
                            ? this.$tc('frosh-ai-product.modal.allSkipped')
                            : this.$tc('frosh-ai-product.modal.error')
                    );
                }

                // Snapshot everything needed after close (parent v-if destroys this component).
                const successPayload = {
                    model: modelLabel,
                    language: this.languageLabel(lastResult),
                    count: generated.length,
                    skipped,
                };
                const updatesCopy = { ...updates };
                const generatedCopy = [...generated];
                const productRef = this.resolveProductEntity();
                const successKey =
                    skipped > 0
                        ? 'frosh-ai-product.modal.successWithSkipped'
                        : 'frosh-ai-product.modal.success';
                const successMessage = this.$tc(successKey, 0, successPayload);

                this.isGenerating = false;
                this.progressText = '';
                this.persistPreferences();
                this.$emit('close');

                // sw-modal removes $el after ~400ms leave transition. Mutating product sooner
                // re-renders the form while Vue still reconciles the detached modal → insertBefore.
                window.setTimeout(() => {
                    if (productRef && updatesCopy) {
                        Object.keys(updatesCopy).forEach((field) => {
                            const value = updatesCopy[field];
                            if (value === undefined || value === null) {
                                return;
                            }
                            productRef[field] = value;
                            if (
                                productRef.translated &&
                                typeof productRef.translated === 'object'
                            ) {
                                productRef.translated[field] = value;
                            }
                        });
                    }

                    try {
                        Shopware.Store.get('notification').createNotification({
                            variant: 'success',
                            title: 'global.default.success',
                            message: successMessage,
                        });
                    } catch (e) {
                        // ignore if notification store unavailable
                    }
                }, 450);
            } catch (error) {
                this.fieldError =
                    error?.response?.data?.error ||
                    error?.message ||
                    this.$tc('frosh-ai-product.modal.error');
                this.createNotificationError({
                    message: this.fieldError,
                });
                this.isGenerating = false;
                this.progressText = '';
            }
        },
    },
});
