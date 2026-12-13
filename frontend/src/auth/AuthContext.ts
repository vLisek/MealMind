import { createContext } from 'react';
import type {
  ApiResult,
  AuthUser,
  AuthUserPayload,
  LoginAuthenticatedPayload,
  LoginPayload,
  LoginRequest,
  SecondFactorInput,
} from '../types/api';
import type {
  AuthStatus,
  LogoutOutcome,
  SessionNotice,
  TwoFactorChallengeState,
} from './authCoordinator';

export interface AuthContextValue {
  status: AuthStatus;
  sessionEpoch: number;
  suspendedFromEpoch: number | null;
  user: AuthUser | null;
  sessionExpiresAt: string | null;
  twoFactorChallenge: TwoFactorChallengeState | null;
  sessionNotice: SessionNotice | null;
  isInitializing: boolean;
  isAuthenticated: boolean;
  isAdmin: boolean;
  login: (payload: LoginRequest, redirectTo?: string) => Promise<ApiResult<LoginPayload>>;
  verifyTwoFactor: (input: SecondFactorInput) => Promise<ApiResult<LoginAuthenticatedPayload>>;
  cancelTwoFactorChallenge: () => void;
  logout: () => Promise<LogoutOutcome>;
  refreshUser: () => Promise<ApiResult<AuthUserPayload>>;
  suspendSessionForPostAction: (expectedSessionEpoch?: number) => number | null;
  clearLocalSession: (notice?: SessionNotice | null, expectedSessionEpoch?: number) => void;
  clearSessionNotice: () => void;
}

export const AuthContext = createContext<AuthContextValue | null>(null);
