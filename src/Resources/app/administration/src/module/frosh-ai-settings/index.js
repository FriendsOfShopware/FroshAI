import './init/services.init';
import './acl';
import './component/frosh-ai-settings-tabs';
import './page/frosh-ai-settings-index';
import './page/frosh-ai-settings-provider';
import './page/frosh-ai-settings-product';
import './page/frosh-ai-settings-usage';
import './page/frosh-ai-settings-playground';
import './component/frosh-ai-provider-openai';
import './component/frosh-ai-provider-openai-compatible';
import './component/frosh-ai-provider-gemini';
import './component/frosh-ai-provider-anthropic';
import './component/frosh-ai-provider-mistral';

import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

const { Module } = Shopware;

Module.register('frosh-ai-settings', {
    type: 'plugin',
    name: 'frosh-ai-settings',
    title: 'frosh-ai-settings.general.mainMenuItemGeneral',
    description: 'frosh-ai-settings.general.descriptionTextModule',
    color: '#9AA8B5',
    icon: 'regular-magic-wand',

    snippets: {
        'de-DE': deDE,
        'en-GB': enGB,
    },

    routes: {
        index: {
            component: 'frosh-ai-settings-index',
            path: 'index',
            meta: {
                parentPath: 'sw.settings.index',
                privilege: 'frosh_ai_settings.viewer',
            },
        },
        provider: {
            component: 'frosh-ai-settings-provider',
            path: 'provider/:providerId',
            meta: {
                parentPath: 'frosh.ai.settings.index',
                privilege: 'frosh_ai_settings.viewer',
            },
            props: {
                default: (route) => ({
                    providerId: route.params.providerId,
                }),
            },
        },
        product: {
            component: 'frosh-ai-settings-product',
            path: 'product',
            meta: {
                parentPath: 'sw.settings.index',
                privilege: 'frosh_ai_settings.viewer',
            },
        },
        usage: {
            component: 'frosh-ai-settings-usage',
            path: 'usage',
            meta: {
                parentPath: 'sw.settings.index',
                privilege: 'frosh_ai_settings.viewer',
            },
        },
        playground: {
            component: 'frosh-ai-settings-playground',
            path: 'playground',
            meta: {
                parentPath: 'sw.settings.index',
                privilege: 'frosh_ai_settings.viewer',
            },
        },
    },

    settingsItem: {
        group: 'plugins',
        to: 'frosh.ai.settings.index',
        icon: 'regular-magic-wand',
        privilege: 'frosh_ai_settings.viewer',
        label: 'frosh-ai-settings.general.mainMenuItemGeneral',
    },
});
