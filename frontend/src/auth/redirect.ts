const GUEST_ONLY_PATHS: ReadonlySet<string> = new Set([
  '/login',
  '/login/2fa',
  '/register',
  '/forgot-password',
  '/reset-password',
]);

const DUMMY_ORIGIN = 'http://mealmind.local';

function containsControlCharacters(value: string): boolean {
  for (let index = 0; index < value.length; index += 1) {
    const code = value.charCodeAt(index);
    if (code <= 0x1f || code === 0x7f) {
      return true;
    }
  }

  return false;
}

/**
 * Validates that a post-login redirect target stays strictly inside the app
 * (rejecting external origins, protocol-relative URLs, backslashes and guest-only loops).
 */
export function sanitizeInternalRedirect(target: unknown, fallback = '/'): string {
  if (typeof target !== 'string') {
    return fallback;
  }

  const trimmed = target.trim();

  if (
    trimmed.length === 0 ||
    !trimmed.startsWith('/') ||
    trimmed.startsWith('//') ||
    trimmed.startsWith('/\\') ||
    trimmed.includes('\\') ||
    containsControlCharacters(trimmed)
  ) {
    return fallback;
  }

  let parsed: URL;

  try {
    parsed = new URL(trimmed, DUMMY_ORIGIN);
  } catch {
    return fallback;
  }

  if (parsed.origin !== DUMMY_ORIGIN) {
    return fallback;
  }

  const normalizedPath = parsed.pathname.replace(/\/+$/, '') || '/';
  if (GUEST_ONLY_PATHS.has(normalizedPath)) {
    return fallback;
  }

  return `${parsed.pathname}${parsed.search}${parsed.hash}`;
}

export interface RouteLocationParts {
  pathname: string;
  search?: string;
  hash?: string;
}

export function buildRedirectTarget(location: RouteLocationParts, fallback = '/'): string {
  const combined = `${location.pathname}${location.search ?? ''}${location.hash ?? ''}`;
  return sanitizeInternalRedirect(combined, fallback);
}
