(function () {
    const cookieName = 'tg_fp';
    if (document.cookie.split('; ').some(cookie => cookie.startsWith(cookieName + '='))) return;

    const encoder = new TextEncoder();
    const source = [
        navigator.userAgent || '', navigator.platform || '', navigator.language || '',
        `${screen.width}x${screen.height}x${screen.colorDepth || 0}`,
        Intl.DateTimeFormat().resolvedOptions().timeZone || '',
    ].join('|');

    async function createFingerprint() {
        if (!window.crypto?.subtle) return;
        const buffer = await crypto.subtle.digest('SHA-256', encoder.encode(source));
        const hash = Array.from(new Uint8Array(buffer)).map(byte => byte.toString(16).padStart(2, '0')).join('');
        document.cookie = `${cookieName}=${hash}; Max-Age=${60 * 60 * 24 * 180}; Path=/; SameSite=Lax`;
        document.cookie = `tg_fp_meta=${encodeURIComponent(JSON.stringify({platform: navigator.platform || '', language: navigator.language || ''}))}; Max-Age=${60 * 60 * 24 * 180}; Path=/; SameSite=Lax`;
    }

    createFingerprint().catch(() => {});
})();
