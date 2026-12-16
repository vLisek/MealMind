import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  createPayload,
  emptyFormValues,
  formValuesFrom,
  parseDecimal,
  updatePayload,
  validateForm,
} from '../ingredients/form';
import { resetApiAuth } from '../services/apiClient';
import type { AdminIngredientDetail } from '../types/api';
import { AdminIngredientDetailView } from './AdminIngredientDetailView';
import { AdminIngredientCreateView, AdminIngredientEditView } from './AdminIngredientFormView';
import { AdminIngredientsView } from './AdminIngredientsView';

const DETAIL: AdminIngredientDetail = {
  id: 7,
  name: 'Butter, salted',
  aliases: [{ name: 'Masło solone', locale: 'pl' }],
  is_active: true,
  origin: 'usda_fdc',
  nutrition_source: 'usda_fdc',
  nutrition: {
    energy_kcal: '717.0000',
    protein_g: '0.8500',
    carbohydrates_g: '0.0000',
    fat_g: null,
  },
  nutrition_status: 'partial',
  description: null,
  density_g_per_ml: null,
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

interface Call {
  method: string;
  path: string;
  body: unknown;
}

/** Answers GET with the product (or an empty list); writes go to `write`. */
function mockApi(write: (call: Call) => Response | Promise<Response>) {
  const writes: Call[] = [];

  vi.stubGlobal(
    'fetch',
    vi.fn((input: string | URL | Request, init?: RequestInit) => {
      const url = new URL(String(input));
      const method = init?.method ?? 'GET';

      if (method === 'GET') {
        return Promise.resolve(
          /\/\d+$/.test(url.pathname)
            ? json({ data: DETAIL })
            : json({
                data: { items: [], pagination: { page: 1, per_page: 20, total: 0, last_page: 1 } },
              }),
        );
      }

      const call = {
        method,
        path: url.pathname.replace('/api', ''),
        body: init?.body ? (JSON.parse(String(init.body)) as unknown) : undefined,
      };
      writes.push(call);

      return Promise.resolve(write(call));
    }),
  );

  return writes;
}

function LocationProbe() {
  return <p data-testid="path">{useLocation().pathname}</p>;
}

function renderAt(path: string) {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route path="/admin/ingredients" element={<AdminIngredientsView />} />
        <Route path="/admin/ingredients/new" element={<AdminIngredientCreateView />} />
        <Route path="/admin/ingredients/:ingredientId" element={<AdminIngredientDetailView />} />
        <Route path="/admin/ingredients/:ingredientId/edit" element={<AdminIngredientEditView />} />
      </Routes>
      <LocationProbe />
    </MemoryRouter>,
  );
}

function type(label: string, value: string) {
  fireEvent.change(screen.getByLabelText(label, { exact: false }), { target: { value } });
}

function click(name: string) {
  fireEvent.click(screen.getByRole('button', { name }));
}

afterEach(() => {
  vi.unstubAllGlobals();
  resetApiAuth();
});

describe('catalog form rules', () => {
  it('reads a comma or a dot and keeps empty apart from zero', () => {
    expect(parseDecimal(' 012,50 ', 4)).toBe('12.5');
    expect(parseDecimal('0', 4)).toBe('0');
    expect(parseDecimal('', 4)).toBeNull();

    for (const wrong of ['1,234.5', '-1', '1e3', '1 000', ',5', '1,23456']) {
      expect(parseDecimal(wrong, 4)).toBeUndefined();
    }
  });

  it('checks ranges, lengths and repeated aliases', () => {
    const values = emptyFormValues();
    values.density = '0';
    values.nutrition.protein_g = '100,0001';
    values.nutrition.energy_kcal = '1000';
    values.aliases = [
      { key: 0, name: 'Masło  solone', locale: 'pl' },
      { key: 1, name: ' maslo solone', locale: '' },
    ];

    expect(Object.keys(validateForm(values)).sort()).toEqual([
      'aliases.1.name',
      'density_g_per_ml',
      'name',
      'nutrition.protein_g',
    ]);
  });

  it('creates without nutrition when all four fields are empty, and keeps zero', () => {
    const values = { ...emptyFormValues(), name: ' Salt ' };

    expect(createPayload(values)).toEqual({
      name: 'Salt',
      description: null,
      density_g_per_ml: null,
      is_active: true,
      aliases: [],
    });

    values.nutrition.fat_g = '0';
    expect(createPayload(values).nutrition).toEqual({
      energy_kcal: null,
      protein_g: null,
      carbohydrates_g: null,
      fat_g: '0',
    });
  });

  it('patches only real changes', () => {
    const initial = formValuesFrom(DETAIL);
    const same = { ...initial, nutrition: { ...initial.nutrition, protein_g: '0.850' } };
    expect(updatePayload(initial, same)).toEqual({});

    const changed = {
      ...initial,
      aliases: [],
      nutrition: { ...initial.nutrition, carbohydrates_g: '', fat_g: '81,11' },
    };
    expect(updatePayload(initial, changed)).toEqual({
      aliases: [],
      nutrition: { carbohydrates_g: null, fat_g: '81.11' },
    });
  });
});

describe('creating and editing', () => {
  it('validates before sending anything', () => {
    const writes = mockApi(() => json({ data: DETAIL }, 201));
    renderAt('/admin/ingredients/new');

    type('Białko', 'abc');
    click('Dodaj produkt');

    expect(screen.getByText('Podaj nazwę.')).toBeInTheDocument();
    expect(screen.getByLabelText('Nazwa', { exact: false })).toHaveFocus();
    expect(writes).toHaveLength(0);
  });

  it('sends one request while saving and opens the new product', async () => {
    let finish!: (response: Response) => void;
    const writes = mockApi(
      () =>
        new Promise<Response>((resolve) => {
          finish = resolve;
        }),
    );
    renderAt('/admin/ingredients/new');

    type('Nazwa', 'Salt');
    click('Dodaj nazwę');
    type('Inna nazwa 1', 'Sól');
    type('Język nazwy 1', 'pl');
    type('Tłuszcz', '0,5');
    const button = screen.getByRole('button', { name: 'Dodaj produkt' });
    fireEvent.click(button);
    fireEvent.submit(button.closest('form')!);

    expect(button).toBeDisabled();
    finish(json({ data: DETAIL }, 201));

    expect(await screen.findByText('Dodano produkt.')).toBeInTheDocument();
    expect(screen.getByTestId('path')).toHaveTextContent('/admin/ingredients/7');
    expect(writes).toHaveLength(1);
    expect(writes[0].body).toMatchObject({
      name: 'Salt',
      aliases: [{ name: 'Sól', locale: 'pl' }],
      nutrition: { fat_g: '0.5', protein_g: null },
    });
  });

  it('puts server errors next to the fields and keeps the input', async () => {
    mockApi(() =>
      json(
        {
          error: {
            code: 'validation_failed',
            message: 'x',
            details: {
              name: ['The name field must not be empty.'],
              'nutrition.fat_g': ['The nutrition.fat_g field is invalid: out of range.'],
              body: ['The request body must be a JSON object.'],
            },
          },
        },
        422,
      ),
    );
    renderAt('/admin/ingredients/new');

    type('Nazwa', 'Salt');
    click('Dodaj produkt');

    expect(await screen.findByText('To pole jest wymagane.')).toBeInTheDocument();
    expect(screen.getByText('Wartość w tym polu jest nieprawidłowa.')).toBeInTheDocument();
    expect(screen.getByText(/Odrzucone pola: body/)).toBeInTheDocument();
    expect(screen.getByLabelText('Nazwa', { exact: false })).toHaveValue('Salt');
  });

  it('warns about taking over imported values and patches only the change', async () => {
    const writes = mockApi(() => json({ data: DETAIL }));
    renderAt('/admin/ingredients/7/edit');

    expect(await screen.findByText(/pod ręczne zarządzanie/)).toBeInTheDocument();
    expect(screen.getByText(/identyfikator 173410/)).toBeInTheDocument();

    click('Zapisz zmiany');
    expect(screen.getByText('Nie ma zmian do zapisania.')).toBeInTheDocument();
    expect(writes).toHaveLength(0);

    type('Tłuszcz', '81,11');
    click('Zapisz zmiany');

    expect(await screen.findByText('Zapisano zmiany.')).toBeInTheDocument();
    expect(writes).toEqual([
      { method: 'PATCH', path: '/admin/ingredients/7', body: { nutrition: { fat_g: '81.11' } } },
    ]);
  });
});

describe('deleting', () => {
  it('asks for confirmation with the name and returns to the list', async () => {
    const writes = mockApi(() => json({ data: { success: true } }));
    renderAt('/admin/ingredients/7');

    fireEvent.click(await screen.findByRole('button', { name: 'Usuń produkt' }));
    const dialog = screen.getByRole('alertdialog');
    expect(dialog).toHaveTextContent('„Butter, salted”');
    expect(dialog).toHaveTextContent('kolejny import może utworzyć go od nowa');
    expect(screen.getByRole('button', { name: 'Anuluj' })).toHaveFocus();

    fireEvent.keyDown(dialog, { key: 'Escape' });
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Usuń produkt' })).toHaveFocus();
    expect(writes).toHaveLength(0);

    click('Usuń produkt');
    click('Tak, usuń');

    expect(await screen.findByText('Usunięto produkt „Butter, salted”.')).toBeInTheDocument();
    expect(writes).toEqual([{ method: 'DELETE', path: '/admin/ingredients/7', body: undefined }]);
  });

  it('explains 409 and deactivates only when asked', async () => {
    const writes = mockApi((call) =>
      call.method === 'DELETE'
        ? json({ error: { code: 'ingredient_in_use', message: 'x' } }, 409)
        : json({ data: { ...DETAIL, is_active: false } }),
    );
    renderAt('/admin/ingredients/7');

    fireEvent.click(await screen.findByRole('button', { name: 'Usuń produkt' }));
    click('Tak, usuń');

    expect(await screen.findByText('Nie można usunąć produktu')).toBeInTheDocument();
    expect(writes).toHaveLength(1);

    click('Dezaktywuj produkt');

    await waitFor(() => expect(screen.getByText('Nieaktywny')).toBeInTheDocument());
    expect(writes[1]).toEqual({
      method: 'PATCH',
      path: '/admin/ingredients/7',
      body: { is_active: false },
    });
  });

  it('moves to the last existing page when the current one became empty', async () => {
    const pages: string[] = [];
    vi.stubGlobal(
      'fetch',
      vi.fn((input: string | URL | Request) => {
        const page = new URL(String(input)).searchParams.get('page')!;
        pages.push(page);

        return Promise.resolve(
          json({
            data: {
              items: page === '1' ? [DETAIL] : [],
              pagination: { page: Number(page), per_page: 20, total: 1, last_page: 1 },
            },
          }),
        );
      }),
    );
    renderAt('/admin/ingredients?page=2');

    expect(await screen.findByRole('link', { name: 'Butter, salted' })).toBeInTheDocument();
    expect(pages).toEqual(['2', '1']);
  });
});
