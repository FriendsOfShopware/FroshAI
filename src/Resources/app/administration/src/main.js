import './module/frosh-ai-settings';
import './extension/component/frosh-ai-product-generate-modal';
import './extension/sw-product-basic-form';
import './extension/sw-product-seo-form';

import productDeDE from './extension/snippet/de-DE.json';
import productEnGB from './extension/snippet/en-GB.json';

Shopware.Locale.extend('de-DE', productDeDE);
Shopware.Locale.extend('en-GB', productEnGB);
