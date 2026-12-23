import { useEffect, useState } from 'react';
import { ShieldCheck } from 'lucide-react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { errorBody, errorStatus } from '../../api/http.js';
import { useI18n } from '../../lib/i18n.js';
import { isValidLocalMobile, toInternational } from '../../lib/phone.js';
import { safeInternalPath } from '../../lib/safePath.js';
import { FieldError } from '../../ui/Alert.jsx';
import Button from '../../ui/Button.jsx';
import PhoneInput from '../../ui/PhoneInput.jsx';
import Skeleton from '../../ui/Skeleton.jsx';
import { useAuth } from './AuthContext.jsx';
import OtpCodeInput, { emptyCode, OTP_LENGTH } from './OtpCodeInput.jsx';
import { usePageTitle } from '../../hooks/usePageTitle.js';

const RESEND_SECONDS = 60;

function requestErrorMessage(error, t) {
    const status = errorStatus(error);
    if (status === 503) return t('login.sms_failed');
    if (status === 429) return t('login.too_many', { n: errorBody(error).retry_after ?? RESEND_SECONDS });
    return t('login.error');
}

export default function LoginPage() {
    const t = useI18n();
    usePageTitle(t('nav.sign_in'), { indexable: false });
    const navigate = useNavigate();
    const location = useLocation();
    const { isAuthenticated, loading, requestOtp, verifyOtp } = useAuth();
    const redirectTo = safeInternalPath(new URLSearchParams(location.search).get('redirect'), '/');
    const [step, setStep] = useState('phone');
    const [phone, setPhone] = useState('');
    const [digits, setDigits] = useState(emptyCode);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [countdown, setCountdown] = useState(0);

    useEffect(() => {
        if (step !== 'code' || countdown <= 0) return undefined;
        const timer = window.setTimeout(() => setCountdown((n) => n - 1), 1000);
        return () => window.clearTimeout(timer);
    }, [countdown, step]);

    if (loading) {
        return (
            <div className="container-shell grid min-h-[44rem] place-items-center py-12">
                <Skeleton className="h-80 w-full max-w-md rounded-2xl" />
            </div>
        );
    }

    if (isAuthenticated) return <Navigate to={redirectTo} replace />;

    const fullPhone = toInternational(phone);

    async function sendCode() {
        setBusy(true);
        setError('');
        try {
            await requestOtp(fullPhone);
            setCountdown(RESEND_SECONDS);
            return true;
        } catch (err) {
            setError(requestErrorMessage(err, t));
            return false;
        } finally {
            setBusy(false);
        }
    }

    async function submitPhone(event) {
        event.preventDefault();
        if (!isValidLocalMobile(phone)) {
            setError(t('login.phone_invalid'));
            return;
        }
        if (await sendCode()) {
            setDigits(emptyCode());
            setStep('code');
        }
    }

    async function submitCode(event) {
        event.preventDefault();
        setError('');
        const code = digits.join('');
        if (code.length !== OTP_LENGTH) {
            setError(t('login.invalid'));
            return;
        }
        setBusy(true);
        try {
            await verifyOtp(fullPhone, code);
            navigate(redirectTo, { replace: true });
        } catch (err) {
            setError(errorStatus(err) === 422 ? t('login.invalid') : requestErrorMessage(err, t));
            setBusy(false);
        }
    }

    function resend() {
        if (countdown > 0 || busy) return;
        sendCode();
    }

    return (
        <div className="container-shell grid min-h-[44rem] place-items-center py-12">
            <div className="w-full max-w-md rounded-2xl border border-line bg-white p-6 shadow-card sm:p-9">
                <div className="mx-auto mb-6 grid size-12 place-items-center rounded-xl bg-navy text-white">
                    <ShieldCheck aria-hidden="true" />
                </div>
                {step === 'phone' ? (
                    <form onSubmit={submitPhone} noValidate>
                        <h1 className="text-center text-2xl font-black text-navy">{t('login.title')}</h1>
                        <p className="mx-auto mt-3 max-w-sm text-center text-sm leading-6 text-muted">{t('login.text')}</p>
                        <label className="mt-8 block text-sm font-bold text-navy" htmlFor="login-phone">{t('login.phone')}</label>
                        <PhoneInput id="login-phone" value={phone} onChange={setPhone} autoFocus />
                        <FieldError className="mt-3 text-center">{error}</FieldError>
                        <Button className="mt-5 w-full" type="submit" disabled={busy}>{busy ? t('login.sending') : t('login.send')}</Button>
                    </form>
                ) : (
                    <form onSubmit={submitCode}>
                        <h1 className="text-center text-2xl font-black text-navy">{t('login.code_title')}</h1>
                        <p className="mt-3 text-center text-sm text-muted">
                            {t('login.code_text')} <strong className="text-navy">{fullPhone}</strong>
                        </p>
                        <p className="mt-2 text-center text-xs text-muted">{t('login.validity')}</p>
                        <OtpCodeInput digits={digits} onChange={setDigits} />
                        <FieldError className="mt-4 text-center">{error}</FieldError>
                        <Button className="mt-5 w-full" type="submit" disabled={busy}>{busy ? t('login.verifying') : t('login.verify')}</Button>
                        <button
                            type="button"
                            disabled={countdown > 0 || busy}
                            onClick={resend}
                            className="mt-4 w-full text-center text-sm font-semibold text-accent disabled:text-muted"
                        >
                            {t('login.resend')}{countdown > 0 ? ` (${countdown})` : ''}
                        </button>
                    </form>
                )}
            </div>
        </div>
    );
}
