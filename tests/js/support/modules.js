// The ONLY place frontend tests import application modules from.
//
// The frontend is about to be restructured into feature folders. When files
// move, update the paths here and nothing else. Tests should keep exercising
// public behaviour (rendered UI, network calls), not internals.
export { default as App } from '../../../resources/js/components/App.jsx';
export { AuthProvider, useAuth } from '../../../resources/js/contexts/AuthContext.jsx';
export { CartProvider, useCart, livePrice, promoLineDiscounts } from '../../../resources/js/contexts/CartContext.jsx';
export * as catalogApi from '../../../resources/js/api/catalog.js';
export * as adminApi from '../../../resources/js/api/admin.js';
export { t } from '../../../resources/js/contexts/i18n.js';
