import { useRef } from 'react';
import { digitsOnly } from '../../lib/phone.js';
import { useI18n } from '../../lib/i18n.js';

export const OTP_LENGTH = 6;
export const emptyCode = () => Array.from({ length: OTP_LENGTH }, () => '');

/** Six one-digit boxes with auto-advance, backspace-to-previous and paste support. */
export default function OtpCodeInput({ digits, onChange }) {
    const t = useI18n();
    const refs = useRef([]);

    function change(index, value) {
        const clean = digitsOnly(value, 1);
        onChange(digits.map((digit, i) => (i === index ? clean : digit)));
        if (clean && index < OTP_LENGTH - 1) refs.current[index + 1]?.focus();
    }

    function paste(event) {
        const clean = digitsOnly(event.clipboardData.getData('text'), OTP_LENGTH).split('');
        if (!clean.length) return;
        event.preventDefault();
        onChange(Array.from({ length: OTP_LENGTH }, (_, i) => clean[i] || ''));
        refs.current[Math.min(clean.length, OTP_LENGTH - 1)]?.focus();
    }

    return (
        <div onPaste={paste} className="mt-8 flex justify-center gap-2">
            {digits.map((digit, i) => (
                <input
                    key={i}
                    ref={(el) => { refs.current[i] = el; }}
                    autoFocus={i === 0}
                    inputMode="numeric"
                    autoComplete={i === 0 ? 'one-time-code' : 'off'}
                    aria-label={`${t('login.code_title')} ${i + 1}`}
                    value={digit}
                    onChange={(e) => change(i, e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Backspace' && !digit && i > 0) refs.current[i - 1]?.focus();
                    }}
                    className="size-11 rounded-lg border border-line text-center text-xl font-bold outline-none focus:border-accent sm:size-12"
                />
            ))}
        </div>
    );
}
