import { memo } from 'react';
import { Link } from 'react-router-dom';
import { ShoppingCart } from 'lucide-react';
import { useI18n } from '../../../lib/i18n.js';
import { useCart } from '../../cart/CartContext.jsx';
import { productPath } from '../paths.js';
import { isPurchasable } from '../product.js';
import ProductImage from './ProductImage.jsx';
import ProductPrice from './ProductPrice.jsx';
import StockBadge from './StockBadge.jsx';

function ProductCard({ product }) {
    const t = useI18n();
    const { addItem } = useCart();
    const href = productPath(product);

    return (
        <article className="group flex min-w-0 flex-col overflow-hidden rounded-xl border border-line bg-white transition hover:-translate-y-1 hover:shadow-card">
            <Link to={href} tabIndex={-1} aria-hidden="true" className="block aspect-square overflow-hidden bg-surface">
                <ProductImage src={product.images?.[0]} alt="" className="h-full w-full object-cover transition duration-500 group-hover:scale-105" />
            </Link>
            <div className="flex flex-1 flex-col p-4">
                <div className="mb-2 flex items-center justify-between gap-2">
                    <span className="truncate text-xs font-semibold uppercase tracking-wider text-muted">{product.brand}</span>
                    <StockBadge product={product} />
                </div>
                <Link to={href} className="line-clamp-2 min-h-12 text-sm font-semibold leading-6 text-navy hover:text-accent">
                    {product.name}
                </Link>
                <div className="mt-auto flex items-center justify-between gap-3 pt-4">
                    <ProductPrice product={product} />
                    <button
                        type="button"
                        aria-label={`${t('product.add_to_cart')}: ${product.name}`}
                        disabled={!isPurchasable(product)}
                        onClick={() => addItem(product, 1)}
                        className="grid size-11 shrink-0 place-items-center rounded-lg bg-navy text-white transition hover:bg-accent disabled:bg-slate-200 disabled:text-slate-400"
                    >
                        <ShoppingCart size={18} />
                    </button>
                </div>
            </div>
        </article>
    );
}

export default memo(ProductCard);
