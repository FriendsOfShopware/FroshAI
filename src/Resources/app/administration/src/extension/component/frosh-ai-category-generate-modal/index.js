import template from './frosh-ai-category-generate-modal.html.twig';
import './frosh-ai-category-generate-modal.scss';

const { Mixin } = Shopware;

const STORAGE_PREFIX = 'frosh-ai.category-generate';

/**
 * Category "Generate description with AI" modal (description only).
 *
 * Mirrors frosh-ai-product-generate-modal, simplified to a single description field.
 * Important: sw-modal moves its $el onto document.body. Do not wrap in <teleport>,
 * and do not mutate the category entity until after the modal is closed (otherwise
 * Vue hits insertBefore / processCommentNode errors while reconciling the form).
 */
Shopware.Component.register('frosh-ai-category-generate-modal', {
    template,

    inject: ['froshAiApiService', 'acl'],

    mixins: [Mixin.getByName('notification')],

    props: {
        category: {
            type: Object,
            required: true,
        },
        allowEdit: {
            type: Boolean,
            required: false,
            default: true,
        },
    },

    emits: ['close', 'generated'],

    data() {
        return {
            isLoadingStatus: false,
            isGenerating: false,
            descriptionEnabled: false,
            tones: [],
            defaultTone: 'professional',
            tone: 'professional',
            extraInstructions: '',
            maxWords: 180,
            fillEmptyOnly: true,
            fieldError: null,
        };
    },

    computed: {
        canEdit() {
            // Assumption: 'category.editor' is the correct Shopware acl key for categories.
            return this.allowEdit && this.acl.can('category.editor');
        },

        storageKey() {
            return `${STORAGE_PREFIX}.description`;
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
                return this.$tc(
                    'frosh-ai-category.modal.languageHintNamed',
                    0,
                    { name, locale }
                );
            }
            if (locale) {
                return this.$tc(
                    'frosh-ai-category.modal.languageHintLocale',
                    0,
                    { locale }
                );
            }

            return this.$tc('frosh-ai-category.modal.languageHintFallback');
        },

        descriptionHasContent() {
            const category = this.category || {};
            const plain = String(
                category.description || category.translated?.description || ''
            )
                .replace(/<[^>]+>/g, '')
                .trim();

            return plain !== '';
        },

        willSkipDescription() {
            return this.fillEmptyOnly && this.descriptionHasContent;
        },

        showOverwriteHint() {
            return !this.fillEmptyOnly && this.descriptionHasContent;
        },

        hasSeedData() {
            const category = this.category || {};
            const name = category.name || category.translated?.name || '';

            return String(name).trim() !== '';
        },

        generateButtonLabel() {
            return this.isGenerating
                ? this.$tc('frosh-ai-category.modal.generating')
                : this.$tc('frosh-ai-category.modal.generate');
        },

        canSubmit() {
            if (!this.canEdit || this.isGenerating || this.isLoadingStatus) {
                return false;
            }
            if (!this.descriptionEnabled) {
                return false;
            }
            if (this.willSkipDescription) {
                return false;
            }
            if (!this.hasSeedData) {
                return false;
            }

            return true;
        },
    },

    watch: {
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
        maxWords() {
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
            await this.loadStatus();
            this.restoreOrApplyDefaults();
        },

        async loadStatus() {
            this.isLoadingStatus = true;
            try {
                const status =
                    await this.froshAiApiService.categoryDescriptionStatus();
                this.descriptionEnabled = !!status.enabled;
                this.tones = Array.isArray(status.tones) ? status.tones : [];
                const defaultTone =
                    status.defaultTone || this.tones[0]?.id || 'professional';
                this.defaultTone = defaultTone;
                this.tone = defaultTone;
            } catch (error) {
                this.descriptionEnabled = false;
                this.createNotificationError({
                    message: this.$tc('frosh-ai-category.modal.loadError'),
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
                if (Number.isFinite(stored.maxWords) && stored.maxWords > 0) {
                    this.maxWords = stored.maxWords;
                }
            }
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
                        fillEmptyOnly: this.fillEmptyOnly,
                        tone: this.tone,
                        maxWords: this.maxWords,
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

        buildPayload() {
            const category = this.category || {};
            const name = category.name ?? category.translated?.name ?? '';

            const parentCategories = [];
            // Assumption: category breadcrumb names (parent categories) are available
            // via `category.breadcrumb` (array of translated names) on the detail entity.
            // If unavailable in this Shopware version the payload simply omits them.
            if (Array.isArray(category.breadcrumb)) {
                category.breadcrumb.forEach((label) => {
                    if (label) {
                        parentCategories.push(label);
                    }
                });
            }

            const contentLanguage = this.contentLanguage;
            const extraInstructions = String(
                this.extraInstructions || ''
            ).trim();

            return {
                categoryId: category.id || null,
                name,
                parentCategories,
                keywords:
                    category.keywords ?? category.translated?.keywords ?? null,
                metaTitle:
                    category.metaTitle ??
                    category.translated?.metaTitle ??
                    null,
                metaDescription:
                    category.metaDescription ??
                    category.translated?.metaDescription ??
                    null,
                existingDescription:
                    category.description ??
                    category.translated?.description ??
                    null,
                tone: this.tone || this.defaultTone,
                languageId: contentLanguage.id,
                language: contentLanguage.locale,
                languageName: contentLanguage.name,
                maxWords: this.maxWords,
                extraInstructions: extraInstructions || null,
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

        confirmOverwriteIfNeeded() {
            if (!this.showOverwriteHint) {
                return true;
            }

            // eslint-disable-next-line no-alert
            return window.confirm(
                this.$tc('frosh-ai-category.modal.overwriteConfirm')
            );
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

            try {
                const result =
                    await this.froshAiApiService.generateCategoryDescription(
                        this.buildPayload()
                    );
                if (!result.success || !result.description) {
                    throw new Error(
                        result.error ||
                            this.$tc('frosh-ai-category.modal.error')
                    );
                }

                // Snapshot everything needed after close (parent v-if destroys this component).
                const description = result.description;
                const categoryRef = this.category;
                const successMessage = this.$tc(
                    'frosh-ai-category.modal.success',
                    0,
                    {
                        model: result.model || '—',
                        language: this.languageLabel(result),
                    }
                );

                this.isGenerating = false;
                this.persistPreferences();
                this.$emit('generated');
                this.$emit('close');

                // sw-modal removes $el after ~400ms leave transition. Mutating the category
                // sooner re-renders the form while Vue still reconciles the detached modal
                // → insertBefore errors (same mechanism as the product modal).
                window.setTimeout(() => {
                    if (categoryRef && description) {
                        categoryRef.description = description;
                        if (
                            categoryRef.translated &&
                            typeof categoryRef.translated === 'object'
                        ) {
                            categoryRef.translated.description = description;
                        }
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
                    this.$tc('frosh-ai-category.modal.error');
                this.createNotificationError({
                    message: this.fieldError,
                });
                this.isGenerating = false;
            }
        },
    },
});
