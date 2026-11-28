/**
 * Only same-origin, app-internal paths may be used as a post-login destination, otherwise
 * `?next=https://evil.example` would be an open redirect. Protocol-relative (`//host`) and
 * backslash tricks (`/\host`) are rejected too, as are the auth screens themselves (redirect loops).
 */
export function safeNextPath(next: string | null | undefined, fallback = '/dashboard'): string {
  if (!next || !next.startsWith('/') || next.startsWith('//') || next.includes('\\')) return fallback;
  if (/^\/(login|register|forgot-password|reset-password)(\/|\?|#|$)/.test(next)) return fallback;
  return next;
}
