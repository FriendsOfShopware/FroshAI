const ApiService = Shopware.Classes.ApiService;

/**
 * Admin API for Frosh AI (provider list/detail, models, device auth, connection test).
 */
export default class FroshAiApiService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'frosh-ai') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'froshAiApiService';
    }

    status() {
        return this.httpClient
            .get('/_action/frosh-ai/status', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    getFeatureFlags() {
        return this.httpClient
            .get('/_action/frosh-ai/features', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ master?: boolean, featuresEnabled?: boolean, features?: Record<string, boolean>|Array<{id: string, enabled: boolean}> }} payload
     */
    saveFeatureFlags(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/features', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Shop-level defaults per capability (text / image).
     */
    getDefaults() {
        return this.httpClient
            .get('/_action/frosh-ai/defaults', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ text_generation?: { provider?: string|null, model?: string|null }, image_generation?: { provider?: string|null, model?: string|null } }} defaults
     */
    saveDefaults(defaults) {
        return this.httpClient
            .post(
                '/_action/frosh-ai/defaults',
                { defaults },
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    provider(providerId) {
        return this.httpClient
            .get(
                `/_action/frosh-ai/providers/${encodeURIComponent(providerId)}`,
                {
                    headers: this.getBasicHeaders(),
                }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {string} provider
     * @param {string} capability
     * @param {string} source catalog | auto | chatgpt | api_key | live
     */
    models(
        provider = 'openai',
        capability = 'text_generation',
        source = 'auto'
    ) {
        const params = new URLSearchParams();
        if (provider) {
            params.set('provider', provider);
        }
        if (capability) {
            params.set('capability', capability);
        }
        if (source) {
            params.set('source', source);
        }

        return this.httpClient
            .get(`/_action/frosh-ai/models?${params.toString()}`, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    refreshModels() {
        return this.httpClient
            .post(
                '/_action/frosh-ai/models/refresh',
                {},
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    testConnection(provider = 'openai', model = null) {
        return this.httpClient
            .post(
                '/_action/frosh-ai/test',
                { provider, model },
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ provider?: string, model?: string|null, system?: string, user: string, temperature?: number, maxTokens?: number|null }} payload
     */
    playground(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/playground', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ provider?: string|null, model?: string|null, prompt: string, size?: string, quality?: string|null, count?: number }} payload
     */
    playgroundImage(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/playground/image', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ b64Json?: string, b64?: string, dataUri?: string, fileName?: string, folder?: string, private?: boolean }} payload
     */
    saveImageToMedia(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/media/save-image', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    productDescriptionStatus() {
        return this.httpClient
            .get('/_action/frosh-ai/product/description-status', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    generateProductDescription(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/product/generate-description', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    generateProductTitle(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/product/generate-title', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    generateProductSeo(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/product/generate-seo', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    categoryDescriptionStatus() {
        return this.httpClient
            .get('/_action/frosh-ai/category/description-status', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    generateCategoryDescription(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/category/generate-description', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    manufacturerDescriptionStatus() {
        return this.httpClient
            .get('/_action/frosh-ai/manufacturer/description-status', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Enqueue a bulk description-generation job for the given product ids.
     *
     * @param {Array<string>} productIds
     * @param {{ tone?: string|null, language?: string|null, languageId?: string|null, languageName?: string|null, maxWords?: number|null }} options
     */
    productBulkGenerate(productIds, options = {}) {
        const payload = { productIds };

        ['tone', 'language', 'languageId', 'languageName', 'maxWords'].forEach(
            (key) => {
                if (options[key] !== undefined && options[key] !== null) {
                    payload[key] = options[key];
                }
            }
        );

        return this.httpClient
            .post('/_action/frosh-ai/product/bulk-generate', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Poll the status of a bulk job.
     *
     * @param {string} jobId
     */
    bulkJobStatus(jobId) {
        return this.httpClient
            .get(`/_action/frosh-ai/bulk-job/${jobId}`, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    generateManufacturerDescription(payload) {
        return this.httpClient
            .post(
                '/_action/frosh-ai/manufacturer/generate-description',
                payload,
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    productReviewSummaryStatus() {
        return this.httpClient
            .get('/_action/frosh-ai/product/review-summary-status', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {string} productId
     */
    productReviewSummary(productId) {
        return this.httpClient
            .post(
                '/_action/frosh-ai/product/review-summary',
                { productId },
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    getProductDescriptionTones() {
        return this.httpClient
            .get('/_action/frosh-ai/product/tones', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ tones: Array<{ id?: string, label: string, instruction: string }>, defaultTone?: string }} payload
     */
    saveProductDescriptionTones(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/product/tones', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    resetProductDescriptionTones() {
        return this.httpClient
            .post(
                '/_action/frosh-ai/product/tones/reset',
                {},
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ page?: number, limit?: number, status?: string, type?: string, feature?: string, provider?: string }} params
     */
    usageList(params = {}) {
        const search = this.buildUsageQuery(params);
        const query = search.toString();

        return this.httpClient
            .get(`/_action/frosh-ai/usage${query ? `?${query}` : ''}`, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    usageStats() {
        return this.httpClient
            .get('/_action/frosh-ai/usage/stats', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {{ status?: string, type?: string, feature?: string, provider?: string }} params
     * @returns {Promise<Blob>}
     */
    usageExport(params = {}) {
        const search = this.buildUsageQuery(params);
        const query = search.toString();

        return this.httpClient
            .get(`/_action/frosh-ai/usage/export${query ? `?${query}` : ''}`, {
                headers: this.getBasicHeaders(),
                responseType: 'blob',
            })
            .then((response) => response.data);
    }

    /**
     * @param {{ olderThanDays?: number }} params
     */
    purgeUsage(params = {}) {
        const search = new URLSearchParams();
        if (params.olderThanDays) {
            search.set('olderThanDays', String(params.olderThanDays));
        }
        const query = search.toString();

        return this.httpClient
            .delete(`/_action/frosh-ai/usage${query ? `?${query}` : ''}`, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * @param {Record<string, string|number|undefined|null>} params
     * @returns {URLSearchParams}
     */
    buildUsageQuery(params = {}) {
        const search = new URLSearchParams();
        Object.entries(params).forEach(([key, value]) => {
            if (value !== undefined && value !== null && value !== '') {
                search.set(key, String(value));
            }
        });
        return search;
    }

    startDeviceAuth() {
        return this.httpClient
            .post(
                '/_action/frosh-ai/device-auth/start',
                {},
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    pollDeviceAuth(deviceAuthId, userCode) {
        return this.httpClient
            .post(
                '/_action/frosh-ai/device-auth/poll',
                { deviceAuthId, userCode },
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    disconnectDeviceAuth() {
        return this.httpClient
            .post(
                '/_action/frosh-ai/device-auth/disconnect',
                {},
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    listCompatibleEndpoints() {
        return this.httpClient
            .get('/_action/frosh-ai/compatible-endpoints', {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    createCompatibleEndpoint(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/compatible-endpoints', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    updateCompatibleEndpoint(id, payload) {
        return this.httpClient
            .put(
                `/_action/frosh-ai/compatible-endpoints/${encodeURIComponent(id)}`,
                payload,
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    deleteCompatibleEndpoint(id) {
        return this.httpClient
            .delete(
                `/_action/frosh-ai/compatible-endpoints/${encodeURIComponent(id)}`,
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    compatibleEndpointModels(id) {
        return this.httpClient
            .get(
                `/_action/frosh-ai/compatible-endpoints/${encodeURIComponent(id)}/models`,
                { headers: this.getBasicHeaders() }
            )
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Probe a draft (unsaved) OpenAI-compatible endpoint via GET {baseUrl}/models.
     *
     * @param {{ baseUrl: string, apiKey?: string, organization?: string, headers?: Record<string, string>, id?: string, name?: string }} payload
     */
    testCompatibleEndpoint(payload) {
        return this.httpClient
            .post('/_action/frosh-ai/compatible-endpoints/test', payload, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }
}
