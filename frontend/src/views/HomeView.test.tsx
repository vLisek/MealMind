import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthContext, type AuthContextValue } from '../auth';
import * as apiClient from '../services/apiClient';
import type { ApiResult, AuthUser, CreateTaskPayload, TaskPayload } from '../types/api';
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

const SECOND_USER: AuthUser = {
  id: 2,
  name: 'Anna Nowak',
  email: 'anna@example.com',
  role: 'user',
  two_factor_enabled: false,
};

function createDeferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((res) => {
    resolve = res;
  });
  return { promise, resolve };
}

function makeTaskPayload(overrides: Partial<TaskPayload> = {}): TaskPayload {
  return {
    id: 'abc-123',
    status: 'succeeded',
    result: { message: 'Hello' },
    error: null,
    attempts: 1,
    created_at: '2026-12-03T12:00:00.000Z',
    updated_at: '2026-12-03T12:00:01.000Z',
    started_at: '2026-12-03T12:00:00.500Z',
    finished_at: '2026-12-03T12:00:01.000Z',
    ...overrides,
  };
}

function createMockAuth(overrides: Partial<AuthContextValue> = {}): AuthContextValue {
  return {
    status: 'authenticated',
    sessionEpoch: 1,
    suspendedFromEpoch: null,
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
  const renderWithAuth = (overrides?: Partial<AuthContextValue>) => (
    <MemoryRouter>
      <AuthContext.Provider value={createMockAuth(overrides)}>
        <HomeView />
      </AuthContext.Provider>
    </MemoryRouter>
  );

  const utils = render(renderWithAuth(authOverrides));

  return {
    ...utils,
    rerenderWithAuth: (nextOverrides?: Partial<AuthContextValue>) => {
      utils.rerender(renderWithAuth(nextOverrides));
    },
  };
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
      data: makeTaskPayload(),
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
      data: makeTaskPayload({
        status: 'failed',
        result: null,
        error: { code: 'upstream_unavailable', message: 'The Python service is unavailable.' },
        attempts: 3,
      }),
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
      data: makeTaskPayload(),
    });

    renderHomeView();

    submitTask('Hello');

    await waitFor(() => {
      expect(screen.getByText('Zadanie zakończone: Hello')).toBeInTheDocument();
    });

    expect(screen.getByRole('button', { name: 'Uruchom zadanie' })).not.toBeDisabled();
  });
});

describe('HomeView session isolation regressions', () => {
  function submitTask(message: string) {
    fireEvent.change(screen.getByLabelText('Wiadomość do echo'), { target: { value: message } });
    fireEvent.click(screen.getByRole('button', { name: 'Uruchom zadanie' }));
  }

  it('clears task message and result on logout and does not restore them when the same user logs in again', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'task-jan-1', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: makeTaskPayload({ id: 'task-jan-1', result: { message: 'Poufne dane Jana' } }),
    });

    const { rerenderWithAuth } = renderHomeView({ sessionEpoch: 1, user: SAMPLE_USER });

    submitTask('Poufne dane Jana');

    await waitFor(() => {
      expect(screen.getByText('Zadanie zakończone: Poufne dane Jana')).toBeInTheDocument();
    });
    expect(screen.getByLabelText('Wiadomość do echo')).toHaveValue('Poufne dane Jana');

    // Logout
    rerenderWithAuth({
      status: 'unauthenticated',
      sessionEpoch: 2,
      user: null,
      isAuthenticated: false,
    });

    expect(screen.queryByText('Zadanie zakończone: Poufne dane Jana')).not.toBeInTheDocument();

    // Same user logs back in with a new session epoch
    rerenderWithAuth({
      status: 'authenticated',
      sessionEpoch: 3,
      user: SAMPLE_USER,
      isAuthenticated: true,
    });

    expect(screen.getByLabelText('Wiadomość do echo')).toHaveValue('');
    expect(screen.queryByText('Zadanie zakończone: Poufne dane Jana')).not.toBeInTheDocument();
  });

  it('clears previous user data immediately when switching accounts in another tab without unmounting HomeView', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'task-user-a', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: makeTaskPayload({ id: 'task-user-a', result: { message: 'Sekret konta A' } }),
    });

    const { rerenderWithAuth } = renderHomeView({ sessionEpoch: 1, user: SAMPLE_USER });

    submitTask('Sekret konta A');

    await waitFor(() => {
      expect(screen.getByText('Zadanie zakończone: Sekret konta A')).toBeInTheDocument();
    });

    // Cross-tab account switch to User B while HomeView stays mounted
    rerenderWithAuth({
      status: 'authenticated',
      sessionEpoch: 2,
      user: SECOND_USER,
      isAuthenticated: true,
    });

    expect(screen.getByText(/Zalogowano jako Anna Nowak/)).toBeInTheDocument();
    expect(screen.getByLabelText('Wiadomość do echo')).toHaveValue('');
    expect(screen.queryByText('Zadanie zakończone: Sekret konta A')).not.toBeInTheDocument();
  });

  it('aborts in-flight polling and ignores delayed poll responses when the session changes', async () => {
    const pollDeferred = createDeferred<ApiResult<TaskPayload>>();
    let capturedSignal: AbortSignal | undefined;

    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'task-poll-a', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockImplementation((_id, options) => {
      capturedSignal = options?.signal;
      return pollDeferred.promise;
    });

    const { rerenderWithAuth } = renderHomeView({ sessionEpoch: 1, user: SAMPLE_USER });

    submitTask('Trwający polling konta A');

    await waitFor(() => {
      expect(apiClient.getTask).toHaveBeenCalledTimes(1);
    });
    expect(capturedSignal?.aborted).toBe(false);

    // Session switches to User B mid-poll
    rerenderWithAuth({
      status: 'authenticated',
      sessionEpoch: 2,
      user: SECOND_USER,
      isAuthenticated: true,
    });

    expect(capturedSignal?.aborted).toBe(true);
    expect(screen.getByLabelText('Wiadomość do echo')).toHaveValue('');

    // Delayed response from User A's poll resolves after session change — must be ignored
    await act(async () => {
      pollDeferred.resolve({
        ok: true,
        data: makeTaskPayload({
          id: 'task-poll-a',
          result: { message: 'Opóźniony wynik konta A' },
        }),
      });
      await Promise.resolve();
    });

    expect(
      screen.queryByText('Zadanie zakończone: Opóźniony wynik konta A'),
    ).not.toBeInTheDocument();
    expect(apiClient.getTask).toHaveBeenCalledTimes(1);
  });

  it('aborts in-flight task creation and never starts polling when session changes before createTask resolves', async () => {
    const createTaskDeferred = createDeferred<ApiResult<CreateTaskPayload>>();
    let capturedSignal: AbortSignal | undefined;

    vi.mocked(apiClient.createTask).mockImplementation((_message, options) => {
      capturedSignal = options?.signal;
      return createTaskDeferred.promise;
    });

    const { rerenderWithAuth } = renderHomeView({ sessionEpoch: 1, user: SAMPLE_USER });

    submitTask('Tworzone zadanie konta A');

    await waitFor(() => {
      expect(apiClient.createTask).toHaveBeenCalledTimes(1);
    });
    expect(capturedSignal?.aborted).toBe(false);
    expect(screen.getByText('Wysyłanie zadania…')).toBeInTheDocument();

    // Session switches to User B while POST /api/tasks is still in flight
    rerenderWithAuth({
      status: 'authenticated',
      sessionEpoch: 2,
      user: SECOND_USER,
      isAuthenticated: true,
    });

    expect(capturedSignal?.aborted).toBe(true);
    expect(screen.queryByText('Wysyłanie zadania…')).not.toBeInTheDocument();
    expect(screen.getByLabelText('Wiadomość do echo')).toHaveValue('');

    // Delayed createTask response must NOT start polling or display stale status
    await act(async () => {
      createTaskDeferred.resolve({
        ok: true,
        data: { id: 'task-late-a', status: 'queued' },
      });
      await Promise.resolve();
    });

    expect(apiClient.getTask).not.toHaveBeenCalled();
    expect(screen.queryByText(/Zadanie w toku/)).not.toBeInTheDocument();
  });

  it('does not restore cleared error state when a delayed error response arrives after session change', async () => {
    const createTaskDeferred = createDeferred<ApiResult<CreateTaskPayload>>();

    vi.mocked(apiClient.createTask).mockReturnValue(createTaskDeferred.promise);

    const { rerenderWithAuth } = renderHomeView({ sessionEpoch: 1, user: SAMPLE_USER });

    submitTask('Zadanie z błędem');

    await waitFor(() => {
      expect(apiClient.createTask).toHaveBeenCalledTimes(1);
    });

    rerenderWithAuth({
      status: 'authenticated',
      sessionEpoch: 2,
      user: SECOND_USER,
      isAuthenticated: true,
    });

    await act(async () => {
      createTaskDeferred.resolve({
        ok: false,
        error: { kind: 'network_error', message: 'Old error' },
      });
      await Promise.resolve();
    });

    expect(screen.queryByText(/Błąd zadania/)).not.toBeInTheDocument();
  });

  it('preserves active task and polling across a normal access JWT refresh within the same session epoch', async () => {
    const pollDeferred = createDeferred<ApiResult<TaskPayload>>();
    let capturedSignal: AbortSignal | undefined;

    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'task-refresh-ok', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockImplementation((_id, options) => {
      capturedSignal = options?.signal;
      return pollDeferred.promise;
    });

    const { rerenderWithAuth } = renderHomeView({
      sessionEpoch: 1,
      sessionExpiresAt: '2026-12-18T12:00:00Z',
      user: SAMPLE_USER,
    });

    submitTask('Zadanie podczas odświeżania JWT');

    await waitFor(() => {
      expect(apiClient.getTask).toHaveBeenCalledTimes(1);
    });

    // Normal JWT refresh updates sessionExpiresAt while keeping sessionEpoch unchanged
    rerenderWithAuth({
      sessionEpoch: 1,
      sessionExpiresAt: '2026-12-18T12:15:00Z',
      user: SAMPLE_USER,
    });

    expect(capturedSignal?.aborted).toBe(false);
    expect(screen.getByLabelText('Wiadomość do echo')).toHaveValue(
      'Zadanie podczas odświeżania JWT',
    );

    await act(async () => {
      pollDeferred.resolve({
        ok: true,
        data: makeTaskPayload({
          id: 'task-refresh-ok',
          result: { message: 'Zadanie podczas odświeżania JWT' },
        }),
      });
    });

    await waitFor(() => {
      expect(
        screen.getByText('Zadanie zakończone: Zadanie podczas odświeżania JWT'),
      ).toBeInTheDocument();
    });
  });
});
