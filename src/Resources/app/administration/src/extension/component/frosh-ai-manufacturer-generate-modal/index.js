import template from './frosh-ai-manufacturer-generate-modal.html.twig';
import './frosh-ai-manufacturer-generate-modal.scss';

const { Mixin } = Shopware;

const STORAGE_PREFIX = 'frosh-ai.manufacturer-generate';

/**
 * Manufacturer "Generate description with AI" modal (description only).
 *
 * Mirrors frosh-ai-product-generate-modal, simplified to a single description field.
 * Important: sw-modal moves its $el onto document.body. Do not wrap in <teleport>,
 * and do not mutate the manufacturer entity until after the modal is closed (otherwise
 * Vue hits insertBefore / processCommentNode errors while reconciling the form).
 */
Shopware.Component.register('frosh-ai-manufacturer-generate-modal', {
    template,

    inject: ['froshAiApiService', 'acl'],

    mixins: [Mixin.getByName('notification')],

    props: {
        manufacturer: {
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
            // Assumption: 'product_manufacturer.editor' is the Shopware acl key used
            // by the manufacturer module (same key as the trigger in sw-manufacturer-detail).
            return (
                this.allowEdit && this.acl.can('product_manufacturer.editor')
            );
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
                    'frosh-ai-manufacturer.modal.languageHintNamed',
                    0,
                    { name, locale }
                );
            }
            if (locale) {
                return this.$tc(
                    'frosh-ai-manufacturer.modal.languageHintLocale',
                    0,
                    { locale }
                );
            }

            return this.$tc('frosh-ai-manufacturer.modal.languageHintFallback');
        },

        descriptionHasContent() {
            const manufacturer = this.manufacturer || {};
            const plain = String(
                manufacturer.description ||
                    manufacturer.translated?.description ||
                    ''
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
            const manufacturer = this.manufacturer || {};
            const name =
                manufacturer.name || manufacturer.translated?.name || '';

            return String(name).trim() !== '';
        },

        generateButtonLabel() {
            return this.isGenerating
                ? this.$tc('frosh-ai-manufacturer.modal.generating')
                : this.$tc('frosh-ai-manufacturer.modal.generate');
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
                    await this.froshAiApiService.manufacturerDescriptionStatus();
                this.descriptionEnabled = !!status.enabled;
                this.tones = Array.isArray(status.tones) ? status.tones : [];
                const defaultTone =
                    status.defaultTone || this.tones[0]?.id || 'professional';
                this.defaultTone = defaultTone;
                this.tone = defaultTone;
            } catch (error) {
                this.descriptionEnabled = false;
                this.createNotificationError({
                    message: this.$tc('frosh-ai-manufacturer.modal.loadError'),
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
            const manufacturer = this.manufacturer || {};
            const name =
                manufacturer.name ?? manufacturer.translated?.name ?? '';

            const contentLanguage = this.contentLanguage;
            const extraInstructions = String(
                this.extraInstructions || ''
            ).trim();

            return {
                manufacturerId: manufacturer.id || null,
                name,
                link: manufacturer.link || null,
                existingDescription:
                    manufacturer.description ??
                    manufacturer.translated?.description ??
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
                this.$tc('frosh-ai-manufacturer.modal.overwriteConfirm')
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
                    await this.froshAiApiService.generateManufacturerDescription(
                        this.buildPayload()
                    );
                if (!result.success || !result.description) {
                    throw new Error(
                        result.error ||
                            this.$tc('frosh-ai-manufacturer.modal.error')
                    );
                }

                // Snapshot everything needed after close (parent v-if destroys this component).
                const description = result.description;
                const manufacturerRef = this.manufacturer;
                const successMessage = this.$tc(
                    'frosh-ai-manufacturer.modal.success',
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

                // sw-modal removes $el after ~400ms leave transition. Mutating the manufacturer
                // sooner re-renders the form while Vue still reconciles the detached modal
                // → insertBefore errors (same mechanism as the product modal).
                window.setTimeout(() => {
                    if (manufacturerRef && description) {
                        manufacturerRef.description = description;
                        if (
                            manufacturerRef.translated &&
                            typeof manufacturerRef.translated === 'object'
                        ) {
                            manufacturerRef.translated.description =
                                description;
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
                    this.$tc('frosh-ai-manufacturer.modal.error');
                this.createNotificationError({
                    message: this.fieldError,
                });
                this.isGenerating = false;
            }
        },
    },
});
