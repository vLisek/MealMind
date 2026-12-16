import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { formatDecimal } from '../ingredients/format';
import { readListQuery } from '../ingredients/listParams';
import { resetApiAuth } from '../services/apiClient';
import { getAdminIngredient, listAdminIngredients } from '../services/ingredientsApi';
import type { AdminIngredientDetail, Ingredient, UserRole } from '../types/api';
import { AdminIngredientDetailView } from './AdminIngredientDetailView';
import { AdminIngredientsView } from './AdminIngredientsView';

const BUTTER: Ingredient = {
  id: 1,
  name: 'Butter, salted',
  aliases: [{ name: 'Masło solone', locale: 'pl' }],
  is_active: true,
  origin: 'usda_fdc',
  nutrition_source: 'manual',
  nutrition: {
    energy_kcal: '717.0000',
    protein_g: '0.8500',
    carbohydrates_g: '0.0000',
    fat_g: null,
  },
  nutrition_status: 'partial',
};

const SALT: Ingredient = {
  ...BUTTER,
  id: 2,
  name: 'Salt',
  aliases: [],
  is_active: false,
  origin: 'manual',
  nutrition_source: null,
  nutrition: null,
  nutrition_status: 'missing',
};

const BUTTER_DETAIL: AdminIngredientDetail = {
  ...BUTTER,
  description: null,
  density_g_per_ml: '0.911000',
  created_at: '2026-12-16T10:00:00Z',
  updated_at: '2026-12-16T10:00:00Z',
  sources: [
    {
      source: 'usda_fdc',
      external_id: '173410',
      source_name: 'Butter, salted',
      source_version: 'sr_legacy_2018-04',
      source_updated_at: null,
      imported_at: '2026-12-16T10:00:00Z',
    },
  ],
};

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

function list(items: Ingredient[], page = 1, lastPage = 1, total = items.length): Response {
  return json({
    data: { items, pagination: { page, per_page: 20, total, last_page: lastPage } },
  });
}

function mockFetch(handler: (url: URL) => Response | Promise<Response>) {
  const mock = vi.fn((input: string | URL | Request) =>
    Promise.resolve(handler(new URL(String(input)))),
  );
  vi.stubGlobal('fetch', mock);

  return mock;
}

/** Query strings of the catalog requests made so far. */
function requests(mock: ReturnType<typeof mockFetch>): string[] {
  return mock.mock.calls.map(([input]) => new URL(String(input)).search);
}

function LocationProbe() {
  return <p data-testid="location">{useLocation().search}</p>;
}

function renderAt(path: string) {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route path="/admin/ingredients" element={<AdminIngredientsView />} />
        <Route path="/admin/ingredients/:ingredientId" element={<AdminIngredientDetailView />} />
      </Routes>
      <LocationProbe />
    </MemoryRouter>,
  );
}

afterEach(() => {
  vi.unstubAllGlobals();
  resetApiAuth();
});

describe('catalog client and helpers', () => {
  it('sends only the given query parameters', async () => {
    const fetchMock = mockFetch(() => list([]));

    await listAdminIngredients({ q: 'a&b 100%', page: 2, is_active: 'false' });

    const params = new URLSearchParams(requests(fetchMock)[0]);
    expect([...params.keys()]).toEqual(['q', 'page', 'is_active']);
    expect(params.get('q')).toBe('a&b 100%');
  });

  it('accepts a source and a locale that other parts of the system stored', async () => {
    mockFetch(() =>
      list([
        {
          ...BUTTER,
          origin: 'synthetic_test_source',
          nutrition_source: 'synthetic_test_source',
          aliases: [{ name: 'Masło', locale: 'de' }],
        },
      ]),
    );
    renderAt('/admin/ingredients');

    expect(await screen.findByText('Pochodzenie: synthetic_test_source')).toBeInTheDocument();
  });

  it('rejects responses that do not match the contract', async () => {
    mockFetch(() => list([{ ...BUTTER, nutrition_status: 'unknown' } as unknown as Ingredient]));
    const listResult = await listAdminIngredients({});

    mockFetch(() => json({ data: BUTTER }));
    const detailResult = await getAdminIngredient(1);

    expect(listResult).toMatchObject({ ok: false, error: { kind: 'invalid_response' } });
    expect(detailResult).toMatchObject({ ok: false, error: { kind: 'invalid_response' } });
  });

  it('ignores unsupported filters from the address bar', () => {
    const query = readListQuery(
      new URLSearchParams('page=-1&order=id:asc&source=other&is_active=1&nutrition_status=x'),
    );

    expect(query).toEqual({ page: 1, sort: 'name', direction: 'asc' });
  });

  it('formats decimals without rounding', () => {
    expect(formatDecimal('717.0000')).toBe('717');
    expect(formatDecimal('0.8500')).toBe('0,85');
    expect(formatDecimal('0.0000')).toBe('0');
    expect(formatDecimal('100')).toBe('100');
  });
});

describe('AdminIngredientsView', () => {
  it('shows loading and then the products with aliases, state, source and completeness', async () => {
    mockFetch(() => list([BUTTER, SALT]));
    renderAt('/admin/ingredients');

    expect(screen.getByText('Ładowanie produktów…')).toBeInTheDocument();
    expect(await screen.findByRole('link', { name: 'Butter, salted' })).toBeInTheDocument();
    expect(screen.getByText('Inne nazwy: Masło solone')).toBeInTheDocument();
    expect(screen.getByText('Nieaktywny')).toBeInTheDocument();
    expect(screen.getByText('Pochodzenie: Ręczne')).toBeInTheDocument();
    expect(screen.getByText('Wartości: Częściowe')).toBeInTheDocument();
  });

  it('shows an error with a working retry', async () => {
    let calls = 0;
    mockFetch(() =>
      ++calls === 1
        ? json({ error: { code: 'internal_error', message: 'x' } }, 500)
        : list([BUTTER]),
    );
    renderAt('/admin/ingredients');

    fireEvent.click(await screen.findByRole('button', { name: 'Spróbuj ponownie' }));

    expect(await screen.findByRole('link', { name: 'Butter, salted' })).toBeInTheDocument();
  });

  it('tells an empty catalog apart from no results', async () => {
    mockFetch(() => list([]));
    const { unmount } = renderAt('/admin/ingredients');
    expect(await screen.findByText('Katalog jest pusty')).toBeInTheDocument();
    unmount();

    renderAt('/admin/ingredients?source=manual');
    expect(await screen.findByText('Brak wyników')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Wyczyść filtry' }));
    expect(await screen.findByText('Katalog jest pusty')).toBeInTheDocument();
  });

  it('paginates in the backend and returns to page 1 when a filter changes', async () => {
    const fetchMock = mockFetch((url) =>
      list([BUTTER], Number(url.searchParams.get('page')), 3, 41),
    );
    renderAt('/admin/ingredients');

    fireEvent.click(await screen.findByRole('button', { name: 'Następna' }));
    expect(await screen.findByText('Strona 2 z 3')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Aktywność'), { target: { value: 'false' } });
    expect(await screen.findByText('Strona 1 z 3')).toBeInTheDocument();

    const last = new URLSearchParams(requests(fetchMock).at(-1));
    expect(last.get('page')).toBe('1');
    expect(last.get('is_active')).toBe('false');
  });

  it('debounces the search text into a single request', async () => {
    const fetchMock = mockFetch(() => list([BUTTER]));
    renderAt('/admin/ingredients?page=2');
    await screen.findByRole('link', { name: 'Butter, salted' });
    const before = fetchMock.mock.calls.length;

    const field = screen.getByLabelText('Szukaj po nazwie');
    for (const value of ['m', 'ma', 'mas']) {
      fireEvent.change(field, { target: { value } });
    }

    await waitFor(() => expect(screen.getByTestId('location')).toHaveTextContent('?q=mas'));
    await screen.findByRole('link', { name: 'Butter, salted' });
    expect(requests(fetchMock).slice(before)).toEqual(['?q=mas&page=1&sort=name&direction=asc']);
  });

  it('does not let a late response replace a newer one', async () => {
    let finishOld!: (response: Response) => void;
    mockFetch((url) =>
      url.searchParams.has('source')
        ? list([SALT])
        : new Promise<Response>((resolve) => {
            finishOld = resolve;
          }),
    );
    renderAt('/admin/ingredients');

    fireEvent.change(screen.getByLabelText('Powiązane źródło'), { target: { value: 'manual' } });
    await screen.findByRole('link', { name: 'Salt' });
    finishOld(list([BUTTER]));
    await new Promise((resolve) => setTimeout(resolve, 20));

    expect(screen.queryByRole('link', { name: 'Butter, salted' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Salt' })).toBeInTheDocument();
  });

  it('keeps the filters when going to the details and back', async () => {
    mockFetch((url) =>
      url.pathname.endsWith('/1') ? json({ data: BUTTER_DETAIL }) : list([BUTTER]),
    );
    renderAt('/admin/ingredients?source=usda_fdc');

    fireEvent.click(await screen.findByRole('link', { name: 'Butter, salted' }));
    fireEvent.click(await screen.findByRole('link', { name: 'Wróć do listy' }));

    await screen.findByRole('link', { name: 'Butter, salted' });
    expect(screen.getByTestId('location')).toHaveTextContent('?source=usda_fdc');
  });
});

describe('AdminIngredientDetailView', () => {
  it('shows missing values differently from zero, with units and source data', async () => {
    mockFetch(() => json({ data: BUTTER_DETAIL }));
    renderAt('/admin/ingredients/1');

    expect(await screen.findByRole('heading', { level: 1, name: BUTTER.name })).toBeInTheDocument();
    expect(screen.getByText('0 g /100 g')).toBeInTheDocument();
    expect(screen.getByText('0,85 g /100 g')).toBeInTheDocument();
    expect(screen.getByText('Tłuszcz').nextElementSibling).toHaveTextContent('Brak danych');
    expect(screen.getByText('0,911 g/ml')).toBeInTheDocument();
    expect(screen.getByText('173410')).toBeInTheDocument();
  });

  it('lists every source of a product and does not present the origin as the only one', async () => {
    mockFetch(() =>
      json({
        data: {
          ...BUTTER_DETAIL,
          origin: 'synthetic_test_source',
          sources: [
            { ...BUTTER_DETAIL.sources[0], source: 'synthetic_test_source', external_id: 'T-1' },
            ...BUTTER_DETAIL.sources,
          ],
        },
      }),
    );
    renderAt('/admin/ingredients/1');

    expect(await screen.findByText(/Produkt ma kilka źródeł/)).toBeInTheDocument();
    expect(screen.getByText('T-1')).toBeInTheDocument();
    expect(screen.getByText('173410')).toBeInTheDocument();
  });

  it('handles unknown and malformed identifiers', async () => {
    const fetchMock = mockFetch(() => json({ error: { code: 'not_found', message: 'x' } }, 404));

    const { unmount } = renderAt('/admin/ingredients/999');
    expect(await screen.findByText('Nie znaleziono produktu')).toBeInTheDocument();
    unmount();

    renderAt('/admin/ingredients/abc');
    expect(screen.getByText('Nie znaleziono produktu')).toBeInTheDocument();
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
});

describe('catalog routes in the application', () => {
  function bootstrap(role: UserRole) {
    const payload = btoa(JSON.stringify({ sub: 1, sid: `sid-${role}` }));
    const user = { id: 1, name: 'Jan', email: 'jan@example.com', role, two_factor_enabled: false };

    return mockFetch((url) => {
      if (url.pathname.endsWith('/auth/refresh')) {
        return json({
          data: {
            access_token: `h.${payload}.s`,
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2099-01-01T00:00:00Z',
          },
        });
      }

      return url.pathname.endsWith('/auth/me') ? json({ data: { user } }) : list([BUTTER]);
    });
  }

  function renderApp() {
    render(
      <MemoryRouter initialEntries={['/admin/ingredients']}>
        <App />
      </MemoryRouter>,
    );
  }

  it('opens the catalog for an administrator', async () => {
    bootstrap('admin');
    renderApp();

    expect(await screen.findByRole('link', { name: 'Butter, salted' })).toBeInTheDocument();
  });

  it('refuses a regular user without asking for the catalog', async () => {
    const fetchMock = bootstrap('user');
    renderApp();

    expect(await screen.findByRole('heading', { level: 1, name: '403' })).toBeInTheDocument();
    expect(
      fetchMock.mock.calls.some(([input]) => String(input).includes('/admin/ingredients')),
    ).toBe(false);
  });
});
