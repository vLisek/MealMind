import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { configureApiAuth, resetApiAuth } from '../services/apiClient';
import type {
  IngredientListPayload,
  RecipeCategoryItem,
  RecipeDetail,
  RecipeListPayload,
  ScaledRecipePayload,
  UnitItem,
} from '../types/api';
import { MyRecipesView } from './MyRecipesView';
import { RecipeDetailView } from './RecipeDetailView';
import { RecipeCreateView, RecipeEditView } from './RecipeFormView';

const CATEGORIES: RecipeCategoryItem[] = [
  { id: 1, name: 'Śniadania', slug: 'sniadania', description: 'Poranne posiłki.' },
  { id: 2, name: 'Obiady', slug: 'obiady', description: 'Dania główne.' },
];

const UNITS: UnitItem[] = [
  {
    id: 1,
    code: 'g',
    name: 'Gram',
    symbol: 'g',
    dimension: 'mass',
    conversion_factor: '1.000000000',
    is_base: true,
    is_active: true,
  },
  {
    id: 2,
    code: 'ml',
    name: 'Mililitr',
    symbol: 'ml',
    dimension: 'volume',
    conversion_factor: '1.000000000',
    is_base: true,
    is_active: true,
  },
];

const SAMPLE_RECIPE: RecipeDetail = {
  id: 42,
  owner_type: 'user',
  title: 'Naleśniki domowe',
  description: 'Klasyczne naleśniki na śniadanie.',
  preparation_time_minutes: 20,
  servings: 4,
  visibility: 'private',
  source: 'manual',
  category: CATEGORIES[0],
  tags: [{ id: 10, name: 'Szybkie', slug: 'szybkie' }],
  image: null,
  ingredients_count: 1,
  steps_count: 2,
  created_at: '2026-12-18T18:00:00Z',
  updated_at: '2026-12-18T18:00:00Z',
  ingredients: [
    {
      id: 101,
      position: 1,
      ingredient_id: 5,
      ingredient: { id: 5, name: 'Mąka pszenna', is_active: true },
      unit_id: 1,
      unit: {
        id: 1,
        code: 'g',
        name: 'Gram',
        symbol: 'g',
        dimension: 'mass',
        is_base: true,
        is_active: true,
      },
      quantity: '200.000000',
      normalized_quantity: '200.000000',
      normalized_unit: {
        id: 1,
        code: 'g',
        name: 'Gram',
        symbol: 'g',
        dimension: 'mass',
      },
      is_normalized: true,
      source_ingredient_name: null,
      source_quantity_text: null,
      notes: 'Przesiana',
    },
  ],
  steps: [
    { id: 201, position: 1, instruction: 'Wymieszaj składniki.' },
    { id: 202, position: 2, instruction: 'Smaż na złoto.' },
  ],
};

const RECIPE_WITH_INACTIVE_UNIT: RecipeDetail = {
  ...SAMPLE_RECIPE,
  ingredients: [
    {
      ...SAMPLE_RECIPE.ingredients[0],
      id: 101,
      unit_id: 99,
      unit: {
        id: 99,
        code: 'legacy_spoon',
        name: 'Łyżka archiwalna',
        symbol: 'łyż.',
        dimension: 'volume',
        is_base: false,
        is_active: false,
      },
      normalized_quantity: null,
      normalized_unit: null,
      is_normalized: false,
    },
  ],
};

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

beforeEach(() => {
  configureApiAuth({
    getAccessToken: () => 'test-access-token',
    refreshAccessToken: async () => ({
      ok: false,
      error: { kind: 'api_error', message: 'Expired', status: 401, code: 'session_expired' },
      sessionInvalidated: true,
    }),
  });
});

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
});

describe('Cookbook views and forms (#47)', () => {
  it('renders MyRecipesView with recipes and supports search filtering', async () => {
    const listPayload: RecipeListPayload = {
      items: [SAMPLE_RECIPE],
      pagination: { page: 1, per_page: 12, total: 1, last_page: 1 },
    };

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/recipes')) {
        return jsonResponse({ data: listPayload });
      }
      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/recipes']}>
        <Routes>
          <Route path="/recipes" element={<MyRecipesView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(await screen.findByText('Naleśniki domowe')).toBeInTheDocument();
    expect(screen.getByText('20 min')).toBeInTheDocument();
    expect(screen.getByText('4 porcje')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Szukaj po nazwie lub tagu'), {
      target: { value: 'szybkie' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Zastosuj' }));

    await waitFor(() => {
      expect(fetchMock.mock.calls.some(([url]) => String(url).includes('q=szybkie'))).toBe(true);
    });
  });

  it('scales servings on RecipeDetailView via backend API and confirms deletion', async () => {
    const scaledPayload: ScaledRecipePayload = {
      recipe_id: 42,
      base_servings: 4,
      target_servings: 5,
      factor: '1.250000',
      failure: null,
      ingredients: [
        {
          id: 101,
          position: 1,
          ingredient_id: 5,
          ingredient: { id: 5, name: 'Mąka pszenna', is_active: true },
          unit_id: 1,
          unit: { id: 1, code: 'g', name: 'Gram', symbol: 'g', dimension: 'mass' },
          source_quantity: '200.000000',
          scaled_quantity: '250.000000',
          source_ingredient_name: null,
          source_quantity_text: null,
          notes: 'Przesiana',
          failure: null,
        },
      ],
    };

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      const method = init?.method ?? 'GET';

      if (url.includes('/recipes/42/scaled?servings=5')) {
        return jsonResponse({ data: scaledPayload });
      }
      if (url.endsWith('/recipes/42') && method === 'GET') {
        return jsonResponse({ data: SAMPLE_RECIPE });
      }
      if (url.endsWith('/recipes/42') && method === 'DELETE') {
        return jsonResponse({ data: { success: true } });
      }
      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/recipes')) {
        return jsonResponse({
          data: { items: [], pagination: { page: 1, per_page: 12, total: 0, last_page: 1 } },
        });
      }
      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/recipes/42']}>
        <Routes>
          <Route path="/recipes" element={<MyRecipesView />} />
          <Route path="/recipes/:recipeId" element={<RecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Naleśniki domowe' }),
    ).toBeInTheDocument();
    expect(screen.getByText('200 g')).toBeInTheDocument();

    // Scale from 4 -> 5 servings
    fireEvent.click(screen.getByRole('button', { name: 'Zwiększ liczbę porcji' }));
    expect(await screen.findByText('250 g')).toBeInTheDocument();

    // Delete requires explicit confirmation
    fireEvent.click(screen.getByRole('button', { name: 'Usuń przepis' }));
    expect(screen.getByText('Potwierdź usunięcie przepisu')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Tak, usuń przepis' }));

    await waitFor(() => {
      expect(
        fetchMock.mock.calls.some(
          ([url, init]) => String(url).endsWith('/recipes/42') && init?.method === 'DELETE',
        ),
      ).toBe(true);
    });
  });

  it('validates RecipeCreateView form client-side and submits valid recipe with catalog ingredient', async () => {
    const catalogResults: IngredientListPayload = {
      items: [
        {
          id: 5,
          name: 'Mąka pszenna',
          aliases: [{ name: 'Mąka', locale: 'pl' }],
          is_active: true,
          origin: 'manual',
          nutrition_source: null,
          nutrition: null,
          nutrition_status: 'missing',
        },
      ],
      pagination: { page: 1, per_page: 10, total: 1, last_page: 1 },
    };

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      const method = init?.method ?? 'GET';

      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/units')) {
        return jsonResponse({ data: { items: UNITS } });
      }
      if (url.includes('/recipe-tags')) {
        return jsonResponse({ data: { items: [] } });
      }
      if (url.includes('/ingredients')) {
        return jsonResponse({ data: catalogResults });
      }
      if (url.endsWith('/recipes') && method === 'POST') {
        return jsonResponse({ data: SAMPLE_RECIPE }, 201);
      }
      if (url.endsWith('/recipes/42') && method === 'GET') {
        return jsonResponse({ data: SAMPLE_RECIPE });
      }
      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/recipes/new']}>
        <Routes>
          <Route path="/recipes/new" element={<RecipeCreateView />} />
          <Route path="/recipes/:recipeId" element={<RecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Nowy przepis' }),
    ).toBeInTheDocument();

    // Custom client-side validation blocks empty submission without calling POST /api/recipes
    fireEvent.click(screen.getByRole('button', { name: 'Utwórz przepis' }));
    expect(await screen.findByText('Podaj nazwę przepisu.')).toBeInTheDocument();
    expect(screen.getByText('Wybierz produkt z katalogu.')).toBeInTheDocument();
    expect(screen.getByText('Wpisz treść kroku przygotowania.')).toBeInTheDocument();

    // Fill title
    fireEvent.change(screen.getByLabelText(/Nazwa przepisu/i), {
      target: { value: 'Naleśniki domowe' },
    });

    // Search and select catalog ingredient
    fireEvent.change(screen.getByLabelText(/Produkt z katalogu/i), {
      target: { value: 'mąka' },
    });
    const option = await screen.findByRole('button', { name: /Mąka pszenna/i });
    fireEvent.click(option);

    // Fill quantity, unit and step
    fireEvent.change(screen.getByLabelText(/Ilość/i), { target: { value: '200' } });
    fireEvent.change(screen.getByLabelText(/Jednostka/i), { target: { value: '1' } });
    fireEvent.change(screen.getByLabelText(/Instrukcja kroku 1/i), {
      target: { value: 'Wymieszaj składniki.' },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Utwórz przepis' }));

    await waitFor(() => {
      expect(
        fetchMock.mock.calls.some(
          ([url, init]) => String(url).endsWith('/recipes') && init?.method === 'POST',
        ),
      ).toBe(true);
    });
  });

  it('displays and preserves a deactivated unit on edit without altering it on save', async () => {
    let submittedBody: Record<string, unknown> | null = null;

    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      const method = init?.method ?? 'GET';

      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/units')) {
        return jsonResponse({ data: { items: UNITS } });
      }
      if (url.includes('/recipe-tags')) {
        return jsonResponse({ data: { items: [] } });
      }
      if (url.endsWith('/recipes/42') && method === 'GET') {
        return jsonResponse({ data: RECIPE_WITH_INACTIVE_UNIT });
      }
      if (url.endsWith('/recipes/42') && method === 'PATCH') {
        submittedBody = JSON.parse(String(init?.body ?? '{}')) as Record<string, unknown>;
        return jsonResponse({
          data: { ...RECIPE_WITH_INACTIVE_UNIT, title: 'Naleśniki po edycji' },
        });
      }
      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/recipes/42/edit']}>
        <Routes>
          <Route path="/recipes/:recipeId/edit" element={<RecipeEditView />} />
          <Route path="/recipes/:recipeId" element={<RecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    const unitSelect = (await screen.findByLabelText(/Jednostka/i)) as HTMLSelectElement;
    expect(unitSelect.value).toBe('99');
    expect(
      within(unitSelect).getByRole('option', {
        name: 'Łyżka archiwalna (łyż.) — nieaktywna',
      }),
    ).toBeInTheDocument();
    expect(screen.getByText(/Ta jednostka została dezaktywowana/i)).toBeInTheDocument();

    // Edit only title without touching the unit selector
    fireEvent.change(screen.getByLabelText(/Nazwa przepisu/i), {
      target: { value: 'Naleśniki po edycji' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Zapisz zmiany' }));

    await waitFor(() => {
      expect(submittedBody).not.toBeNull();
    });

    expect(submittedBody).toMatchObject({
      title: 'Naleśniki po edycji',
      ingredients: [
        expect.objectContaining({
          id: 101,
          ingredient_id: 5,
          unit_id: 99,
          quantity: '200',
        }),
      ],
    });
  });

  it('keeps deactivated units unavailable for newly added ingredients while preserving them on the existing row', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/units')) {
        return jsonResponse({ data: { items: UNITS } });
      }
      if (url.includes('/recipe-tags')) {
        return jsonResponse({ data: { items: [] } });
      }
      if (url.endsWith('/recipes/42')) {
        return jsonResponse({ data: RECIPE_WITH_INACTIVE_UNIT });
      }
      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/recipes/42/edit']}>
        <Routes>
          <Route path="/recipes/:recipeId/edit" element={<RecipeEditView />} />
        </Routes>
      </MemoryRouter>,
    );

    await screen.findByLabelText(/Jednostka/i);

    fireEvent.click(screen.getByRole('button', { name: 'Dodaj składnik' }));

    const unitSelects = screen.getAllByLabelText(/Jednostka/i) as HTMLSelectElement[];
    expect(unitSelects).toHaveLength(2);

    // Existing row keeps and selects its deactivated unit
    expect(unitSelects[0].value).toBe('99');
    expect(
      within(unitSelects[0]).getByRole('option', {
        name: 'Łyżka archiwalna (łyż.) — nieaktywna',
      }),
    ).toBeInTheDocument();

    // Newly added row only offers active units
    expect(unitSelects[1].value).toBe('');
    expect(
      within(unitSelects[1]).queryByRole('option', { name: /Łyżka archiwalna/i }),
    ).not.toBeInTheDocument();
    expect(within(unitSelects[1]).getByRole('option', { name: 'Gram (g)' })).toBeInTheDocument();
    expect(
      within(unitSelects[1]).getByRole('option', { name: 'Mililitr (ml)' }),
    ).toBeInTheDocument();
  });

  it('allows replacing a preserved deactivated unit with an active unit during edit', async () => {
    let submittedBody: Record<string, unknown> | null = null;

    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      const method = init?.method ?? 'GET';

      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/units')) {
        return jsonResponse({ data: { items: UNITS } });
      }
      if (url.includes('/recipe-tags')) {
        return jsonResponse({ data: { items: [] } });
      }
      if (url.endsWith('/recipes/42') && method === 'GET') {
        return jsonResponse({ data: RECIPE_WITH_INACTIVE_UNIT });
      }
      if (url.endsWith('/recipes/42') && method === 'PATCH') {
        submittedBody = JSON.parse(String(init?.body ?? '{}')) as Record<string, unknown>;
        return jsonResponse({ data: SAMPLE_RECIPE });
      }
      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/recipes/42/edit']}>
        <Routes>
          <Route path="/recipes/:recipeId/edit" element={<RecipeEditView />} />
          <Route path="/recipes/:recipeId" element={<RecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    const unitSelect = (await screen.findByLabelText(/Jednostka/i)) as HTMLSelectElement;
    expect(unitSelect.value).toBe('99');

    fireEvent.change(unitSelect, { target: { value: '1' } });
    expect(unitSelect.value).toBe('1');
    expect(screen.queryByText(/Ta jednostka została dezaktywowana/i)).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Zapisz zmiany' }));

    await waitFor(() => {
      expect(submittedBody).not.toBeNull();
    });

    expect(submittedBody).toMatchObject({
      ingredients: [
        expect.objectContaining({
          id: 101,
          unit_id: 1,
        }),
      ],
    });
  });
});
