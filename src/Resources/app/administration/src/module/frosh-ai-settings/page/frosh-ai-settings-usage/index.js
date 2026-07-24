import template from './frosh-ai-settings-usage.html.twig';
import './frosh-ai-settings-usage.scss';

const { Mixin } = Shopware;

Shopware.Component.register('frosh-ai-settings-usage', {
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
            isPurging: false,
            isExporting: false,
            items: [],
            total: 0,
            page: 1,
            limit: 25,
            stats: {
                total: 0,
                success: 0,
                failed: 0,
                promptTokens: 0,
                completionTokens: 0,
                totalTokens: 0,
                avgDurationMs: 0,
            },
            facets: {
                features: [],
                providers: [],
            },
            retentionDays: 90,
            purgeOlderDays: 90,
            filters: {
                status: null,
                type: null,
                feature: null,
                provider: null,
            },
            expandedIds: {},
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('frosh_ai_settings.editor');
        },

        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },

        statusOptions() {
            return [
                {
                    value: 'success',
                    label: this.$tc('frosh-ai-settings.usage.statusSuccess'),
                },
                {
                    value: 'failed',
                    label: this.$tc('frosh-ai-settings.usage.statusFailed'),
                },
            ];
        },

        typeOptions() {
            return [
                {
                    value: 'chat',
                    label: this.$tc('frosh-ai-settings.usage.typeChat'),
                },
                {
                    value: 'image',
                    label: this.$tc('frosh-ai-settings.usage.typeImage'),
                },
            ];
        },

        featureOptions() {
            return (this.facets.features || []).map((value) => ({
                value,
                label: value,
            }));
        },

        providerOptions() {
            return (this.facets.providers || []).map((value) => ({
                value,
                label: value,
            }));
        },

        retentionHint() {
            if (!this.retentionDays) {
                return this.$tc('frosh-ai-settings.usage.retentionUnlimited');
            }

            return this.$tc('frosh-ai-settings.usage.retentionValue', 0, {
                days: this.retentionDays,
            });
        },

        listFilterParams() {
            return {
                status: this.filters.status || '',
                type: this.filters.type || '',
                feature: this.filters.feature || '',
                provider: this.filters.provider || '',
            };
        },
    },

    created() {
        this.loadUsage();
    },

    methods: {
        async loadUsage() {
            this.isLoading = true;
            try {
                const response = await this.froshAiApiService.usageList({
                    page: this.page,
                    limit: this.limit,
                    ...this.listFilterParams,
                });
                this.items = response.items || [];
                this.total = response.total || 0;
                if (response.stats) {
                    this.stats = {
                        ...this.stats,
                        ...response.stats,
                    };
                }
                if (response.facets) {
                    this.facets = {
                        features: response.facets.features || [],
                        providers: response.facets.providers || [],
                    };
                }
                if (typeof response.retentionDays === 'number') {
                    this.retentionDays = response.retentionDays;
                    if (!this.purgeOlderDays || this.purgeOlderDays === 90) {
                        this.purgeOlderDays =
                            response.retentionDays > 0
                                ? response.retentionDays
                                : 90;
                    }
                }
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.usage.loadError'),
                });
            } finally {
                this.isLoading = false;
            }
        },

        onFilterChange() {
            this.page = 1;
            this.expandedIds = {};
            this.loadUsage();
        },

        prevPage() {
            if (this.page <= 1) {
                return;
            }
            this.page -= 1;
            this.expandedIds = {};
            this.loadUsage();
        },

        nextPage() {
            if (this.page >= this.pages) {
                return;
            }
            this.page += 1;
            this.expandedIds = {};
            this.loadUsage();
        },

        formatDate(value) {
            if (!value) {
                return '—';
            }
            try {
                return new Intl.DateTimeFormat(undefined, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                }).format(new Date(value));
            } catch (e) {
                return value;
            }
        },

        isExpanded(id) {
            return !!this.expandedIds[id];
        },

        toggleError(id) {
            this.expandedIds = {
                ...this.expandedIds,
                [id]: !this.expandedIds[id],
            };
        },

        async onExport() {
            this.isExporting = true;
            try {
                const blob = await this.froshAiApiService.usageExport(
                    this.listFilterParams
                );
                const url = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                const stamp = new Date().toISOString().slice(0, 10);
                link.href = url;
                link.download = `frosh-ai-usage-${stamp}.csv`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                window.URL.revokeObjectURL(url);
                this.createNotificationSuccess({
                    message: this.$tc('frosh-ai-settings.usage.exportSuccess'),
                });
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.usage.exportError'),
                });
            } finally {
                this.isExporting = false;
            }
        },

        async onPurgeAll() {
            if (!this.canEdit) {
                return;
            }

            // eslint-disable-next-line no-alert
            if (
                !window.confirm(
                    this.$tc('frosh-ai-settings.usage.purgeConfirm')
                )
            ) {
                return;
            }

            this.isPurging = true;
            try {
                await this.froshAiApiService.purgeUsage();
                this.page = 1;
                this.expandedIds = {};
                await this.loadUsage();
                this.createNotificationSuccess({
                    message: this.$tc('frosh-ai-settings.usage.purgeSuccess'),
                });
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.usage.purgeError'),
                });
            } finally {
                this.isPurging = false;
            }
        },

        async onPurgeOlder() {
            if (!this.canEdit) {
                return;
            }

            const days = Math.max(1, parseInt(this.purgeOlderDays, 10) || 0);
            if (!days) {
                return;
            }

            // eslint-disable-next-line no-alert
            if (
                !window.confirm(
                    this.$tc('frosh-ai-settings.usage.purgeOlderConfirm', 0, {
                        days,
                    })
                )
            ) {
                return;
            }

            this.isPurging = true;
            try {
                const result = await this.froshAiApiService.purgeUsage({
                    olderThanDays: days,
                });
                this.page = 1;
                this.expandedIds = {};
                await this.loadUsage();
                this.createNotificationSuccess({
                    message: this.$tc(
                        'frosh-ai-settings.usage.purgeOlderSuccess',
                        0,
                        {
                            count: result.deleted ?? 0,
                            days,
                        }
                    ),
                });
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('frosh-ai-settings.usage.purgeError'),
                });
            } finally {
                this.isPurging = false;
            }
        },
    },
});
