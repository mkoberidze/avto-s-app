import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ShieldCheck } from 'lucide-react';
import { getMyOrders } from '../../api/orders.js';
import { useAsync } from '../../hooks/useAsync.js';
import { useI18n } from '../../lib/i18n.js';
import { FieldError } from '../../ui/Alert.jsx';
import Button from '../../ui/Button.jsx';
import EmptyState from '../../ui/EmptyState.jsx';
import { SkeletonList } from '../../ui/Skeleton.jsx';
import { useAuth } from '../auth/AuthContext.jsx';
import OrderHistoryItem from './components/OrderHistoryItem.jsx';
import { usePageTitle } from '../../hooks/usePageTitle.js';

function ProfileForm({ user, updateProfile }) {
    const t = useI18n();
    const [name, setName] = useState(user?.name || '');
    const [saving, setSaving] = useState(false);
    const [saved, setSaved] = useState(false);
    const [error, setError] = useState('');

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setSaved(false);
        setError('');
        try {
            await updateProfile(name);
            setSaved(true);
        } catch {
            setError(t('account.save_error'));
        } finally {
            setSaving(false);
        }
    }

    return (
        <form onSubmit={save} className="rounded-xl border border-line p-6">
            <h2 className="text-lg font-bold text-navy">{t('account.profile')}</h2>
            <div className="mt-5 flex flex-col gap-3 sm:flex-row">
                <input aria-label={t('checkout.full_name')} autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} placeholder={t('checkout.full_name')} className="form-input mt-0" maxLength={100} />
                <Button type="submit" disabled={saving}>{saving ? t('account.saving') : t('account.save')}</Button>
            </div>
            {saved ? <p role="status" className="mt-3 text-sm text-emerald-700">{t('account.name_saved')}</p> : null}
            <FieldError className="mt-3">{error}</FieldError>
        </form>
    );
}

/** Rendered inside RequireAuth. */
export default function AccountPage() {
    const t = useI18n();
    usePageTitle(t('nav.account'), { indexable: false });
    const navigate = useNavigate();
    const { user, signOut, updateProfile } = useAuth();
    const orders = useAsync(({ signal }) => getMyOrders({ signal }), [], { initialData: [] });

    function logout() {
        signOut();
        navigate('/');
    }

    return (
        <div className="container-shell py-12">
            <h1 className="section-title">{t('account.title')}</h1>
            <div className="mt-8 grid gap-7 lg:grid-cols-[18rem_1fr]">
                <aside className="h-fit rounded-xl bg-navy p-6 text-white">
                    <span className="grid size-12 place-items-center rounded-full bg-white/10"><ShieldCheck aria-hidden="true" /></span>
                    <p className="mt-4 font-bold">{user?.phone}</p>
                    <button type="button" onClick={logout} className="mt-7 text-sm font-semibold text-white/60 hover:text-white">{t('account.logout')}</button>
                </aside>
                <div className="space-y-7">
                    <ProfileForm user={user} updateProfile={updateProfile} />
                    <section>
                        <h2 className="mb-4 text-lg font-bold text-navy">{t('account.history')}</h2>
                        {orders.error ? <FieldError className="mb-4">{t('account.load_error')}</FieldError> : null}
                        {orders.loading ? (
                            <SkeletonList count={2} className="h-20 rounded-xl" />
                        ) : orders.data?.length ? (
                            <ul className="space-y-3">
                                {orders.data.map((order) => <OrderHistoryItem key={order.id} order={order} />)}
                            </ul>
                        ) : !orders.error ? (
                            <EmptyState
                                title={t('account.empty')}
                                body={t('account.empty_body')}
                                action={<Button as={Link} to="/products" variant="ghost">{t('cart.continue')}</Button>}
                            />
                        ) : null}
                    </section>
                </div>
            </div>
        </div>
    );
}
