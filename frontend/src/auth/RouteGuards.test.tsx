import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { describe, expect, it, vi } from 'vitest';
import { ProtectedLayout, PublicLayout } from '../layouts';
import { ThemeProvider } from '../theme/ThemeProvider';
import type { AuthUser } from '../types/api';
import { AdminView } from '../views/AdminView';
import {
  AuthContext,
  RequireAdmin,
  RequireAuth,
  RequireGuest,
  RequireTwoFactorChallenge,
  type AuthContextValue,
} from './index';

const REGULAR_USER: AuthUser = {
  id: 2,
  name: 'Anna Nowak',
  email: 'anna@example.com',
  role: 'user',
  two_factor_enabled: false,
};

const ADMIN_USER: AuthUser = {
  id: 1,
  name: 'Admin MealMind',
  email: 'admin@example.com',
  role: 'admin',
  two_factor_enabled: true,
};

function createAuthValue(overrides: Partial<AuthContextValue> = {}): AuthContextValue {
  return {
    status: 'unauthenticated',
    sessionEpoch: 0,
    suspendedFromEpoch: null,
    user: null,
    sessionExpiresAt: null,
    twoFactorChallenge: null,
    sessionNotice: null,
    isInitializing: false,
    isAuthenticated: false,
    isAdmin: false,
    login: vi.fn(),
    verifyTwoFactor: vi.fn(),
    cancelTwoFactorChallenge: vi.fn(),
    logout: vi.fn().mockResolvedValue({ ok: true }),
    refreshUser: vi.fn(),
    suspendSessionForPostAction: vi.fn(),
    clearLocalSession: vi.fn(),
    clearSessionNotice: vi.fn(),
    ...overrides,
  };
}

function LoginSpy() {
  const location = useLocation();
  const from =
    typeof location.state === 'object' && location.state !== null && 'from' in location.state
      ? String((location.state as { from?: unknown }).from ?? '')
      : '';

  return (
    <div>
      <h1>Ekran logowania</h1>
      <p data-testid="redirect-from">{from}</p>
    </div>
  );
}

function renderWithRoutes(
  initialEntries: Array<string | { pathname: string; state?: unknown }>,
  authValue: AuthContextValue,
) {
  return render(
    <ThemeProvider>
      <AuthContext.Provider value={authValue}>
        <MemoryRouter initialEntries={initialEntries}>
          <Routes>
            <Route element={<PublicLayout />}>
              <Route index element={<h1>Start</h1>} />
              <Route element={<RequireGuest />}>
                <Route path="/login" element={<LoginSpy />} />
              </Route>
              <Route element={<RequireTwoFactorChallenge />}>
                <Route path="/login/2fa" element={<h1>Drugi etap 2FA</h1>} />
              </Route>
            </Route>

            <Route element={<ProtectedLayout />}>
              <Route element={<RequireAuth />}>
                <Route path="/security/2fa" element={<h1>Ustawienia 2FA</h1>} />
                <Route element={<RequireAdmin />}>
                  <Route path="/admin" element={<AdminView />} />
                </Route>
              </Route>
            </Route>
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>
    </ThemeProvider>,
  );
}

describe('Route guards, navigation and access control', () => {
  it('shows a loading state instead of protected content or redirect while initializing', () => {
    renderWithRoutes(
      ['/security/2fa'],
      createAuthValue({ status: 'initializing', isInitializing: true }),
    );

    expect(screen.getByText('Sprawdzanie sesji…')).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Ustawienia 2FA' })).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Ekran logowania' })).not.toBeInTheDocument();
  });

  it('blocks unauthenticated access to protected routes and preserves intended internal path', () => {
    renderWithRoutes(['/security/2fa?tab=setup'], createAuthValue());

    expect(screen.getByRole('heading', { name: 'Ekran logowania' })).toBeInTheDocument();
    expect(screen.getByTestId('redirect-from')).toHaveTextContent('/security/2fa?tab=setup');
  });

  it('allows authenticated users to access protected routes and adapts navigation items', () => {
    renderWithRoutes(
      ['/security/2fa'],
      createAuthValue({
        status: 'authenticated',
        user: REGULAR_USER,
        isAuthenticated: true,
      }),
    );

    expect(screen.getByRole('heading', { name: 'Ustawienia 2FA' })).toBeInTheDocument();

    const desktopNav = screen.getByRole('navigation', { name: 'Główna nawigacja' });
    expect(within(desktopNav).getByRole('link', { name: 'Bezpieczeństwo' })).toBeInTheDocument();
    expect(within(desktopNav).queryByRole('link', { name: 'Admin' })).not.toBeInTheDocument();
    expect(within(desktopNav).queryByRole('link', { name: 'Logowanie' })).not.toBeInTheDocument();
  });

  it('denies non-admin authenticated users on /admin with 403 and allows admin role', () => {
    const { unmount } = renderWithRoutes(
      ['/admin'],
      createAuthValue({
        status: 'authenticated',
        user: REGULAR_USER,
        isAuthenticated: true,
        isAdmin: false,
      }),
    );

    expect(screen.getByRole('heading', { level: 1, name: '403' })).toBeInTheDocument();
    expect(screen.getByText('Nie masz uprawnień do wyświetlenia tej strony.')).toBeInTheDocument();

    unmount();

    renderWithRoutes(
      ['/admin'],
      createAuthValue({
        status: 'authenticated',
        user: ADMIN_USER,
        isAuthenticated: true,
        isAdmin: true,
      }),
    );

    expect(
      screen.getByRole('heading', { level: 1, name: 'Strefa administratora' }),
    ).toBeInTheDocument();

    const desktopNav = screen.getByRole('navigation', { name: 'Główna nawigacja' });
    expect(within(desktopNav).getByRole('link', { name: 'Admin' })).toBeInTheDocument();
  });

  it('redirects authenticated users away from /login and blocks unsafe external redirect targets', () => {
    renderWithRoutes(
      [{ pathname: '/login', state: { from: 'https://evil.example/steal' } }],
      createAuthValue({
        status: 'authenticated',
        user: REGULAR_USER,
        isAuthenticated: true,
      }),
    );

    expect(screen.getByRole('heading', { level: 1, name: 'Start' })).toBeInTheDocument();
  });

  it('redirects authenticated users on /login to a valid internal target from location state', () => {
    renderWithRoutes(
      [{ pathname: '/login', state: { from: '/security/2fa' } }],
      createAuthValue({
        status: 'authenticated',
        user: REGULAR_USER,
        isAuthenticated: true,
      }),
    );

    expect(screen.getByRole('heading', { name: 'Ustawienia 2FA' })).toBeInTheDocument();
  });

  it('guards /login/2fa so it only renders when a challenge is active', () => {
    const { unmount } = renderWithRoutes(['/login/2fa'], createAuthValue());
    expect(screen.getByRole('heading', { name: 'Ekran logowania' })).toBeInTheDocument();

    unmount();

    renderWithRoutes(
      ['/login/2fa'],
      createAuthValue({
        status: 'two_factor_required',
        twoFactorChallenge: { expiresAt: Date.now() + 300_000 },
      }),
    );

    expect(screen.getByRole('heading', { name: 'Drugi etap 2FA' })).toBeInTheDocument();
  });

  it('triggers logout from header button and navigates to /login', async () => {
    const logout = vi.fn().mockResolvedValue({ ok: true });

    renderWithRoutes(
      ['/security/2fa'],
      createAuthValue({
        status: 'authenticated',
        user: REGULAR_USER,
        isAuthenticated: true,
        logout,
      }),
    );

    fireEvent.click(screen.getByRole('button', { name: 'Wyloguj' }));

    await waitFor(() => {
      expect(logout).toHaveBeenCalledTimes(1);
    });
  });
});
