import { StrictMode } from 'react';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthProvider, RequireGuest } from '../auth';
import { resetApiAuth } from '../services/apiClient';
import { ThemeProvider } from '../theme/ThemeProvider';
import { ForgotPasswordView } from './ForgotPasswordView';
import { LoginView } from './LoginView';
import { ResetPasswordView } from './ResetPasswordView';

const VALID_TOKEN = '0123456789abcdef'.repeat(4);

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  });
}

function LocationHashSpy() {
  const location = useLocation();
  return <span data-testid="current-hash">{location.hash || 'empty'}</span>;
}

function renderResetApp(initialEntries: string[], strict = false) {
  const tree = (
    <ThemeProvider>
      <AuthProvider>
        <MemoryRouter initialEntries={initialEntries}>
          <LocationHashSpy />
          <Routes>
            <Route element={<RequireGuest />}>
              <Route path="/login" element={<LoginView />} />
              <Route path="/forgot-password" element={<ForgotPasswordView />} />
            </Route>
            <Route path="/reset-password" element={<ResetPasswordView />} />
          </Routes>
        </MemoryRouter>
      </AuthProvider>
    </ThemeProvider>
  );

  return render(strict ? <StrictMode>{tree}</StrictMode> : tree);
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
  window.localStorage.clear();
  window.sessionStorage.clear();
});

describe('ForgotPasswordView', () => {
  it('validates email locally and shows a neutral confirmation after HTTP 200', async () => {
    const fetchMock = mockGuestBootstrap().mockResolvedValueOnce(
      jsonResponse({ data: { success: true } }),
    );

    renderResetApp(['/forgot-password']);

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Odzyskiwanie hasła' }),
      ).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), { target: { value: 'invalid' } });
    fireEvent.click(screen.getByRole('button', { name: 'Wyślij instrukcję resetowania' }));

    expect(
      screen.getByText('Podaj poprawny adres e-mail (znaki ASCII, np. jan@example.com).'),
    ).toBeInTheDocument();
    expect(fetchMock).toHaveBeenCalledTimes(1);

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: '  Jan@Example.com  ' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Wyślij instrukcję resetowania' }));

    await waitFor(() => {
      expect(screen.getByText('Żądanie zostało przyjęte')).toBeInTheDocument();
    });

    const [, init] = fetchMock.mock.calls[1] as [string, RequestInit];
    expect(JSON.parse(String(init.body))).toEqual({ email: 'jan@example.com' });
  });

  it('displays Retry-After message on HTTP 429', async () => {
    mockGuestBootstrap().mockResolvedValueOnce(
      jsonResponse({ error: { code: 'too_many_requests', message: 'Rate limited' } }, 429, {
        'Retry-After': '120',
      }),
    );

    renderResetApp(['/forgot-password']);

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Odzyskiwanie hasła' }),
      ).toBeInTheDocument();
    });

    fireEvent.change(screen.getByLabelText(/Adres e-mail/), {
      target: { value: 'jan@example.com' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Wyślij instrukcję resetowania' }));

    await waitFor(() => {
      expect(
        screen.getByText('Przekroczono limit żądań. Spróbuj ponownie za 2 min.'),
      ).toBeInTheDocument();
    });
  });
});

describe('ResetPasswordView', () => {
  it('reads token and email from URL hash, strips fragment immediately (also under StrictMode) and resets password', async () => {
    const fetchMock = mockGuestBootstrap().mockResolvedValueOnce(
      jsonResponse({ data: { success: true } }),
    );

    renderResetApp([`/reset-password#token=${VALID_TOKEN}&email=Jan%40Example.com`], true);

    await waitFor(() => {
      expect(screen.getByTestId('current-hash')).toHaveTextContent('empty');
    });

    expect(screen.getByText('jan@example.com')).toBeInTheDocument();
    expect(window.localStorage.length).toBe(0);
    expect(window.sessionStorage.length).toBe(0);

    const newPassword = '  very secure new password 123  ';
    fireEvent.change(screen.getByLabelText(/^Nowe hasło/), { target: { value: newPassword } });
    fireEvent.change(screen.getByLabelText(/Powtórz nowe hasło/), {
      target: { value: newPassword },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Ustaw nowe hasło' }));

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });

    expect(
      screen.getByText(
        'Hasło zostało zmienione, a wszystkie wcześniejsze sesje unieważniono. Zaloguj się nowym hasłem.',
      ),
    ).toBeInTheDocument();
    expect(screen.getByLabelText(/Adres e-mail/)).toHaveValue('jan@example.com');

    const resetCall = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/auth/reset-password'),
    );
    expect(resetCall).toBeDefined();
    expect(JSON.parse(String((resetCall as [string, RequestInit])[1].body))).toEqual({
      email: 'jan@example.com',
      token: VALID_TOKEN,
      password: newPassword,
      password_confirmation: newPassword,
    });
  });

  it('handles missing or malformed reset links and strips invalid fragments', async () => {
    mockGuestBootstrap();

    const { unmount } = renderResetApp(['/reset-password']);
    expect(screen.getByText('Nieprawidłowy lub niepełny odnośnik')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Poproś o nowy odnośnik' })).toHaveAttribute(
      'href',
      '/forgot-password',
    );
    unmount();

    mockGuestBootstrap();
    renderResetApp(['/reset-password#token=short-invalid&email=jan%40example.com']);

    await waitFor(() => {
      expect(screen.getByTestId('current-hash')).toHaveTextContent('empty');
    });
    expect(screen.getByText('Nieprawidłowy lub niepełny odnośnik')).toBeInTheDocument();
  });

  it('handles 422 invalid_reset_token by guiding the user to request a new link', async () => {
    mockGuestBootstrap().mockResolvedValueOnce(
      jsonResponse(
        { error: { code: 'invalid_reset_token', message: 'Token expired or used.' } },
        422,
      ),
    );

    renderResetApp([`/reset-password#token=${VALID_TOKEN}&email=jan%40example.com`]);

    await waitFor(() => {
      expect(screen.getByTestId('current-hash')).toHaveTextContent('empty');
    });

    fireEvent.change(screen.getByLabelText(/^Nowe hasło/), {
      target: { value: 'brand-new-secure-password' },
    });
    fireEvent.change(screen.getByLabelText(/Powtórz nowe hasło/), {
      target: { value: 'brand-new-secure-password' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Ustaw nowe hasło' }));

    await waitFor(() => {
      expect(
        screen.getByText(
          'Odnośnik do resetowania hasła jest nieprawidłowy, wygasł lub został już wykorzystany. Poproś o nowy odnośnik.',
        ),
      ).toBeInTheDocument();
    });

    expect(screen.getByRole('link', { name: 'Poproś o nowy odnośnik' })).toHaveAttribute(
      'href',
      '/forgot-password',
    );
  });
});
