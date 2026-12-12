import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthProvider, RequireAuth, RequireGuest, RequireTwoFactorChallenge } from '../auth';
import { resetApiAuth } from '../services/apiClient';
import { ThemeProvider } from '../theme/ThemeProvider';
import type { AuthUser } from '../types/api';
import { LoginView } from './LoginView';
import { RegisterView } from './RegisterView';
import { TwoFactorVerifyView } from './TwoFactorVerifyView';

const SAMPLE_USER: AuthUser = {
  id: 5,
  name: 'Anna Nowak',
  email: 'anna@example.com',
  role: 'user',
  two_factor_enabled: false,
};

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  });
}

function createDeferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((res) => {
    resolve = res;
  });
  return { promise, resolve };
}

function renderAuthApp(initialEntries: Array<string | { pathname: string; state?: unknown }>) {
  return render(
    <ThemeProvider>
      <AuthProvider>
        <MemoryRouter initialEntries={initialEntries}>
          <Routes>
            <Route index element={<h1>Strona główna</h1>} />
            <Route element={<RequireGuest />}>
              <Route path="/login" element={<LoginView />} />
              <Route path="/register" element={<RegisterView />} />
            </Route>
            <Route element={<RequireTwoFactorChallenge />}>
              <Route path="/login/2fa" element={<TwoFactorVerifyView />} />
            </Route>
            <Route element={<RequireAuth />}>
              <Route path="/security/2fa" element={<h1>Panel 2FA</h1>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </AuthProvider>
    </ThemeProvider>,
  );
}

function mockGuestBootstrap() {
  return vi
    .spyOn(globalThis, 'fetch')
    .mockResolvedValueOnce(
      jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
    );
}

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
});

describe('RegisterView', () => {
  it('validates registration fields without trimming passwords and blocks invalid submission', async () => {
    const fetchMock = mockGuestBootstrap();

    renderAuthApp(['/register']);

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Rejestracja konta' }),
      ).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Imię lub nazwa/), { target: { value: '   ' } });
    fireEvent.change(screen.getByLabelText(/Adres e-mail/), { target: { value: 'zly-email' } });
    fireEvent.change(screen.getByLabelText(/^Hasło/), { target: { value: '               ' } });
    fireEvent.change(screen.getByLabelText(/Powtórz hasło/), { target: { value: 'inne' } });
    fireEvent.click(screen.getByRole('button', { name: 'Załóż konto' }));

    expect(screen.getByText('Podaj imię lub nazwę użytkownika.')).toBeInTheDocument();
    expect(
      screen.getByText('Podaj poprawny adres e-mail (znaki ASCII, np. jan@example.com).'),
    ).toBeInTheDocument();
    expect(
      screen.getByText('Hasło nie może składać się wyłącznie z białych znaków.'),
    ).toBeInTheDocument();
    expect(screen.getByText('Hasła muszą być identyczne.')).toBeInTheDocument();
    // Only the initial bootstrap refresh happened; register endpoint was not called.
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it('displays backend 422 field errors and 429 Retry-After messages in Polish', async () => {
    mockGuestBootstrap()
      .mockResolvedValueOnce(
        jsonResponse(
          {
            error: {
              code: 'validation_failed',
              message: 'Validation failed.',
              details: {
                email: ['The provided email address cannot be used.'],
              },
            },
          },
          422,
        ),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'too_many_requests', message: 'Too many requests.' } }, 429, {
          'Retry-After': '45',
        }),
      );

    renderAuthApp(['/register']);

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Rejestracja konta' }),
      ).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Imię lub nazwa/), { target: { value: 'Anna Nowak' } });
    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: 'anna@example.com' },
    });
    fireEvent.change(screen.getByLabelText(/^Hasło/), {
      target: { value: '  passphrase with spaces  ' },
    });
    fireEvent.change(screen.getByLabelText(/Powtórz hasło/), {
      target: { value: '  passphrase with spaces  ' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Załóż konto' }));

    await waitFor(() => {
      expect(screen.getByText('Podany adres e-mail nie może zostać użyty.')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: 'Załóż konto' }));

    await waitFor(() => {
      expect(
        screen.getByText('Przekroczono limit żądań. Spróbuj ponownie za 45 s.'),
      ).toBeInTheDocument();
    });
  });

  it('registers account preserving untrimmed password, prevents double submit and redirects to login', async () => {
    const registerDeferred = createDeferred<Response>();
    const fetchMock = mockGuestBootstrap().mockReturnValueOnce(registerDeferred.promise);

    renderAuthApp(['/register']);

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Rejestracja konta' }),
      ).toBeInTheDocument();
    });

    const untrimmedPassword = '  my secret password 123  ';
    fireEvent.change(screen.getByLabelText(/Imię lub nazwa/), { target: { value: 'Anna Nowak' } });
    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: '  ANNA@Example.com  ' },
    });
    fireEvent.change(screen.getByLabelText(/^Hasło/), { target: { value: untrimmedPassword } });
    fireEvent.change(screen.getByLabelText(/Powtórz hasło/), {
      target: { value: untrimmedPassword },
    });

    const submitButton = screen.getByRole('button', { name: 'Załóż konto' });
    fireEvent.click(submitButton);
    fireEvent.click(submitButton);

    expect(submitButton).toBeDisabled();
    expect(fetchMock).toHaveBeenCalledTimes(2);

    const [, init] = fetchMock.mock.calls[1] as [string, RequestInit];
    expect(JSON.parse(String(init.body))).toEqual({
      name: 'Anna Nowak',
      email: 'anna@example.com',
      password: untrimmedPassword,
      password_confirmation: untrimmedPassword,
    });

    registerDeferred.resolve(jsonResponse({ data: { user: SAMPLE_USER } }, 201));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });
    expect(
      screen.getByText(
        'Konto zostało utworzone. Zaloguj się, aby rozpocząć korzystanie z aplikacji.',
      ),
    ).toBeInTheDocument();
    expect(screen.getByLabelText(/Adres e-mail/)).toHaveValue('anna@example.com');
  });
});

describe('LoginView and TwoFactorVerifyView', () => {
  it('allows passwords shorter than 15 characters on login and shows localized 401 error', async () => {
    mockGuestBootstrap().mockResolvedValueOnce(
      jsonResponse({ error: { code: 'invalid_credentials', message: 'Bad credentials' } }, 401),
    );

    renderAuthApp(['/login']);

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: 'anna@example.com' },
    });
    fireEvent.change(screen.getByLabelText(/Hasło/), { target: { value: 'short' } });
    fireEvent.click(screen.getByRole('button', { name: 'Zaloguj się' }));

    await waitFor(() => {
      expect(screen.getByText('Nieprawidłowy adres e-mail lub hasło.')).toBeInTheDocument();
    });
  });

  it('redirects to the saved internal path after direct login', async () => {
    mockGuestBootstrap().mockResolvedValueOnce(
      jsonResponse({
        data: {
          two_factor_required: false,
          access_token: 'jwt-direct',
          token_type: 'Bearer',
          expires_in: 900,
          session_expires_at: '2026-12-18T12:00:00Z',
          user: SAMPLE_USER,
        },
      }),
    );

    renderAuthApp(['/security/2fa']);

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: 'anna@example.com' },
    });
    fireEvent.change(screen.getByLabelText(/Hasło/), { target: { value: 'existing-pass' } });
    fireEvent.click(screen.getByRole('button', { name: 'Zaloguj się' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Panel 2FA' })).toBeInTheDocument();
    });
  });

  it('completes two-factor login preserving leading zeros in TOTP code and supports recovery codes', async () => {
    const fetchMock = mockGuestBootstrap()
      // Login returns 2FA challenge
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: true,
            challenge_token: 'chal-secret-token',
            expires_in: 300,
          },
        }),
      )
      // First TOTP attempt fails with invalid_two_factor_code
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_two_factor_code', message: 'Invalid code' } }, 401),
      )
      // Second attempt with recovery code succeeds
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'jwt-2fa-ok',
            token_type: 'Bearer',
            expires_in: 900,
            user: { ...SAMPLE_USER, two_factor_enabled: true },
          },
        }),
      );

    renderAuthApp(['/security/2fa']);

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: 'anna@example.com' },
    });
    fireEvent.change(screen.getByLabelText(/Hasło/), { target: { value: 'existing-pass' } });
    fireEvent.click(screen.getByRole('button', { name: 'Zaloguj się' }));

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Weryfikacja dwuetapowa' }),
      ).toBeInTheDocument();
    });

    const totpInput = screen.getByLabelText(/Kod z aplikacji/);
    expect(totpInput).toHaveAttribute('inputmode', 'numeric');

    // Submit 6-digit code with leading zero
    fireEvent.change(totpInput, { target: { value: '012345' } });
    fireEvent.click(screen.getByRole('button', { name: 'Potwierdź i zaloguj się' }));

    await waitFor(() => {
      expect(
        screen.getByText(
          'Nieprawidłowy kod weryfikacyjny lub kod odzyskiwania. Jeśli właśnie aktywowałeś 2FA, poczekaj na kolejny kod.',
        ),
      ).toBeInTheDocument();
    });

    const [, totpInit] = fetchMock.mock.calls[2] as [string, RequestInit];
    expect(JSON.parse(String(totpInit.body))).toEqual({
      challenge_token: 'chal-secret-token',
      code: '012345',
    });

    // Switch to recovery code mode
    fireEvent.click(screen.getByRole('button', { name: 'Użyj kodu odzyskiwania' }));

    const recoveryInput = screen.getByLabelText(/Kod odzyskiwania/);
    expect(recoveryInput).toHaveAttribute('inputmode', 'text');

    fireEvent.change(recoveryInput, {
      target: { value: 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEEE' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Potwierdź i zaloguj się' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Panel 2FA' })).toBeInTheDocument();
    });

    const [, recoveryInit] = fetchMock.mock.calls[3] as [string, RequestInit];
    expect(JSON.parse(String(recoveryInit.body))).toEqual({
      challenge_token: 'chal-secret-token',
      recovery_code: 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEEE',
    });
  });

  it('returns to login with a Polish warning when the 2FA challenge expires', async () => {
    mockGuestBootstrap()
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: true,
            challenge_token: 'chal-expiring',
            expires_in: 300,
          },
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'challenge_expired', message: 'Expired' } }, 401),
      );

    renderAuthApp(['/login']);

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: 'anna@example.com' },
    });
    fireEvent.change(screen.getByLabelText(/Hasło/), { target: { value: 'existing-pass' } });
    fireEvent.click(screen.getByRole('button', { name: 'Zaloguj się' }));

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Weryfikacja dwuetapowa' }),
      ).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Kod z aplikacji/), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Potwierdź i zaloguj się' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });
    expect(
      screen.getByText(
        'Czas na wpisanie kodu weryfikacyjnego minął (5 minut). Zaloguj się ponownie od początku.',
      ),
    ).toBeInTheDocument();
  });
});
