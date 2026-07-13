import FroshAiApiService from '../service/frosh-ai-api.service';

Shopware.Service().register('froshAiApiService', () => {
    return new FroshAiApiService(
        Shopware.Application.getContainer('init').httpClient,
        Shopware.Service('loginService'),
    );
});
