import type { AuthUser, UserRole } from '../types/api';

export const AUTH_BROADCAST_CHANNEL = 'mealmind.auth';
export const AUTH_REFRESH_LOCK = 'mealmind.auth.refresh';

export type AuthLogoutReason = 'logout' | 'session_invalidated';

export type AuthBroadcastMessage =
  | {
      type: 'session_refreshed';
      tabId: string;
      accessToken: string;
      sessionExpiresAt: string;
      refreshedAt: number;
    }
  | {
      type: 'session_established';
      tabId: string;
      accessToken: string;
      sessionExpiresAt: string | null;
      user: AuthUser;
    }
  | {
      type: 'logged_out';
      tabId: string;
      reason: AuthLogoutReason;
    };

export interface AuthChannelHandle {
  post: (message: AuthBroadcastMessage) => void;
  close: () => void;
}

const VALID_ROLES: ReadonlySet<UserRole> = new Set(['user', 'admin']);

function isPlainObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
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
  if (!isPlainObject(value) || typeof value.type !== 'string' || typeof value.tabId !== 'string') {
    return false;
  }

  if (value.type === 'session_refreshed') {
    return (
      typeof value.accessToken === 'string' &&
      value.accessToken.length > 0 &&
      typeof value.sessionExpiresAt === 'string' &&
      typeof value.refreshedAt === 'number'
    );
  }

  if (value.type === 'session_established') {
    return (
      typeof value.accessToken === 'string' &&
      value.accessToken.length > 0 &&
      (value.sessionExpiresAt === null || typeof value.sessionExpiresAt === 'string') &&
      isValidAuthUser(value.user)
    );
  }

  if (value.type === 'logged_out') {
    return value.reason === 'logout' || value.reason === 'session_invalidated';
  }

  return false;
}

export function createTabId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  return `tab-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Serializes refresh token rotation across browser tabs using the Web Locks API
 * when supported, falling back to direct execution otherwise.
 */
export async function withCrossTabRefreshLock<T>(
  lockName: string,
  task: () => Promise<T>,
): Promise<T> {
  if (
    typeof navigator !== 'undefined' &&
    navigator.locks &&
    typeof navigator.locks.request === 'function'
  ) {
    let resolveResult!: (value: T) => void;
    const resultPromise = new Promise<T>((resolve) => {
      resolveResult = resolve;
    });

    await navigator.locks.request(lockName, async () => {
      resolveResult(await task());
    });

    return resultPromise;
  }

  return task();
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

  channel.addEventListener('message', handleMessage);

  return {
    post: (message) => {
      try {
        channel?.postMessage(message);
      } catch {
        // Ignore post errors if the channel is already closing.
      }
    },
    close: () => {
      if (!channel) {
        return;
      }

      channel.removeEventListener('message', handleMessage);
      channel.close();
      channel = null;
    },
  };
}
