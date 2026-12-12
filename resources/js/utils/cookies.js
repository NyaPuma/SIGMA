/**
 * Auth cookie helpers.
 *
 * The token cookies are readable by JavaScript by design (the API accepts them
 * as an authentication source), so they get the strictest attributes that keep
 * working everywhere: SameSite=Lax, path scoping and Secure whenever the page
 * is served over HTTPS. Over plain HTTP (local development) browsers reject a
 * Secure cookie, so it is only added for secure origins.
 */

export function authCookie(name, value, maxAgeSeconds) {
    const parts = [`${name}=${encodeURIComponent(value)}`, 'path=/', 'SameSite=Lax'];

    if (typeof maxAgeSeconds === 'number') {
        parts.push(`max-age=${maxAgeSeconds}`);
    }

    if (window.location.protocol === 'https:') {
        parts.push('Secure');
    }

    return parts.join('; ');
}

export function clearAuthCookie(name) {
    return authCookie(name, '', 0);
}
