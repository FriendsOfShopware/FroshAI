import './module/frosh-ai-settings';
import './extension/component/frosh-ai-product-generate-modal';
import './extension/component/frosh-ai-category-generate-modal';
import './extension/component/frosh-ai-manufacturer-generate-modal';
import './extension/component/frosh-ai-review-summary-modal';
import './extension/component/frosh-ai-bulk-generate-modal';
import './extension/sw-product-basic-form';
import './extension/sw-product-seo-form';
import './extension/sw-category-detail-menu';
import './extension/sw-manufacturer-detail';
import './extension/sw-product-detail-reviews';
import './extension/sw-product-list';

import productDeDE from './extension/snippet/de-DE.json';
import productEnGB from './extension/snippet/en-GB.json';

Shopware.Locale.extend('de-DE', productDeDE);
Shopware.Locale.extend('en-GB', productEnGB);
