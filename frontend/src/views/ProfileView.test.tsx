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
import type { AuthUser, UserProfile } from '../types/api';
import { LoginView } from './LoginView';
import { ProfileView } from './ProfileView';

const USER_A: AuthUser = {
  id: 10,
  name: 'Jan Kowalski',
  email: 'jan@example.com',
  role: 'user',
  two_factor_enabled: false,
};

const USER_B: AuthUser = {
  id: 20,
  name: 'Ewa Nowak',
  email: 'ewa@example.com',
  role: 'user',
  two_factor_enabled: false,
};

const EMPTY_PROFILE: UserProfile = {
  diet_type: null,
  allergies: [],
  intolerances: [],
  food_preferences: [],
  food_restrictions: [],
  nutrition_goal: null,
  daily_calorie_target: null,
  protein_target_g: null,
  carbohydrate_target_g: null,
  fat_target_g: null,
  created_at: '2026-12-13T10:00:00Z',
  updated_at: '2026-12-13T10:00:00Z',
};

const POPULATED_PROFILE: UserProfile = {
  diet_type: 'vegetarian',
  allergies: ['peanuts'],
  intolerances: ['lactose'],
  food_preferences: ['spicy', 'quick'],
  food_restrictions: ['alcohol'],
  nutrition_goal: 'maintain',
  daily_calorie_target: 2200,
  protein_target_g: 120,
  carbohydrate_target_g: 250.5,
  fat_target_g: 80,
  created_at: '2026-12-13T10:00:00Z',
  updated_at: '2026-12-13T12:00:00Z',
};

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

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

class FakeProfileBroadcastChannel {
  static instances = new Map<string, Set<FakeProfileBroadcastChannel>>();

  readonly name: string;
  private readonly listeners = new Set<(event: MessageEvent) => void>();

  constructor(name: string) {
    this.name = name;
    const group = FakeProfileBroadcastChannel.instances.get(name) ?? new Set();
    group.add(this);
    FakeProfileBroadcastChannel.instances.set(name, group);
  }

  addEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.add(listener);
  }

  removeEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.delete(listener);
  }

  postMessage(data: unknown) {
    const group = FakeProfileBroadcastChannel.instances.get(this.name);
    if (!group) {
      return;
    }

    group.forEach((peer) => {
      if (peer === this) {
        return;
      }

      const event = new MessageEvent('message', { data });
      peer.listeners.forEach((listener) => listener(event));
    });
  }

  close() {
    FakeProfileBroadcastChannel.instances.get(this.name)?.delete(this);
    this.listeners.clear();
  }
}

const originalBroadcastChannel = globalThis.BroadcastChannel;

function installFakeChannel() {
  FakeProfileBroadcastChannel.instances.clear();
  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: FakeProfileBroadcastChannel,
  });
}

function renderProfileApp(coordinator = createAuthCoordinator()) {
  return render(
    <ThemeProvider>
      <AuthProvider coordinator={coordinator}>
        <MemoryRouter initialEntries={['/profile']}>
          <Routes>
            <Route element={<PublicLayout contentWidth="narrow" />}>
              <Route element={<RequireGuest />}>
                <Route path="/login" element={<LoginView />} />
              </Route>
            </Route>
            <Route element={<ProtectedLayout />}>
              <Route element={<RequireAuth />}>
                <Route path="/profile" element={<ProfileView />} />
              </Route>
            </Route>
          </Routes>
        </MemoryRouter>
      </AuthProvider>
    </ThemeProvider>,
  );
}

function mockAuthenticatedBootstrap(user: AuthUser, sid = 'sess-a') {
  return vi
    .spyOn(globalThis, 'fetch')
    .mockResolvedValueOnce(
      jsonResponse({
        data: {
          access_token: makeJwtWithSid(sid, user.id),
          token_type: 'Bearer',
          expires_in: 900,
          session_expires_at: '2026-12-18T12:00:00Z',
        },
      }),
    )
    .mockResolvedValueOnce(jsonResponse({ data: { user } }));
}

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
  window.localStorage.clear();
  window.sessionStorage.clear();
  FakeProfileBroadcastChannel.instances.clear();
  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: originalBroadcastChannel,
  });
});

describe('ProfileView routing, loading and editing', () => {
  it('redirects unauthenticated visitors from /profile to /login', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
    );

    renderProfileApp();

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Logowanie' })).toBeInTheDocument();
    });
  });

  it('shows loading state, renders empty profile cleanly and displays Profil link in protected navigation', async () => {
    const profileDeferred = createDeferred<Response>();

    mockAuthenticatedBootstrap(USER_A).mockReturnValueOnce(profileDeferred.promise);

    renderProfileApp();

    await waitFor(() => {
      expect(screen.getByText('Ładowanie danych profilu…')).toBeInTheDocument();
    });

    expect(screen.getByRole('link', { name: 'Profil' })).toHaveAttribute('href', '/profile');

    profileDeferred.resolve(jsonResponse({ data: { user: USER_A, profile: EMPTY_PROFILE } }));

    await waitFor(() => {
      expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Jan Kowalski');
    });

    expect(screen.getByLabelText('Adres e-mail')).toHaveValue('jan@example.com');
    expect(screen.getByLabelText('Adres e-mail')).toBeDisabled();
    expect(screen.getByLabelText('Rodzaj diety')).toHaveValue('');
    expect(screen.getByText('Nie wybrano żadnych alergii.')).toBeInTheDocument();
    expect(screen.getByLabelText(/Dzienny cel kaloryczny/)).toHaveValue('');
    expect(window.localStorage.length).toBe(0);
    expect(window.sessionStorage.length).toBe(0);
  });

  it('sends ONLY changed fields in PATCH, supports Polish comma, 0 macro target, clearing values and refreshes header user name', async () => {
    const updatedUser: AuthUser = { ...USER_A, name: 'Jan Nowak' };
    const updatedProfile: UserProfile = {
      ...POPULATED_PROFILE,
      diet_type: null,
      allergies: ['truskawki'],
      food_restrictions: [],
      daily_calorie_target: null,
      protein_target_g: 0,
      carbohydrate_target_g: 215.75,
    };

    const fetchMock = mockAuthenticatedBootstrap(USER_A)
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_A, profile: POPULATED_PROFILE } }))
      .mockResolvedValueOnce(jsonResponse({ data: { user: updatedUser, profile: updatedProfile } }))
      // auth.refreshUser() after name change
      .mockResolvedValueOnce(jsonResponse({ data: { user: updatedUser } }));

    renderProfileApp();

    await waitFor(() => {
      expect(screen.getByLabelText('Rodzaj diety')).toHaveValue('vegetarian');
    });

    // Change name
    fireEvent.change(screen.getByLabelText(/Imię lub nazwa użytkownika/), {
      target: { value: 'Jan Nowak' },
    });

    // Clear diet_type -> null
    fireEvent.change(screen.getByLabelText('Rodzaj diety'), { target: { value: '' } });

    // Remove preset allergy 'peanuts' and add custom allergy 'truskawki'
    fireEvent.click(screen.getByRole('button', { name: 'Usuń Orzeszki ziemne' }));
    fireEvent.change(screen.getByLabelText('Dodaj własną pozycję (alergie pokarmowe)'), {
      target: { value: '  Truskawki  ' },
    });
    const addButtons = screen.getAllByRole('button', { name: 'Dodaj' });
    fireEvent.click(addButtons[0]);

    // Clear all food_restrictions -> []
    const restrictionsList = screen.getByRole('list', { name: 'Wybrane: Ograniczenia żywieniowe' });
    expect(within(restrictionsList).getByText('Alkohol')).toBeInTheDocument();
    const clearButtons = screen.getAllByRole('button', { name: 'Wyczyść listę' });
    fireEvent.click(clearButtons[clearButtons.length - 1]);

    // Clear calories -> null, set protein -> 0, set carbs -> 215,75
    fireEvent.change(screen.getByLabelText(/Dzienny cel kaloryczny/), { target: { value: '' } });
    fireEvent.change(screen.getByLabelText(/Dzienny cel białka/), { target: { value: '0' } });
    fireEvent.change(screen.getByLabelText(/Dzienny cel węglowodanów/), {
      target: { value: '215,75' },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Zapisz zmiany' }));

    await waitFor(() => {
      expect(
        screen.getByText('Zapisano zmiany w profilu i preferencjach żywieniowych.'),
      ).toBeInTheDocument();
    });

    const patchCall = fetchMock.mock.calls.find(
      ([url, init]) => String(url).endsWith('/profile') && (init as RequestInit).method === 'PATCH',
    );
    expect(patchCall).toBeDefined();
    expect(JSON.parse(String((patchCall as [string, RequestInit])[1].body))).toEqual({
      name: 'Jan Nowak',
      diet_type: null,
      allergies: ['truskawki'],
      food_restrictions: [],
      daily_calorie_target: null,
      protein_target_g: 0,
      carbohydrate_target_g: 215.75,
    });

    // Header reflects updated user name via refreshUser()
    await waitFor(() => {
      expect(screen.getAllByText('Jan Nowak').length).toBeGreaterThan(0);
    });
  });

  it('validates invalid form inputs locally without calling backend and supports canceling changes', async () => {
    const fetchMock = mockAuthenticatedBootstrap(USER_A).mockResolvedValueOnce(
      jsonResponse({ data: { user: USER_A, profile: POPULATED_PROFILE } }),
    );

    renderProfileApp();

    await waitFor(() => {
      expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Jan Kowalski');
    });

    fireEvent.change(screen.getByLabelText(/Imię lub nazwa użytkownika/), {
      target: { value: '   ' },
    });
    fireEvent.change(screen.getByLabelText(/Dzienny cel kaloryczny/), {
      target: { value: '0' },
    });
    fireEvent.change(screen.getByLabelText(/Dzienny cel białka/), {
      target: { value: '-5' },
    });
    fireEvent.change(screen.getByLabelText(/Dzienny cel tłuszczu/), {
      target: { value: '50,123' },
    });

    // Try adding a duplicate allergy
    fireEvent.change(screen.getByLabelText('Dodaj własną pozycję (alergie pokarmowe)'), {
      target: { value: 'PEANUTS' },
    });
    fireEvent.click(screen.getAllByRole('button', { name: 'Dodaj' })[0]);
    expect(screen.getByText('Ta pozycja znajduje się już na liście.')).toBeInTheDocument();

    // Try adding a duplicate allergy by its Polish preset label
    fireEvent.change(screen.getByLabelText('Dodaj własną pozycję (alergie pokarmowe)'), {
      target: { value: 'ORZESZKI ZIEMNE' },
    });
    fireEvent.click(screen.getAllByRole('button', { name: 'Dodaj' })[0]);
    expect(screen.getByText('Ta pozycja znajduje się już na liście.')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Zapisz zmiany' }));

    expect(screen.getByText('Podaj imię lub nazwę użytkownika.')).toBeInTheDocument();
    expect(
      screen.getByText('Dzienny cel kaloryczny musi mieścić się w zakresie od 1 do 10 000 kcal.'),
    ).toBeInTheDocument();
    expect(screen.getByText('Wartość nie może być ujemna.')).toBeInTheDocument();
    expect(screen.getByText('Podaj maksymalnie dwa miejsca po przecinku.')).toBeInTheDocument();

    // No PATCH request was sent
    expect(
      fetchMock.mock.calls.filter(([, init]) => (init as RequestInit)?.method === 'PATCH'),
    ).toHaveLength(0);

    // Cancel changes restores last saved snapshot
    fireEvent.click(screen.getByRole('button', { name: 'Anuluj zmiany' }));
    expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Jan Kowalski');
    expect(screen.getByLabelText(/Dzienny cel kaloryczny/)).toHaveValue('2200');
  });

  it('locks submit while saving, maps backend 422 errors and preserves user draft on network failure', async () => {
    const saveDeferred = createDeferred<Response>();

    const fetchMock = mockAuthenticatedBootstrap(USER_A)
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_A, profile: EMPTY_PROFILE } }))
      .mockReturnValueOnce(saveDeferred.promise)
      .mockRejectedValueOnce(new TypeError('Network down'));

    renderProfileApp();

    await waitFor(() => {
      expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Jan Kowalski');
    });

    fireEvent.change(screen.getByLabelText(/Dzienny cel kaloryczny/), {
      target: { value: '2500' },
    });

    const saveButton = screen.getByRole('button', { name: 'Zapisz zmiany' });
    fireEvent.click(saveButton);
    fireEvent.click(saveButton);

    await waitFor(() => {
      expect(saveButton).toBeDisabled();
    });

    // Only one PATCH was sent despite double click
    expect(
      fetchMock.mock.calls.filter(([, init]) => (init as RequestInit)?.method === 'PATCH'),
    ).toHaveLength(1);

    // Backend returns 422 validation error
    saveDeferred.resolve(
      jsonResponse(
        {
          error: {
            code: 'validation_failed',
            message: 'Validation failed.',
            details: {
              daily_calorie_target: ['The daily_calorie_target field must be between 1 and 10000.'],
            },
          },
        },
        422,
      ),
    );

    await waitFor(() => {
      expect(
        screen.getByText('Dzienny cel kaloryczny musi mieścić się w zakresie od 1 do 10 000 kcal.'),
      ).toBeInTheDocument();
    });

    // Draft value is preserved and user can retry -> network failure still keeps draft
    expect(screen.getByLabelText(/Dzienny cel kaloryczny/)).toHaveValue('2500');
    fireEvent.click(screen.getByRole('button', { name: 'Zapisz zmiany' }));

    await waitFor(() => {
      expect(
        screen.getByText(
          'Nie udało się połączyć z serwerem. Sprawdź połączenie sieciowe i spróbuj ponownie.',
        ),
      ).toBeInTheDocument();
    });
    expect(screen.getByLabelText(/Dzienny cel kaloryczny/)).toHaveValue('2500');
  });

  it('isolates profile state across session switches and discards delayed responses from the previous session', async () => {
    installFakeChannel();

    const userASaveDeferred = createDeferred<Response>();

    mockAuthenticatedBootstrap(USER_A, 'sess-user-a')
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_A, profile: POPULATED_PROFILE } }))
      .mockReturnValueOnce(userASaveDeferred.promise)
      // Profile fetch for User B after cross-tab session switch
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_B, profile: EMPTY_PROFILE } }));

    renderProfileApp();

    await waitFor(() => {
      expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Jan Kowalski');
    });

    fireEvent.change(screen.getByLabelText(/Imię lub nazwa użytkownika/), {
      target: { value: 'Niezapisana nazwa Jana' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Zapisz zmiany' }));

    // Another tab switches the active session to User B
    const peer = new FakeProfileBroadcastChannel(AUTH_BROADCAST_CHANNEL);
    act(() => {
      peer.postMessage({
        type: 'session_established',
        tabId: 'other-tab',
        sessionId: 'sess-user-b',
        accessToken: makeJwtWithSid('sess-user-b', USER_B.id),
        sessionExpiresAt: '2026-12-18T14:00:00Z',
        user: USER_B,
        emittedAt: Date.now() + 1_000,
      });
    });

    await waitFor(() => {
      expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Ewa Nowak');
    });

    expect(screen.getByLabelText('Adres e-mail')).toHaveValue('ewa@example.com');
    expect(screen.getByLabelText('Rodzaj diety')).toHaveValue('');
    expect(screen.queryByText('Orzeszki ziemne')).toBeInTheDocument();
    expect(screen.getByText('Nie wybrano żadnych alergii.')).toBeInTheDocument();

    // Delayed save response from User A resolves — must NEVER overwrite User B's form
    await act(async () => {
      userASaveDeferred.resolve(
        jsonResponse({
          data: {
            user: { ...USER_A, name: 'Niezapisana nazwa Jana' },
            profile: POPULATED_PROFILE,
          },
        }),
      );
      await Promise.resolve();
    });

    expect(screen.getByLabelText(/Imię lub nazwa użytkownika/)).toHaveValue('Ewa Nowak');
    expect(screen.getByLabelText('Rodzaj diety')).toHaveValue('');
  });
});
