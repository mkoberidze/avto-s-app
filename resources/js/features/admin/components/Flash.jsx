import Alert from '../../../ui/Alert.jsx';

/** Renders a useFlash() message. */
export default function Flash({ message, className = 'mb-4 whitespace-pre-wrap' }) {
    if (!message) return null;
    return <Alert tone={message.tone} className={className}>{message.text}</Alert>;
}
