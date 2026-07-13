Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'frosh_ai_settings',
    roles: {
        viewer: {
            privileges: [
                'system_config:read',
            ],
            dependencies: [],
        },
        editor: {
            privileges: [
                'system_config:create',
                'system_config:update',
            ],
            dependencies: [
                'frosh_ai_settings.viewer',
            ],
        },
    },
});
