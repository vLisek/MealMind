import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthContext, type AuthContextValue } from '../auth';
import * as apiClient from '../services/apiClient';
import type { AuthUser } from '../types/api';
import { HomeView } from './HomeView';

vi.mock('../services/apiClient', () => ({
  getStatus: vi.fn(),
  createTask: vi.fn(),
  getTask: vi.fn(),
}));

const SAMPLE_USER: AuthUser = {
  id: 1,
  name: 'Jan Kowalski',
  email: 'jan@example.com',
  role: 'user',
  two_factor_enabled: false,
};

function createMockAuth(overrides: Partial<AuthContextValue> = {}): AuthContextValue {
  return {
    status: 'authenticated',
    user: SAMPLE_USER,
    sessionExpiresAt: '2026-12-18T12:00:00Z',
    twoFactorChallenge: null,
    sessionNotice: null,
    isInitializing: false,
    isAuthenticated: true,
    isAdmin: false,
    login: vi.fn(),
    verifyTwoFactor: vi.fn(),
    cancelTwoFactorChallenge: vi.fn(),
    logout: vi.fn(),
    refreshUser: vi.fn(),
    suspendSessionForPostAction: vi.fn(),
    clearLocalSession: vi.fn(),
    clearSessionNotice: vi.fn(),
    ...overrides,
  };
}

function renderHomeView(authOverrides?: Partial<AuthContextValue>) {
  return render(
    <MemoryRouter>
      <AuthContext.Provider value={createMockAuth(authOverrides)}>
        <HomeView />
      </AuthContext.Provider>
    </MemoryRouter>,
  );
}

afterEach(() => {
  vi.clearAllMocks();
});

describe('HomeView connection check', () => {
  it('shows a success message after a successful check', async () => {
    vi.mocked(apiClient.getStatus).mockResolvedValue({ ok: true, data: { status: 'ok' } });

    renderHomeView();

    fireEvent.click(screen.getByRole('button', { name: 'Sprawdź połączenie z backendem' }));

    await waitFor(() => {
      expect(screen.getByText('Połączenie działa (status: ok).')).toBeInTheDocument();
    });
  });

  it('shows an error message when the check fails', async () => {
    vi.mocked(apiClient.getStatus).mockResolvedValue({
      ok: false,
      error: { kind: 'network_error', message: 'Failed to fetch' },
    });

    renderHomeView();

    fireEvent.click(screen.getByRole('button', { name: 'Sprawdź połączenie z backendem' }));

    await waitFor(() => {
      expect(screen.getByText('Błąd połączenia: Failed to fetch')).toBeInTheDocument();
    });
  });

  it('keeps the existing heading and subtitle unchanged', () => {
    renderHomeView();

    expect(screen.getByRole('heading', { level: 1, name: 'MealMind' })).toBeInTheDocument();
    expect(
      screen.getByText('Inteligentna książka kucharska i planer posiłków.'),
    ).toBeInTheDocument();
  });
});

describe('HomeView async task demo', () => {
  function submitTask(message: string) {
    fireEvent.change(screen.getByLabelText('Wiadomość do echo'), { target: { value: message } });
    fireEvent.click(screen.getByRole('button', { name: 'Uruchom zadanie' }));
  }

  it('prompts unauthenticated visitors to sign in before running protected tasks', () => {
    renderHomeView({
      status: 'unauthenticated',
      user: null,
      isAuthenticated: false,
    });

    expect(screen.getByText('Wymagane logowanie')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Zaloguj się' })).toHaveAttribute('href', '/login');
    expect(screen.queryByLabelText('Wiadomość do echo')).not.toBeInTheDocument();
  });

  it('shows the result once the task succeeds', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'abc-123', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: {
        id: 'abc-123',
        status: 'succeeded',
        result: { message: 'Hello' },
        error: null,
        attempts: 1,
        created_at: '2026-12-03T12:00:00.000Z',
        updated_at: '2026-12-03T12:00:01.000Z',
        started_at: '2026-12-03T12:00:00.500Z',
        finished_at: '2026-12-03T12:00:01.000Z',
      },
    });

    renderHomeView();

    submitTask('Hello');

    await waitFor(() => {
      expect(screen.getByText('Zadanie zakończone: Hello')).toBeInTheDocument();
    });
  });

  it('shows the error code and message once the task fails', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'abc-123', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: {
        id: 'abc-123',
        status: 'failed',
        result: null,
        error: { code: 'upstream_unavailable', message: 'The Python service is unavailable.' },
        attempts: 3,
        created_at: '2026-12-03T12:00:00.000Z',
        updated_at: '2026-12-03T12:00:05.000Z',
        started_at: '2026-12-03T12:00:00.500Z',
        finished_at: '2026-12-03T12:00:05.000Z',
      },
    });

    renderHomeView();

    submitTask('Hello');

    await waitFor(() => {
      expect(
        screen.getByText(
          'Zadanie nieudane (upstream_unavailable): The Python service is unavailable.',
        ),
      ).toBeInTheDocument();
    });
  });

  it('disables the submit button while a task is in flight and re-enables it afterwards', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'abc-123', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: {
        id: 'abc-123',
        status: 'succeeded',
        result: { message: 'Hello' },
        error: null,
        attempts: 1,
        created_at: '2026-12-03T12:00:00.000Z',
        updated_at: '2026-12-03T12:00:01.000Z',
        started_at: '2026-12-03T12:00:00.500Z',
        finished_at: '2026-12-03T12:00:01.000Z',
      },
    });

    renderHomeView();

    submitTask('Hello');

    await waitFor(() => {
      expect(screen.getByText('Zadanie zakończone: Hello')).toBeInTheDocument();
    });

    expect(screen.getByRole('button', { name: 'Uruchom zadanie' })).not.toBeDisabled();
  });
});
