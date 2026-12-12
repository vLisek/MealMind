import { Navigate, Outlet, useLocation } from 'react-router';
import { LoadingState } from '../components/ui';
import { ForbiddenView } from '../views/ForbiddenView';
import { buildRedirectTarget, sanitizeInternalRedirect } from './redirect';
import { useAuth } from './useAuth';

export interface AuthRedirectState {
  from?: string;
}

function readRedirectFromLocationState(state: unknown): string {
  if (typeof state === 'object' && state !== null && 'from' in state) {
    return sanitizeInternalRedirect((state as { from?: unknown }).from, '/');
  }

  return '/';
}

function SessionInitializingPlaceholder() {
  return (
    <LoadingState
      title="Sprawdzanie sesji…"
      description="Trwa weryfikacja stanu uwierzytelniania."
    />
  );
}

/**
 * Protects routes that require an authenticated user.
 * Renders a loading indicator during session bootstrap to avoid premature redirects.
 */
export function RequireAuth() {
  const { status } = useAuth();
  const location = useLocation();

  if (status === 'initializing') {
    return <SessionInitializingPlaceholder />;
  }

  if (status === 'two_factor_required') {
    return <Navigate to="/login/2fa" replace />;
  }

  if (status !== 'authenticated') {
    const redirectState: AuthRedirectState = {
      from: buildRedirectTarget(location),
    };
    return <Navigate to="/login" replace state={redirectState} />;
  }

  return <Outlet />;
}

/**
 * Restricts UI access to users with the `admin` role.
 * Backend Laravel Gates/Policies remain the authoritative security boundary.
 */
export function RequireAdmin() {
  const { status, isAdmin } = useAuth();
  const location = useLocation();

  if (status === 'initializing') {
    return <SessionInitializingPlaceholder />;
  }

  if (status === 'two_factor_required') {
    return <Navigate to="/login/2fa" replace />;
  }

  if (status !== 'authenticated') {
    const redirectState: AuthRedirectState = {
      from: buildRedirectTarget(location),
    };
    return <Navigate to="/login" replace state={redirectState} />;
  }

  if (!isAdmin) {
    return <ForbiddenView />;
  }

  return <Outlet />;
}

/**
 * Redirects already-authenticated users away from guest-only pages (login, register, forgot-password).
 */
export function RequireGuest() {
  const { status } = useAuth();
  const location = useLocation();

  if (status === 'initializing') {
    return <SessionInitializingPlaceholder />;
  }

  if (status === 'authenticated') {
    const destination = readRedirectFromLocationState(location.state);
    return <Navigate to={destination} replace />;
  }

  return <Outlet />;
}

/**
 * Guards the second-factor verification view so it is only shown with an active challenge.
 */
export function RequireTwoFactorChallenge() {
  const { status, twoFactorChallenge } = useAuth();

  if (status === 'initializing') {
    return <SessionInitializingPlaceholder />;
  }

  if (status === 'authenticated') {
    return <Navigate to="/" replace />;
  }

  if (status !== 'two_factor_required' || !twoFactorChallenge) {
    return <Navigate to="/login" replace />;
  }

  return <Outlet />;
}
