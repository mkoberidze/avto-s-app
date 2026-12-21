export const ATTACHMENT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'dwg'];
export const ATTACHMENT_ACCEPT = ATTACHMENT_EXTENSIONS.map((ext) => `.${ext}`).join(',');
const MAX_BYTES = 20 * 1024 * 1024;

/** i18n key of the problem with an order attachment, or null when it is fine. */
export function attachmentError(file) {
    if (!file) return null;
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    if (!ATTACHMENT_EXTENSIONS.includes(ext)) return 'checkout.file_type';
    if (file.size > MAX_BYTES) return 'checkout.file_size';
    return null;
}
