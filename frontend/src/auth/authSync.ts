import type { AuthUser, UserRole } from '../types/api';

export const AUTH_BROADCAST_CHANNEL = 'mealmind.auth';
export const AUTH_REFRESH_LOCK = 'mealmind.auth.refresh';

export type AuthLogoutReason = 'logout' | 'session_invalidated';

export type AuthBroadcastMessage =
  | {
      type: 'session_refreshed';
      tabId: string;
      sessionId: string;
      accessToken: string;
      sessionExpiresAt: string;
      refreshedAt: number;
      emittedAt: number;
    }
  | {
      type: 'session_established';
      tabId: string;
      sessionId: string;
      accessToken: string;
      sessionExpiresAt: string | null;
      user: AuthUser;
      emittedAt: number;
    }
  | {
      type: 'logged_out';
      tabId: string;
      sessionId: string | null;
      reason: AuthLogoutReason;
      emittedAt: number;
    };

export interface AuthChannelHandle {
  post: (message: AuthBroadcastMessage) => void;
  close: () => void;
}

export type CrossTabLockResult<T> =
  { ok: true; value: T } | { ok: false; reason: 'unavailable' | 'acquire_failed'; cause?: unknown };

const VALID_ROLES: ReadonlySet<UserRole> = new Set(['user', 'admin']);

/** Local FIFO queue used only for non-refresh cookie operations when Web Locks API is absent. */
const localFallbackQueues = new Map<string, Promise<void>>();

function isPlainObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isNonEmptyString(value: unknown): value is string {
  return typeof value === 'string' && value.length > 0;
}

function isValidAuthUser(value: unknown): value is AuthUser {
  return (
    isPlainObject(value) &&
    typeof value.id === 'number' &&
    Number.isInteger(value.id) &&
    typeof value.name === 'string' &&
    typeof value.email === 'string' &&
    typeof value.role === 'string' &&
    VALID_ROLES.has(value.role as UserRole) &&
    typeof value.two_factor_enabled === 'boolean'
  );
}

function isAuthBroadcastMessage(value: unknown): value is AuthBroadcastMessage {
  if (
    !isPlainObject(value) ||
    typeof value.type !== 'string' ||
    !isNonEmptyString(value.tabId) ||
    typeof value.emittedAt !== 'number' ||
    !Number.isFinite(value.emittedAt)
  ) {
    return false;
  }

  if (value.type === 'session_refreshed') {
    return (
      isNonEmptyString(value.sessionId) &&
      isNonEmptyString(value.accessToken) &&
      typeof value.sessionExpiresAt === 'string' &&
      typeof value.refreshedAt === 'number'
    );
  }

  if (value.type === 'session_established') {
    return (
      isNonEmptyString(value.sessionId) &&
      isNonEmptyString(value.accessToken) &&
      (value.sessionExpiresAt === null || typeof value.sessionExpiresAt === 'string') &&
      isValidAuthUser(value.user)
    );
  }

  if (value.type === 'logged_out') {
    return (
      (value.sessionId === null || isNonEmptyString(value.sessionId)) &&
      (value.reason === 'logout' || value.reason === 'session_invalidated')
    );
  }

  return false;
}

export function createTabId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  return `tab-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export function createSessionId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  return `session-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Extracts the backend `sid` (session ID) claim from an access JWT payload
 * strictly for cross-tab session correlation — never for authorization decisions.
 */
export function extractJwtSessionId(accessToken: string): string | null {
  const parts = accessToken.split('.');
  if (parts.length !== 3 || parts[1].length === 0) {
    return null;
  }

  try {
    const base64 = parts[1].replace(/-/g, '+').replace(/_/g, '/');
    const padded = base64.padEnd(Math.ceil(base64.length / 4) * 4, '=');

    if (typeof atob !== 'function') {
      return null;
    }

    const binary = atob(padded);
    const bytes = Uint8Array.from(binary, (char) => char.charCodeAt(0));
    const jsonText = typeof TextDecoder === 'function' ? new TextDecoder().decode(bytes) : binary;
    const payload: unknown = JSON.parse(jsonText);

    if (!isPlainObject(payload)) {
      return null;
    }

    if (typeof payload.sid === 'string' && payload.sid.trim().length > 0) {
      return payload.sid.trim();
    }

    if (typeof payload.sid === 'number' && Number.isFinite(payload.sid)) {
      return String(payload.sid);
    }

    return null;
  } catch {
    return null;
  }
}

export function isWebLocksSupported(): boolean {
  return (
    typeof navigator !== 'undefined' &&
    navigator.locks !== undefined &&
    navigator.locks !== null &&
    typeof navigator.locks.request === 'function'
  );
}

/**
 * Serializes refresh token rotation across browser tabs using the Web Locks API.
 *
 * Fail-closed by design: if Web Locks API is unavailable or lock acquisition fails,
 * the task is NEVER executed without cross-tab mutual exclusion, preventing concurrent
 * refresh calls from triggering refresh-token replay invalidation on the backend.
 */
export async function withCrossTabRefreshLock<T>(
  lockName: string,
  task: () => Promise<T>,
): Promise<CrossTabLockResult<T>> {
  if (!isWebLocksSupported()) {
    return { ok: false, reason: 'unavailable' };
  }

  let hasTaskError = false;
  let taskError: unknown;
  let taskValue!: T;
  let callbackCompleted = false;

  try {
    await navigator.locks.request(lockName, async () => {
      try {
        taskValue = await task();
      } catch (error) {
        hasTaskError = true;
        taskError = error;
      } finally {
        callbackCompleted = true;
      }
    });
  } catch (cause) {
    if (hasTaskError) {
      throw taskError;
    }

    return { ok: false, reason: 'acquire_failed', cause };
  }

  if (hasTaskError) {
    throw taskError;
  }

  if (!callbackCompleted) {
    return { ok: false, reason: 'acquire_failed' };
  }

  return { ok: true, value: taskValue };
}

/**
 * Serializes cookie-mutating operations (`login`, `verifyTwoFactor`, `logout`) on the
 * same cross-tab Web Lock as `refresh` whenever Web Locks API is available, so a delayed
 * refresh cannot overwrite the refresh cookie of a newly established or cleared session.
 *
 * When Web Locks API is unavailable (in which case refresh itself fails closed and never
 * runs), falls back to an in-tab FIFO queue so single-tab auth operations still serialize.
 */
export async function withOptionalCrossTabLock<T>(
  lockName: string,
  task: () => Promise<T>,
): Promise<CrossTabLockResult<T>> {
  if (isWebLocksSupported()) {
    return withCrossTabRefreshLock(lockName, task);
  }

  const previous = localFallbackQueues.get(lockName) ?? Promise.resolve();
  let release!: () => void;
  const current = new Promise<void>((resolve) => {
    release = resolve;
  });
  const chained = previous.then(() => current);
  localFallbackQueues.set(lockName, chained);

  await previous;

  try {
    const value = await task();
    return { ok: true, value };
  } finally {
    release();
    if (localFallbackQueues.get(lockName) === chained) {
      localFallbackQueues.delete(lockName);
    }
  }
}

export function createAuthChannel(
  onMessage: (message: AuthBroadcastMessage) => void,
  channelName: string = AUTH_BROADCAST_CHANNEL,
): AuthChannelHandle {
  if (typeof BroadcastChannel !== 'function') {
    return {
      post: () => undefined,
      close: () => undefined,
    };
  }

  let channel: BroadcastChannel | null = null;

  try {
    channel = new BroadcastChannel(channelName);
  } catch {
    return {
      post: () => undefined,
      close: () => undefined,
    };
  }

  const handleMessage = (event: MessageEvent<unknown>) => {
    if (isAuthBroadcastMessage(event.data)) {
      onMessage(event.data);
    }
  };

  try {
    channel.addEventListener('message', handleMessage);
  } catch {
    try {
      channel.close();
    } catch {
      // Ignore close errors after failed listener registration.
    }
    return {
      post: () => undefined,
      close: () => undefined,
    };
  }

  return {
    post: (message) => {
      try {
        channel?.postMessage(message);
      } catch {
        // Ignore post errors if the channel is unavailable or closing.
      }
    },
    close: () => {
      if (!channel) {
        return;
      }

      const activeChannel = channel;
      channel = null;

      try {
        activeChannel.removeEventListener('message', handleMessage);
        activeChannel.close();
      } catch {
        // Ignore close errors during teardown.
      }
    },
  };
}
