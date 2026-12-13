import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  AUTH_BROADCAST_CHANNEL,
  AuthProvider,
  RequireAuth,
  RequireGuest,
  createAuthCoordinator,
} from '../auth';
import { ProtectedLayout, PublicLayout } from '../layouts';
import { resetApiAuth } from '../services/apiClient';
import { ThemeProvider } from '../theme/ThemeProvider';
import type { AuthUser } from '../types/api';
import { LoginView } from './LoginView';
import { TwoFactorSettingsView } from './TwoFactorSettingsView';

const USER_WITHOUT_2FA: AuthUser = {
  id: 3,
  name: 'Marek Zieliński',
  email: 'marek@example.com',
  role: 'user',
  two_factor_enabled: false,
};

const USER_WITH_2FA: AuthUser = {
  ...USER_WITHOUT_2FA,
  two_factor_enabled: true,
};

const SAMPLE_RECOVERY_CODES = [
  'AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
  'BBBBB-BBBBB-BBBBB-BBBBB-BBBBBB',
  'CCCCC-CCCCC-CCCCC-CCCCC-CCCCCC',
  'DDDDD-DDDDD-DDDDD-DDDDD-DDDDDD',
  'EEEEE-EEEEE-EEEEE-EEEEE-EEEEEE',
  'FFFFF-FFFFF-FFFFF-FFFFF-FFFFFF',
  'GGGGG-GGGGG-GGGGG-GGGGG-GGGGGG',
  'HHHHH-HHHHH-HHHHH-HHHHH-HHHHHH',
  'IIIII-IIIII-IIIII-IIIII-IIIIII',
  'JJJJJ-JJJJJ-JJJJJ-JJJJJ-JJJJJJ',
];

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  });
}

function mockAuthenticatedBootstrap(user: AuthUser) {
  return vi
    .spyOn(globalThis, 'fetch')
    .mockResolvedValueOnce(
      jsonResponse({
        data: {
          access_token: 'active-jwt',
          token_type: 'Bearer',
          expires_in: 900,
          session_expires_at: '2026-12-18T12:00:00Z',
        },
      }),
    )
    .mockResolvedValueOnce(jsonResponse({ data: { user } }));
}

function renderTwoFactorApp() {
  return render(
    <ThemeProvider>
      <AuthProvider>
        <MemoryRouter initialEntries={['/security/2fa']}>
          <Routes>
            <Route element={<PublicLayout contentWidth="narrow" />}>
              <Route element={<RequireGuest />}>
                <Route path="/login" element={<LoginView />} />
              </Route>
            </Route>
            <Route element={<ProtectedLayout />}>
              <Route element={<RequireAuth />}>
                <Route path="/security/2fa" element={<TwoFactorSettingsView />} />
              </Route>
            </Route>
          </Routes>
        </MemoryRouter>
      </AuthProvider>
    </ThemeProvider>,
  );
}

const originalBroadcastChannel = globalThis.BroadcastChannel;

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
  window.localStorage.clear();
  window.sessionStorage.clear();
  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: originalBroadcastChannel,
  });
});

describe('TwoFactorSettingsView', () => {
  it('completes TOTP setup with local SVG QR, shows all 10 recovery codes before logout, and redirects after confirmation', async () => {
    const fetchMock = mockAuthenticatedBootstrap(USER_WITHOUT_2FA)
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            otpauth_uri:
              'otpauth://totp/MealMind%3Amarek%40example.com?issuer=MealMind&secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            expires_at: new Date(Date.now() + 10 * 60 * 1000).toISOString(),
          },
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            recovery_codes: SAMPLE_RECOVERY_CODES,
          },
        }),
      );

    renderTwoFactorApp();

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Uwierzytelnianie dwuskładnikowe (TOTP)' }),
      ).toBeInTheDocument();
    });

    expect(screen.getByText('Nieaktywne')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText(/Aktualne hasło/), {
      target: { value: 'current-secret-password' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Rozpocznij konfigurację TOTP' }));

    await waitFor(() => {
      expect(screen.getByTestId('totp-secret')).toBeInTheDocument();
    });

    // Local SVG QR code rendered in DOM without any external requests or storage persistence
    expect(
      screen.getByTitle('Kod QR do konfiguracji aplikacji uwierzytelniającej'),
    ).toBeInTheDocument();
    expect(window.localStorage.length).toBe(0);
    expect(window.sessionStorage.length).toBe(0);

    // Confirm with a 6-digit code starting with zero
    fireEvent.change(screen.getByLabelText(/Kod potwierdzający z aplikacji/), {
      target: { value: '045678' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Aktywuj TOTP' }));

    await waitFor(() => {
      expect(
        screen.getByText('TOTP zostało aktywowane — zapisz kody odzyskiwania'),
      ).toBeInTheDocument();
    });

    const codesList = screen.getByRole('list', { name: 'Jednorazowe kody odzyskiwania' });
    expect(within(codesList).getAllByRole('listitem')).toHaveLength(10);
    expect(screen.getByText('AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA')).toBeInTheDocument();

    // Must require confirmation checkbox before redirecting to /login
    fireEvent.click(screen.getByRole('button', { name: 'Przejdź do ponownego logowania' }));
    expect(
      screen.getByText('Potwierdź zapisanie kodów odzyskiwania przed kontynuowaniem.'),
    ).toBeInTheDocument();

    fireEvent.click(
      screen.getByLabelText(/Zapisałem wszystkie 10 kodów odzyskiwania w bezpiecznym miejscu/),
    );
    fireEvent.click(screen.getByRole('button', { name: 'Przejdź do ponownego logowania' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });
    expect(screen.getByLabelText(/Adres e-mail/)).toHaveValue('marek@example.com');

    // Verify confirm sent code as string with leading zero preserved
    const confirmCall = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/auth/2fa/confirm'),
    );
    expect(JSON.parse(String((confirmCall as [string, RequestInit])[1].body))).toEqual({
      code: '045678',
    });
  });

  it('regenerates recovery codes without ending the active session', async () => {
    const fetchMock = mockAuthenticatedBootstrap(USER_WITH_2FA).mockResolvedValueOnce(
      jsonResponse({
        data: {
          recovery_codes: SAMPLE_RECOVERY_CODES,
        },
      }),
    );

    renderTwoFactorApp();

    await waitFor(() => {
      expect(screen.getByText('Aktywne')).toBeInTheDocument();
    });

    const regenerateCard = screen
      .getByRole('heading', { name: 'Ponowne wygenerowanie kodów odzyskiwania' })
      .closest('section')!;

    fireEvent.change(within(regenerateCard).getByLabelText(/Aktualne hasło/), {
      target: { value: 'current-secret-password' },
    });
    fireEvent.change(within(regenerateCard).getByLabelText(/Kod z aplikacji/), {
      target: { value: '123456' },
    });
    fireEvent.click(within(regenerateCard).getByRole('button', { name: 'Wygeneruj nowe kody' }));

    await waitFor(() => {
      expect(screen.getByText('Nowe kody odzyskiwania')).toBeInTheDocument();
    });

    const regenCall = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/auth/2fa/recovery-codes'),
    );
    expect(JSON.parse(String((regenCall as [string, RequestInit])[1].body))).toEqual({
      current_password: 'current-secret-password',
      code: '123456',
    });

    fireEvent.click(
      screen.getByLabelText(/Zapisałem wszystkie 10 kodów odzyskiwania w bezpiecznym miejscu/),
    );
    fireEvent.click(screen.getByRole('button', { name: 'Zamknij listę kodów' }));

    // Remains authenticated on the security page
    expect(
      screen.getByRole('heading', { name: 'Ponowne wygenerowanie kodów odzyskiwania' }),
    ).toBeInTheDocument();
  });

  it('requires confirmation before disabling TOTP with DELETE JSON body and redirects to login', async () => {
    const fetchMock = mockAuthenticatedBootstrap(USER_WITH_2FA).mockResolvedValueOnce(
      jsonResponse({ data: { success: true } }),
    );

    renderTwoFactorApp();

    await waitFor(() => {
      expect(screen.getByText('Aktywne')).toBeInTheDocument();
    });

    const disableCard = screen
      .getByRole('heading', { name: 'Wyłączenie uwierzytelniania dwuskładnikowego' })
      .closest('section')!;

    fireEvent.change(within(disableCard).getByLabelText(/Aktualne hasło/), {
      target: { value: 'current-secret-password' },
    });
    fireEvent.click(within(disableCard).getByRole('button', { name: 'Użyj kodu odzyskiwania' }));
    fireEvent.change(within(disableCard).getByLabelText(/Kod odzyskiwania/), {
      target: { value: 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA' },
    });

    // Submitting without confirmation checkbox fails locally
    fireEvent.click(within(disableCard).getByRole('button', { name: 'Wyłącz TOTP' }));
    expect(
      within(disableCard).getByText('Zaznacz potwierdzenie, aby wyłączyć TOTP.'),
    ).toBeInTheDocument();

    fireEvent.click(
      within(disableCard).getByLabelText(
        /Potwierdzam wyłączenie uwierzytelniania dwuskładnikowego/,
      ),
    );
    fireEvent.click(within(disableCard).getByRole('button', { name: 'Wyłącz TOTP' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });
    expect(
      screen.getByText(
        'Uwierzytelnianie dwuskładnikowe zostało wyłączone, a wszystkie aktywne sesje unieważniono. Zaloguj się ponownie.',
      ),
    ).toBeInTheDocument();

    const deleteCall = fetchMock.mock.calls.find(
      ([url, init]) =>
        String(url).endsWith('/auth/2fa') && (init as RequestInit).method === 'DELETE',
    );
    expect(deleteCall).toBeDefined();
    expect(JSON.parse(String((deleteCall as [string, RequestInit])[1].body))).toEqual({
      current_password: 'current-secret-password',
      recovery_code: 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
    });
  });

  it('handles wrong current password on setup with Polish feedback', async () => {
    mockAuthenticatedBootstrap(USER_WITHOUT_2FA).mockResolvedValueOnce(
      jsonResponse({ error: { code: 'invalid_credentials', message: 'Wrong password.' } }, 401),
    );

    renderTwoFactorApp();

    await waitFor(() => {
      expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Aktualne hasło/), { target: { value: 'wrong-pass' } });
    fireEvent.click(screen.getByRole('button', { name: 'Rozpocznij konfigurację TOTP' }));

    await waitFor(() => {
      expect(screen.getByText('Podane aktualne hasło jest nieprawidłowe.')).toBeInTheDocument();
    });
  });
});

const SECOND_USER_WITHOUT_2FA: AuthUser = {
  id: 99,
  name: 'Ewa Kowalczyk',
  email: 'ewa@example.com',
  role: 'user',
  two_factor_enabled: false,
};

function makeJwtWithSid(sid: string, sub: number): string {
  const encodeBase64Url = (obj: Record<string, unknown>) =>
    btoa(JSON.stringify(obj)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

  return `${encodeBase64Url({ alg: 'HS256', typ: 'JWT' })}.${encodeBase64Url({ sub, sid })}.sig`;
}

function createDeferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((res) => {
    resolve = res;
  });
  return { promise, resolve };
}

class AsyncTotpBroadcastChannel {
  static instances = new Map<string, Set<AsyncTotpBroadcastChannel>>();
  static queue: Array<() => void> = [];

  readonly name: string;
  private readonly listeners = new Set<(event: MessageEvent) => void>();

  constructor(name: string) {
    this.name = name;
    const group = AsyncTotpBroadcastChannel.instances.get(name) ?? new Set();
    group.add(this);
    AsyncTotpBroadcastChannel.instances.set(name, group);
  }

  addEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.add(listener);
  }

  removeEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.delete(listener);
  }

  postMessage(data: unknown) {
    const group = AsyncTotpBroadcastChannel.instances.get(this.name);
    if (!group) {
      return;
    }

    const targets = Array.from(group).filter((peer) => peer !== this);
    AsyncTotpBroadcastChannel.queue.push(() => {
      targets.forEach((peer) => {
        const event = new MessageEvent('message', { data });
        peer.listeners.forEach((listener) => listener(event));
      });
    });
  }

  static flushAll() {
    while (AsyncTotpBroadcastChannel.queue.length > 0) {
      const next = AsyncTotpBroadcastChannel.queue.shift();
      next?.();
    }
  }

  close() {
    AsyncTotpBroadcastChannel.instances.get(this.name)?.delete(this);
    this.listeners.clear();
  }
}

function installAsyncTotpChannel() {
  AsyncTotpBroadcastChannel.instances.clear();
  AsyncTotpBroadcastChannel.queue = [];
  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: AsyncTotpBroadcastChannel,
  });
}

function broadcastSessionSwitch(user: AuthUser, sessionId: string) {
  const peer = new AsyncTotpBroadcastChannel(AUTH_BROADCAST_CHANNEL);
  peer.postMessage({
    type: 'session_established',
    tabId: 'other-tab',
    sessionId,
    accessToken: makeJwtWithSid(sessionId, user.id),
    sessionExpiresAt: '2026-12-18T14:00:00Z',
    user,
    emittedAt: Date.now() + 1_000,
  });
  act(() => {
    AsyncTotpBroadcastChannel.flushAll();
  });
}

function renderTwoFactorAppWithCoordinator(coordinator = createAuthCoordinator()) {
  const utils = render(
    <ThemeProvider>
      <AuthProvider coordinator={coordinator}>
        <MemoryRouter initialEntries={['/security/2fa']}>
          <Routes>
            <Route element={<PublicLayout contentWidth="narrow" />}>
              <Route element={<RequireGuest />}>
                <Route path="/login" element={<LoginView />} />
              </Route>
            </Route>
            <Route element={<ProtectedLayout />}>
              <Route element={<RequireAuth />}>
                <Route path="/security/2fa" element={<TwoFactorSettingsView />} />
              </Route>
            </Route>
          </Routes>
        </MemoryRouter>
      </AuthProvider>
    </ThemeProvider>,
  );

  return { ...utils, coordinator };
}

describe('TwoFactorSettingsView session isolation regressions', () => {
  it('clears TOTP secret, QR code and form inputs immediately when the session switches in another tab', async () => {
    installAsyncTotpChannel();

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: makeJwtWithSid('sess-marek-1', USER_WITHOUT_2FA.id),
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_WITHOUT_2FA } }))
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            otpauth_uri:
              'otpauth://totp/MealMind%3Amarek%40example.com?issuer=MealMind&secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            expires_at: new Date(Date.now() + 10 * 60 * 1000).toISOString(),
          },
        }),
      );

    renderTwoFactorAppWithCoordinator();

    await waitFor(() => {
      expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Aktualne hasło/), {
      target: { value: 'marek-secret-password' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Rozpocznij konfigurację TOTP' }));

    await waitFor(() => {
      expect(screen.getByTestId('totp-secret')).toBeInTheDocument();
    });
    expect(
      screen.getByTitle('Kod QR do konfiguracji aplikacji uwierzytelniającej'),
    ).toBeInTheDocument();

    // Another tab switches session to Ewa while TwoFactorSettingsView stays mounted
    broadcastSessionSwitch(SECOND_USER_WITHOUT_2FA, 'sess-ewa-1');

    expect(screen.queryByTestId('totp-secret')).not.toBeInTheDocument();
    expect(
      screen.queryByTitle('Kod QR do konfiguracji aplikacji uwierzytelniającej'),
    ).not.toBeInTheDocument();
    expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
    expect(screen.getByLabelText(/Aktualne hasło/)).toHaveValue('');
  });

  it('clears regenerated recovery codes and reauth form state when the session changes', async () => {
    installAsyncTotpChannel();

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: makeJwtWithSid('sess-marek-2fa', USER_WITH_2FA.id),
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_WITH_2FA } }))
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            recovery_codes: SAMPLE_RECOVERY_CODES,
          },
        }),
      );

    renderTwoFactorAppWithCoordinator();

    await waitFor(() => {
      expect(screen.getByText('Aktywne')).toBeInTheDocument();
    });

    const regenerateCard = screen
      .getByRole('heading', { name: 'Ponowne wygenerowanie kodów odzyskiwania' })
      .closest('section')!;

    fireEvent.change(within(regenerateCard).getByLabelText(/Aktualne hasło/), {
      target: { value: 'marek-secret-password' },
    });
    fireEvent.change(within(regenerateCard).getByLabelText(/Kod z aplikacji/), {
      target: { value: '123456' },
    });
    fireEvent.click(within(regenerateCard).getByRole('button', { name: 'Wygeneruj nowe kody' }));

    await waitFor(() => {
      expect(screen.getByText('AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA')).toBeInTheDocument();
    });

    // Same user re-logs into a brand new session in another tab
    broadcastSessionSwitch(USER_WITH_2FA, 'sess-marek-new');

    expect(screen.queryByText('AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA')).not.toBeInTheDocument();
    const freshRegenCard = screen
      .getByRole('heading', { name: 'Ponowne wygenerowanie kodów odzyskiwania' })
      .closest('section')!;
    expect(within(freshRegenCard).getByLabelText(/Aktualne hasło/)).toHaveValue('');
    expect(within(freshRegenCard).getByLabelText(/Kod z aplikacji/)).toHaveValue('');
  });

  it('ignores a delayed TOTP setup response if the session changed while the request was in flight', async () => {
    installAsyncTotpChannel();
    const delayedSetup = createDeferred<Response>();

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: makeJwtWithSid('sess-marek-inflight', USER_WITHOUT_2FA.id),
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_WITHOUT_2FA } }))
      .mockReturnValueOnce(delayedSetup.promise);

    renderTwoFactorAppWithCoordinator();

    await waitFor(() => {
      expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Aktualne hasło/), {
      target: { value: 'marek-secret-password' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Rozpocznij konfigurację TOTP' }));

    // Session switches to Ewa while POST /api/auth/2fa/setup is still pending
    broadcastSessionSwitch(SECOND_USER_WITHOUT_2FA, 'sess-ewa-2');

    // Now the delayed response for Marek arrives — it must NEVER render Marek's secret or QR
    await act(async () => {
      delayedSetup.resolve(
        jsonResponse({
          data: {
            secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            otpauth_uri:
              'otpauth://totp/MealMind%3Amarek%40example.com?issuer=MealMind&secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            expires_at: new Date(Date.now() + 10 * 60 * 1000).toISOString(),
          },
        }),
      );
      await Promise.resolve();
    });

    expect(screen.queryByTestId('totp-secret')).not.toBeInTheDocument();
    expect(
      screen.queryByTitle('Kod QR do konfiguracji aplikacji uwierzytelniającej'),
    ).not.toBeInTheDocument();
    expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
  });

  it('clears post-activation recovery codes on session switch without logging out the new user during cleanup', async () => {
    installAsyncTotpChannel();

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: makeJwtWithSid('sess-marek-activate', USER_WITHOUT_2FA.id),
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_WITHOUT_2FA } }))
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            otpauth_uri:
              'otpauth://totp/MealMind%3Amarek%40example.com?issuer=MealMind&secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            expires_at: new Date(Date.now() + 10 * 60 * 1000).toISOString(),
          },
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            recovery_codes: SAMPLE_RECOVERY_CODES,
          },
        }),
      );

    const { coordinator } = renderTwoFactorAppWithCoordinator();

    await waitFor(() => {
      expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Aktualne hasło/), {
      target: { value: 'marek-secret-password' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Rozpocznij konfigurację TOTP' }));

    await waitFor(() => {
      expect(screen.getByTestId('totp-secret')).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Kod potwierdzający z aplikacji/), {
      target: { value: '045678' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Aktywuj TOTP' }));

    // Recovery codes remain visible after activation while session is suspended
    await waitFor(() => {
      expect(
        screen.getByText('TOTP zostało aktywowane — zapisz kody odzyskiwania'),
      ).toBeInTheDocument();
    });
    expect(screen.getByText('AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA')).toBeInTheDocument();

    // Another tab logs in as Ewa while Marek's recovery codes are still on screen
    broadcastSessionSwitch(SECOND_USER_WITHOUT_2FA, 'sess-ewa-after-totp');

    // Marek's recovery codes are immediately wiped AND Ewa stays authenticated (cleanup did NOT log Ewa out)
    expect(screen.queryByText('AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA')).not.toBeInTheDocument();
    expect(
      screen.queryByText('TOTP zostało aktywowane — zapisz kody odzyskiwania'),
    ).not.toBeInTheDocument();
    expect(coordinator.getState().status).toBe('authenticated');
    expect(coordinator.getState().user?.email).toBe('ewa@example.com');
    expect(screen.getByText('Krok 1: Rozpocznij konfigurację TOTP')).toBeInTheDocument();
    expect(screen.queryByRole('heading', { level: 1, name: 'Logowanie' })).not.toBeInTheDocument();
  });
});
