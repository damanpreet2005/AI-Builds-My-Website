/** Mirrors App\Services\Ingest\LinkClassifier so the form can label links as you type. */
export function linkKind(raw) {
    const value = (raw || '').trim();
    if (!value) return null;
    let url;
    try {
        url = new URL(/^[a-z][a-z0-9+.-]*:\/\//i.test(value) ? value : `https://${value}`);
    } catch {
        return 'invalid';
    }
    if (!url.hostname.includes('.')) return 'invalid';
    const host = url.hostname.toLowerCase().replace(/^(www\.|m\.|mobile\.|web\.)/, '');
    const path = url.pathname.toLowerCase();

    if (host === 'instagram.com' || host === 'instagr.am') return 'instagram';
    if (['facebook.com', 'fb.com', 'fb.me', 'business.facebook.com'].includes(host)) return 'facebook';
    if (
        ['maps.app.goo.gl', 'g.page', 'g.co', 'business.google.com'].includes(host) ||
        host.startsWith('maps.google.') ||
        (host === 'goo.gl' && path.startsWith('/maps')) ||
        (/^google\.[a-z.]+$/.test(host) && (path.startsWith('/maps') || path.startsWith('/search')))
    )
        return 'google_business';
    if (['x.com', 'twitter.com', 'linkedin.com', 'youtube.com', 'youtu.be', 'threads.net', 'pinterest.com', 'wa.me'].includes(host)) return 'social';
    return 'website';
}

export const kindLabel = {
    website: 'Website',
    instagram: 'Instagram',
    facebook: 'Facebook',
    google_business: 'Google Business listing',
    social: 'Social profile',
    pdf: 'PDF',
    spreadsheet: 'Price list',
    image: 'Photo',
    text: 'Text file',
    invalid: 'Not a link',
};

export function fileKind(file) {
    const ext = file.name.split('.').pop()?.toLowerCase();
    if (ext === 'pdf') return 'pdf';
    if (['csv', 'xlsx', 'xls'].includes(ext)) return 'spreadsheet';
    if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) return 'image';
    if (ext === 'txt') return 'text';
    return null;
}

export const ACCEPT = '.pdf,.csv,.xlsx,.xls,.txt,.jpg,.jpeg,.png,.webp';
export const MAX_FILE_BYTES = 15 * 1024 * 1024;
export const MAX_FILES = 12;

export function formatBytes(n) {
    if (!n && n !== 0) return '';
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${Math.round(n / 1024)} KB`;
    return `${(n / 1024 / 1024).toFixed(1)} MB`;
}

export function plural(n, one, many = `${one}s`) {
    return `${n} ${n === 1 ? one : many}`;
}
