import { digitsOnly, PHONE_PREFIX } from '../lib/phone.js';
import { useI18n } from '../lib/i18n.js';

/** Georgian mobile number input: fixed +995 prefix, 9 digits. */
export default function PhoneInput({ id, value, onChange, autoFocus = false, className = 'mt-2' }) {
    const t = useI18n();
    return (
        <span className={`flex h-12 overflow-hidden rounded-lg border border-line focus-within:border-accent ${className}`}>
            <span className="flex items-center border-r border-line bg-surface px-3 text-sm font-semibold">{PHONE_PREFIX}</span>
            <input
                id={id}
                autoFocus={autoFocus}
                required
                inputMode="numeric"
                autoComplete="tel-national"
                value={value}
                onChange={(e) => onChange(digitsOnly(e.target.value, 9))}
                placeholder={t('login.placeholder')}
                className="min-w-0 flex-1 px-4 outline-none"
            />
        </span>
    );
}
