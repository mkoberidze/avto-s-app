import { useI18n } from '../lib/i18n.js';
import Button from './Button.jsx';

/** "Something went wrong" panel with a retry button. */
export default function ErrorState({ message, onRetry, className = 'p-8' }) {
    const t = useI18n();
    return (
        <div className={`text-center ${className}`}>
            <p role="alert" className="text-sm text-muted">{message || t('admin.error')}</p>
            {onRetry ? <Button className="mt-4" onClick={onRetry}>{t('admin.retry')}</Button> : null}
        </div>
    );
}
