import template from './frosh-ai-bulk-generate-modal.html.twig';
import './frosh-ai-bulk-generate-modal.scss';

const { Mixin } = Shopware;

const POLL_INTERVAL_MS = 2000;
const STORAGE_PREFIX = 'frosh-ai.bulk-generate';

/**
 * Bulk "generate descriptions with AI" modal for the product list.
 *
 * Pre-submit state collects tone / max words / optional extra instructions and
 * enqueues a bulk job via POST /_action/frosh-ai/product/bulk-generate.
 * Afterwards it polls GET /_action/frosh-ai/bulk-job/{jobId} until the job
 * reaches a terminal status ('completed' | 'failed').
 *
 * Important: sw-modal moves its $el onto document.body. Do not wrap in
 * <teleport>. The server-side job keeps running via messenger after close —
 * closing only stops polling. The polling interval is cleaned up in
 * beforeUnmount and on close.
 */
Shopware.Component.register('frosh-ai-bulk-generate-modal', {
    template,

    inject: ['froshAiApiService'],

    mixins: [Mixin.getByName('notification')],

    props: {
        productIds: {
            type: Array,
            required: true,
        },
    },

    emits: ['close'],

    data() {
        return {
            phase: 'options', // options | progress
            isSubmitting: false,
            tones: [],
            defaultTone: 'professional',
            tone: 'professional',
            maxWords: 180,
            fieldError: null,
            jobId: null,
            job: null,
            pollTimer: null,
        };
    },

    computed: {
        storageKey() {
            return `${STORAGE_PREFIX}.options`;
        },

        selectedCount() {
            return this.productIds.length;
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
                return this.$tc('frosh-ai-product.bulk.languageHintNamed', 0, {
                    name,
                    locale,
                });
            }
            if (locale) {
                return this.$tc('frosh-ai-product.bulk.languageHintLocale', 0, {
                    locale,
                });
            }

            return this.$tc('frosh-ai-product.bulk.languageHintFallback');
        },

        canSubmit() {
            return !this.isSubmitting && this.selectedCount > 0;
        },

        jobStatus() {
            return this.job?.status || 'queued';
        },

        jobStatusLabel() {
            const key = `frosh-ai-product.bulk.status.${this.jobStatus}`;

            // Fall back to the raw status if no snippet matches.
            return this.$te(key) ? this.$tc(key) : this.jobStatus;
        },

        isJobFinished() {
            return (
                this.jobStatus === 'completed' || this.jobStatus === 'failed'
            );
        },

        processed() {
            return this.job?.processed ?? 0;
        },

        total() {
            return this.job?.total ?? this.selectedCount;
        },

        succeeded() {
            return this.job?.succeeded ?? 0;
        },

        failed() {
            return this.job?.failed ?? 0;
        },

        errorEntries() {
            const errors = this.job?.errors;
            if (!Array.isArray(errors)) {
                return [];
            }

            return errors.slice(0, 5);
        },

        hasMoreErrors() {
            const errors = this.job?.errors;

            return (
                Array.isArray(errors) &&
                errors.length > this.errorEntries.length
            );
        },

        footerCloseLabel() {
            return this.phase === 'progress'
                ? this.$tc('frosh-ai-product.bulk.close')
                : this.$tc('global.default.cancel');
        },
    },

    created() {
        this.bootstrap();
    },

    beforeUnmount() {
        this.stopPolling();
    },

    methods: {
        async bootstrap() {
            this.fieldError = null;
            await this.loadTones();
            this.restorePreferences();
        },

        async loadTones() {
            try {
                const status =
                    await this.froshAiApiService.productDescriptionStatus();
                this.tones = Array.isArray(status.tones) ? status.tones : [];
                const defaultTone =
                    status.defaultTone || this.tones[0]?.id || 'professional';
                this.defaultTone = defaultTone;
                this.tone = defaultTone;
            } catch (error) {
                // Tones are optional — fall back to the static list.
                this.tones = [];
                this.defaultTone = 'professional';
                this.tone = 'professional';
            }
        },

        restorePreferences() {
            const stored = this.readPreferences();
            if (!stored) {
                return;
            }
            if (stored.tone && typeof stored.tone === 'string') {
                this.tone = stored.tone;
            }
            if (Number.isFinite(stored.maxWords) && stored.maxWords > 0) {
                this.maxWords = stored.maxWords;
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
                        tone: this.tone,
                        maxWords: this.maxWords,
                    })
                );
            } catch (e) {
                // ignore
            }
        },

        buildOptions() {
            const contentLanguage = this.contentLanguage;

            return {
                tone: this.tone || this.defaultTone,
                languageId: contentLanguage.id,
                language: contentLanguage.locale,
                languageName: contentLanguage.name,
                maxWords: this.maxWords,
            };
        },

        async onStart() {
            if (!this.canSubmit) {
                return;
            }

            this.persistPreferences();
            this.isSubmitting = true;
            this.fieldError = null;

            try {
                const result = await this.froshAiApiService.productBulkGenerate(
                    this.productIds,
                    this.buildOptions()
                );

                if (!result.success || !result.jobId) {
                    throw new Error(
                        result.error || this.$tc('frosh-ai-product.bulk.error')
                    );
                }

                this.jobId = result.jobId;
                this.job = {
                    status: 'queued',
                    total: result.total ?? this.selectedCount,
                    processed: 0,
                    succeeded: 0,
                    failed: 0,
                    errors: [],
                };
                this.phase = 'progress';
                this.startPolling();
            } catch (error) {
                this.fieldError =
                    error?.response?.data?.error ||
                    error?.message ||
                    this.$tc('frosh-ai-product.bulk.error');
                this.createNotificationError({
                    message: this.fieldError,
                });
            } finally {
                this.isSubmitting = false;
            }
        },

        startPolling() {
            this.stopPolling();
            this.pollJobStatus();
            this.pollTimer = window.setInterval(() => {
                this.pollJobStatus();
            }, POLL_INTERVAL_MS);
        },

        stopPolling() {
            if (this.pollTimer !== null) {
                window.clearInterval(this.pollTimer);
                this.pollTimer = null;
            }
        },

        async pollJobStatus() {
            if (!this.jobId) {
                return;
            }

            try {
                const status = await this.froshAiApiService.bulkJobStatus(
                    this.jobId
                );
                if (!status.success) {
                    throw new Error(
                        status.error || this.$tc('frosh-ai-product.bulk.error')
                    );
                }

                this.job = status;

                if (this.isJobFinished) {
                    this.stopPolling();
                }
            } catch (error) {
                this.stopPolling();
                this.fieldError =
                    error?.response?.data?.error ||
                    error?.message ||
                    this.$tc('frosh-ai-product.bulk.error');
            }
        },

        onClose() {
            if (this.isSubmitting) {
                return;
            }
            this.persistPreferences();
            this.stopPolling();
            this.$emit('close');
        },
    },
});
