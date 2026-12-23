import { useState } from 'react';
import { Mail, MapPin, Phone } from 'lucide-react';
import { sendContactMessage } from '../../../api/contact.js';
import { errorStatus } from '../../../api/http.js';
import { useI18n } from '../../../lib/i18n.js';
import { isValidLocalMobile, toInternational } from '../../../lib/phone.js';
import { FieldError } from '../../../ui/Alert.jsx';
import Button from '../../../ui/Button.jsx';
import PhoneInput from '../../../ui/PhoneInput.jsx';
import { useStorefrontData } from '../StorefrontDataContext.jsx';
import { usePageTitle } from '../../../hooks/usePageTitle.js';

const EMPTY_FORM = { name: '', phone: '', email: '', message: '', website: '' };

function validate(form, t) {
    const name = form.name.trim();
    if (!name || name.length > 100) return t('contact.name_required');
    if (!isValidLocalMobile(form.phone)) return t('login.phone_invalid');
    const message = form.message.trim();
    if (message.length < 5 || message.length > 2000) return t('contact.message_required');
    return '';
}

function sendErrorMessage(error, t) {
    const status = errorStatus(error);
    if (status === 429) return t('contact.too_many');
    if (status === 422) return t('contact.validation');
    return t('contact.error');
}

export default function ContactPage() {
    const t = useI18n();
    usePageTitle(t('nav.contact'));
    const { contact } = useStorefrontData();
    const [form, setForm] = useState(EMPTY_FORM);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [sent, setSent] = useState(false);
    const setField = (key) => (value) => setForm((current) => ({ ...current, [key]: value }));

    async function submit(event) {
        event.preventDefault();
        const invalid = validate(form, t);
        setError(invalid);
        if (invalid) return;
        setBusy(true);
        try {
            await sendContactMessage({
                name: form.name.trim(),
                phone: toInternational(form.phone),
                email: form.email.trim() || null,
                message: form.message.trim(),
                website: form.website,
            });
            setSent(true);
        } catch (err) {
            setError(sendErrorMessage(err, t));
        } finally {
            setBusy(false);
        }
    }

    const details = [
        [Phone, t('contact.phone_label'), contact.phone],
        [Mail, t('contact.email_label'), contact.email],
        [MapPin, t('contact.address_label'), contact.address],
    ];

    return (
        <div className="container-shell py-12 sm:py-20">
            <div className="grid gap-12 lg:grid-cols-2">
                <div className="max-w-xl">
                    <p className="section-kicker">{t('nav.contact')}</p>
                    <h1 className="section-title">{t('contact.title')}</h1>
                    <p className="mt-4 max-w-lg leading-7 text-muted">{t('contact.body')}</p>
                    <dl className="mt-10 space-y-5">
                        {details.map(([Icon, label, value]) => (
                            <div key={label} className="flex items-center gap-4">
                                <span className="grid size-11 place-items-center rounded-lg bg-surface text-navy"><Icon size={19} aria-hidden="true" /></span>
                                <div>
                                    <dt className="text-xs text-muted">{label}</dt>
                                    <dd className="text-sm font-bold text-navy">{value}</dd>
                                </div>
                            </div>
                        ))}
                    </dl>
                </div>
                <div className="rounded-2xl border border-line bg-white p-6 shadow-card sm:p-8">
                    {sent ? (
                        <div role="status">
                            <p className="section-kicker">{t('nav.contact')}</p>
                            <h2 className="section-title">{t('contact.success_title')}</h2>
                            <p className="mt-4 text-sm leading-7 text-muted">{t('contact.success_body')}</p>
                        </div>
                    ) : (
                        <form onSubmit={submit} className="relative" noValidate>
                            <h2 className="text-xl font-black text-navy">{t('contact.form_title')}</h2>
                            <label className="form-label mt-6" htmlFor="contact-name">{t('contact.name')}
                                <input id="contact-name" value={form.name} onChange={(e) => setField('name')(e.target.value)} maxLength={100} required className="form-input" />
                            </label>
                            <label className="form-label mt-4" htmlFor="contact-phone">{t('contact.phone_label')}
                                <PhoneInput id="contact-phone" value={form.phone} onChange={setField('phone')} />
                            </label>
                            <label className="form-label mt-4" htmlFor="contact-email">{t('contact.email_optional')}
                                <input id="contact-email" type="email" value={form.email} onChange={(e) => setField('email')(e.target.value)} className="form-input" />
                            </label>
                            <label className="form-label mt-4" htmlFor="contact-message">{t('contact.message')}
                                <textarea id="contact-message" required minLength={5} maxLength={2000} rows={5} value={form.message} onChange={(e) => setField('message')(e.target.value)} className="form-input resize-none" />
                            </label>
                            {/* Honeypot: hidden from people, bots fill it in. */}
                            <div className="absolute left-[-10000px] top-auto h-px w-px overflow-hidden" aria-hidden="true">
                                <label htmlFor="contact-website">website
                                    <input id="contact-website" name="website" tabIndex={-1} autoComplete="off" value={form.website} onChange={(e) => setField('website')(e.target.value)} />
                                </label>
                            </div>
                            <FieldError className="mt-4">{error}</FieldError>
                            <Button className="mt-6 w-full" type="submit" disabled={busy}>
                                {busy ? t('contact.sending') : t('contact.send')}
                            </Button>
                        </form>
                    )}
                </div>
            </div>
        </div>
    );
}
