/** Save a Blob as a file. The object URL is revoked later so slow browsers can start the download. */
export function saveBlob(blob, filename) {
    const href = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = href;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(href), 30_000);
}

/** File name from a Content-Disposition header, or the fallback. */
export function filenameFromDisposition(header, fallback) {
    const value = header || '';
    const star = /filename\*=UTF-8''([^;]+)/i.exec(value);
    if (star) {
        try {
            return decodeURIComponent(star[1]);
        } catch {
            return fallback;
        }
    }
    const quoted = /filename="?([^";]+)"?/i.exec(value);
    return quoted ? quoted[1] : fallback;
}
