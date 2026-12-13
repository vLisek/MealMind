import { useEffect, useMemo, useState, useSyncExternalStore, type ReactNode } from 'react';
import { configureApiAuth } from '../services/apiClient';
import { AuthContext, type AuthContextValue } from './AuthContext';
import { createAuthCoordinator, type AuthCoordinator } from './authCoordinator';

export interface AuthProviderProps {
  children: ReactNode;
  /** Optional custom coordinator instance (primarily for tests). */
  coordinator?: AuthCoordinator;
}

export function AuthProvider({ children, coordinator: providedCoordinator }: AuthProviderProps) {
  const [coordinator] = useState<AuthCoordinator>(
    () => providedCoordinator ?? createAuthCoordinator(),
  );

  const state = useSyncExternalStore(
    coordinator.subscribe,
    coordinator.getState,
    coordinator.getState,
  );

  useEffect(() => {
    coordinator.connectChannel();
    const detachApiAuth = configureApiAuth(coordinator.createApiAdapter());
    void coordinator.bootstrap();

    return () => {
      detachApiAuth();
      coordinator.disconnectChannel();
    };
  }, [coordinator]);

  const value = useMemo<AuthContextValue>(
    () => ({
      status: state.status,
      sessionEpoch: state.sessionEpoch,
      suspendedFromEpoch: state.suspendedFromEpoch,
      user: state.user,
      sessionExpiresAt: state.sessionExpiresAt,
      twoFactorChallenge: state.twoFactorChallenge,
      sessionNotice: state.sessionNotice,
      isInitializing: state.status === 'initializing',
      isAuthenticated: state.status === 'authenticated' && state.user !== null,
      isAdmin: state.status === 'authenticated' && state.user?.role === 'admin',
      login: (payload, redirectTo) => coordinator.login(payload, redirectTo),
      verifyTwoFactor: (input) => coordinator.verifyTwoFactor(input),
      cancelTwoFactorChallenge: () => coordinator.cancelTwoFactorChallenge(),
      logout: () => coordinator.logout(),
      refreshUser: () => coordinator.refreshUser(),
      suspendSessionForPostAction: (expectedSessionEpoch) =>
        coordinator.suspendSessionForPostAction(expectedSessionEpoch),
      clearLocalSession: (notice, expectedSessionEpoch) =>
        coordinator.clearLocalSession(notice, true, expectedSessionEpoch),
      clearSessionNotice: () => coordinator.clearSessionNotice(),
    }),
    [coordinator, state],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
