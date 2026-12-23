import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { Paperclip, Phone } from 'lucide-react';
import { errorBody, errorStatus } from '../../api/http.js';
import { placeOrder } from '../../api/orders.js';
import { useI18n } from '../../lib/i18n.js';
import { formatMoney } from '../../lib/money.js';
import Alert, { FieldError } from '../../ui/Alert.jsx';
import Button from '../../ui/Button.jsx';
import { useAuth } from '../auth/AuthContext.jsx';
import { useCart } from '../cart/CartContext.jsx';
import OrderSummary from '../cart/components/OrderSummary.jsx';
import PromoCodeForm from '../promo/PromoCodeForm.jsx';
import { ATTACHMENT_ACCEPT, attachmentError } from './attachment.js';
import { cartSignature, checkoutToken, clearCheckoutToken } from './clientToken.js';
import CheckoutItems from './components/CheckoutItems.jsx';
import OrderConfirmation from './components/OrderConfirmation.jsx';
import UnavailableItems from './components/UnavailableItems.jsx';
import { usePageTitle } from '../../hooks/usePageTitle.js';

function orderFormData({ name, address, comment, file, token, total, promo, items }) {
    const body = new FormData();
    body.append('customer_name', name.trim());
    body.append('address', address.trim());
    if (comment.trim()) body.append('comment', comment.trim());
    body.append('client_token', token);
    body.append('expected_total', total.toFixed(2));
    if (promo) {
        body.append('promo_code', promo.code);
        if (promo.link_visit_key) body.append('promo_visit_key', promo.link_visit_key);
    }
    if (file) body.append('attachment', file);
    items.forEach((item, i) => {
        body.append(`items[${i}][product_id]`, item.id);
        body.append(`items[${i}][quantity]`, String(item.quantity));
    });
    return body;
}

/** Order request form. Rendered inside RequireAuth, so `user` is always set. */
export default function CheckoutPage() {
    const t = useI18n();
    usePageTitle(t('checkout.title'), { indexable: false });
    const { user } = useAuth();
    const {
        items, unavailableIds: refreshUnavailable, promo, promoActive, promoNotice, total, removeItem, removePromoCode, clearPromoNotice, applyServerQuote, clear,
    } = useCart();
    const [name, setName] = useState(user?.name || '');
    const [address, setAddress] = useState('');
    const [comment, setComment] = useState('');
    const [file, setFile] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    // When set, the total changed and the customer must confirm it before submitting again.
    const [reviewMessage, setReviewMessage] = useState('');
    const [unavailable, setUnavailable] = useState([]);
    const [placedOrder, setPlacedOrder] = useState(null);

    // Lines the server refused at submit, plus lines the last price refresh no longer returned.
    const unavailableIds = useMemo(
        () => new Set([...refreshUnavailable, ...unavailable.map((row) => String(row.product_id))]),
        [refreshUnavailable, unavailable]
    );

    // The promo expired while the customer was here: show it once, then drop the site-wide notice.
    useEffect(() => {
        if (promoNotice !== 'expired') return;
        setReviewMessage(t('checkout.promo_expired_review'));
        clearPromoNotice();
    }, [promoNotice, clearPromoNotice, t]);

    if (placedOrder) return <OrderConfirmation order={placedOrder} />;

    if (!items.length) {
        return (
            <div className="container-shell py-12 text-center">
                <h1 className="section-title">{t('checkout.title')}</h1>
                <p className="mt-3 text-muted">{t('checkout.empty')}</p>
                <Button as={Link} to="/products" className="mt-6" variant="ghost">{t('cart.continue')}</Button>
            </div>
        );
    }

    function resetReview() {
        setReviewMessage('');
        setError('');
    }

    function removeUnavailable(id) {
        removeItem(id);
        setUnavailable((rows) => rows.filter((row) => String(row.product_id) !== id));
    }

    function handleOrderError(err) {
        const status = errorStatus(err);
        const body = errorBody(err);
        if (status === 422 && body.message === 'items_unavailable') {
            setUnavailable(body.items || []);
            setError(t('checkout.unavailable'));
        } else if (status === 409 && body.message === 'order_total_changed') {
            // Use the server's prices so the next submission matches; the customer confirms first.
            const promoInvalid = body.reason === 'promo_code_invalid';
            if (promoInvalid) removePromoCode();
            applyServerQuote(body.items);
            setReviewMessage(t(promoInvalid ? 'checkout.promo_expired_review' : 'checkout.total_changed_review'));
        } else if (status === 422) {
            setError(t('checkout.validation'));
        } else {
            setError(t('checkout.error'));
        }
    }

    async function submit(event) {
        event.preventDefault();
        if (busy || reviewMessage) return;
        setError('');
        setUnavailable([]);
        if (!address.trim()) {
            setError(t('checkout.address_required'));
            return;
        }
        const fileProblem = attachmentError(file);
        if (fileProblem) {
            setError(t(fileProblem));
            return;
        }
        const activePromo = promoActive ? promo : null;
        setBusy(true);
        try {
            const order = await placeOrder(orderFormData({
                name, address, comment, file, total, items,
                promo: activePromo,
                token: checkoutToken(cartSignature(items, activePromo?.code)),
            }));
            clearCheckoutToken();
            clear();
            setPlacedOrder(order);
        } catch (err) {
            handleOrderError(err);
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="container-shell py-10">
            <h1 className="section-title">{t('checkout.title')}</h1>
            <p className="mt-3 text-muted">{t('checkout.text')}</p>
            <PromoCodeForm className="mt-6" onChange={resetReview} />
            <form onSubmit={submit} className="mt-8 grid gap-8 lg:grid-cols-[1fr_22rem]" noValidate>
                <div className="grid h-fit gap-5 rounded-xl border border-line p-5 sm:grid-cols-2 sm:p-7">
                    <label className="form-label">{t('checkout.full_name')}
                        <input required name="customer_name" autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} className="form-input" maxLength={100} />
                    </label>
                    <label className="form-label">{t('checkout.phone')}
                        <span className="relative mt-2 block">
                            <Phone className="absolute left-4 top-1/2 -translate-y-1/2 text-muted" size={17} aria-hidden="true" />
                            <input name="phone" value={user?.phone || ''} readOnly className="form-input !mt-0 bg-surface !pl-12" />
                        </span>
                    </label>
                    <label className="form-label sm:col-span-2">{t('checkout.address')}
                        <input required name="address" autoComplete="street-address" value={address} onChange={(e) => setAddress(e.target.value)} className="form-input" maxLength={500} />
                    </label>
                    <label className="form-label sm:col-span-2">{t('checkout.comment')}
                        <textarea name="comment" rows={5} value={comment} onChange={(e) => setComment(e.target.value)} className="form-input resize-none" maxLength={2000} />
                    </label>
                    <label className="form-label sm:col-span-2">
                        <span className="inline-flex items-center gap-2"><Paperclip size={16} aria-hidden="true" />{t('checkout.attachment')}</span>
                        <input
                            type="file"
                            name="attachment"
                            accept={ATTACHMENT_ACCEPT}
                            onChange={(e) => setFile(e.target.files?.[0] || null)}
                            className="mt-2 block w-full text-sm text-muted file:mr-4 file:rounded-lg file:border-0 file:bg-surface file:px-4 file:py-3 file:font-semibold file:text-navy"
                        />
                    </label>
                    <FieldError className="sm:col-span-2">{error}</FieldError>
                    <UnavailableItems rows={unavailable} items={items} onRemove={removeUnavailable} />
                </div>
                <aside className="h-fit rounded-xl bg-surface p-6">
                    <CheckoutItems unavailableIds={unavailableIds} />
                    <OrderSummary />
                    {reviewMessage ? (
                        <>
                            <Alert tone="warning" className="mb-4">
                                {reviewMessage}
                                <span className="mt-2 block">{t('checkout.current_total')} {formatMoney(total)}</span>
                            </Alert>
                            <Button className="w-full" onClick={resetReview}>{t('checkout.confirm_updated_total')}</Button>
                        </>
                    ) : (
                        <Button disabled={busy} className="w-full" type="submit">
                            {busy ? t('checkout.placing') : t('checkout.place')}
                        </Button>
                    )}
                </aside>
            </form>
        </div>
    );
}
