export type CookieConsent = 'all' | 'required';

export function readCookieConsent(): CookieConsent | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('cookies_accepted='));
    const value = match ? decodeURIComponent(match.slice('cookies_accepted='.length)) : null;

    return value === 'all' || value === 'required' ? value : null;
}

export function storeCookieConsent(value: CookieConsent): void {
    const expires = new Date();
    expires.setDate(expires.getDate() + 365);
    document.cookie = `cookies_accepted=${value}; expires=${expires.toUTCString()}; path=/; SameSite=Lax`;
}
