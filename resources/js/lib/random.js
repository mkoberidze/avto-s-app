/**
 * Random lowercase hex string. Uses crypto.getRandomValues (available on plain
 * HTTP too, unlike crypto.randomUUID) and falls back to Math.random.
 */
export function randomHex(length = 64) {
    const bytes = new Uint8Array(Math.ceil(length / 2));
    const cryptoApi = globalThis.crypto;
    if (cryptoApi?.getRandomValues) {
        cryptoApi.getRandomValues(bytes);
    } else {
        for (let i = 0; i < bytes.length; i += 1) bytes[i] = Math.floor(Math.random() * 256);
    }
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('').slice(0, length);
}
