import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { configureApiAuth, resetApiAuth } from '../services/apiClient';
import type {
  AuthUser,
  RecipeCategoryItem,
  RecipeCompatibilityPayload,
  RecipeDetail,
  RecipeDietaryClassificationPayload,
  RecipeListPayload,
  RecipeNutritionPayload,
  RecipeTagItem,
  ScaledRecipePayload,
} from '../types/api';
import { PublicCatalogView } from './PublicCatalogView';
import { PublicRecipeDetailView } from './RecipeDetailView';

interface MockAuthState {
  isInitializing: boolean;
  isAuthenticated: boolean;
  user: AuthUser | null;
  sessionEpoch: number;
}

let mockAuthState: MockAuthState = {
  isInitializing: false,
  isAuthenticated: false,
  user: null,
  sessionEpoch: 0,
};

vi.mock('../auth', () => ({
  useOptionalAuth: () => mockAuthState,
}));

const CATEGORIES: RecipeCategoryItem[] = [
  { id: 1, name: 'Śniadania', slug: 'sniadania', description: 'Poranne posiłki.' },
  { id: 2, name: 'Obiady', slug: 'obiady', description: 'Dania główne.' },
];

const PUBLIC_TAGS: RecipeTagItem[] = [
  { id: 10, name: 'Szybkie', slug: 'szybkie' },
  { id: 11, name: 'Roślinne', slug: 'roslinne' },
];

const PUBLIC_RECIPE: RecipeDetail = {
  id: 77,
  owner_type: 'user',
  title: 'Owsianka z bananem',
  description: 'Szybkie śniadanie z płatków owsianych i owoców.',
  preparation_time_minutes: 15,
  servings: 2,
  visibility: 'public',
  source: 'manual',
  is_owner: false,
  category: CATEGORIES[0],
  tags: [PUBLIC_TAGS[0]],
  image: null,
  ingredients_count: 2,
  steps_count: 2,
  created_at: '2026-12-28T10:00:00Z',
  updated_at: '2026-12-28T10:00:00Z',
  ingredients: [
    {
      id: 501,
      position: 1,
      ingredient_id: 12,
      ingredient: { id: 12, name: 'Płatki owsiane', is_active: true },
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
      quantity: '100.000000',
      normalized_quantity: '100.000000',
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
      notes: 'Górskie',
    },
    {
      id: 502,
      position: 2,
      ingredient_id: 13,
      ingredient: { id: 13, name: 'Sól morska', is_active: true },
      unit_id: 5,
      unit: {
        id: 5,
        code: 'pinch',
        name: 'Szczypta',
        symbol: 'szczypta',
        dimension: 'mass',
        is_base: false,
        is_active: true,
      },
      quantity: '1.000000',
      normalized_quantity: null,
      normalized_unit: null,
      is_normalized: false,
      source_ingredient_name: null,
      source_quantity_text: null,
      notes: null,
    },
  ],
  steps: [
    { id: 601, position: 1, instruction: 'Zagotuj wodę z płatkami.' },
    { id: 602, position: 2, instruction: 'Dodaj pokrojonego banana.' },
  ],
};

function makeNutritionPayload(targetServings: number): RecipeNutritionPayload {
  const factor = targetServings / 2;
  return {
    recipe_id: 77,
    base_servings: 2,
    target_servings: targetServings,
    status: 'partial',
    total: {
      status: 'partial',
      energy_kcal: { value: '400.0000', status: 'partial' },
      protein_g: { value: '0.0000', status: 'partial' },
      carbohydrates_g: { value: '68.0000', status: 'partial' },
      fat_g: { value: null, status: 'unavailable' },
    },
    per_serving: {
      status: 'partial',
      energy_kcal: { value: '200.0000', status: 'partial' },
      protein_g: { value: '0.0000', status: 'partial' },
      carbohydrates_g: { value: '34.0000', status: 'partial' },
      fat_g: { value: null, status: 'unavailable' },
    },
    for_target_servings: {
      status: 'partial',
      energy_kcal: { value: (400 * factor).toFixed(4), status: 'partial' },
      protein_g: { value: '0.0000', status: 'partial' },
      carbohydrates_g: { value: (68 * factor).toFixed(4), status: 'partial' },
      fat_g: { value: null, status: 'unavailable' },
    },
    issues: [
      {
        code: 'missing_unit_conversion',
        recipe_ingredient_id: 502,
        nutrients: ['energy_kcal', 'protein_g', 'carbohydrates_g', 'fat_g'],
        scopes: ['total', 'per_serving', 'for_target_servings'],
      },
    ],
  };
}

const DIETARY_CLASSIFICATION: RecipeDietaryClassificationPayload = {
  recipe_id: 77,
  properties: [
    {
      type: 'diet',
      code: 'vegan',
      status: 'present',
      incomplete: false,
      has_conflict: false,
      decisive_recipe_ingredient_ids: [501, 502],
      reasons: [],
    },
    {
      type: 'diet',
      code: 'vegetarian',
      status: 'present',
      incomplete: false,
      has_conflict: false,
      decisive_recipe_ingredient_ids: [501, 502],
      reasons: [],
    },
    {
      type: 'diet',
      code: 'pescatarian',
      status: 'unknown',
      incomplete: true,
      has_conflict: false,
      decisive_recipe_ingredient_ids: [502],
      reasons: [
        {
          kind: 'missing_assessment',
          status: 'unknown',
          property_code: 'pescatarian',
          source: null,
          recipe_ingredient_id: 502,
        },
      ],
    },
    {
      type: 'allergen',
      code: 'gluten',
      status: 'may_contain',
      incomplete: false,
      has_conflict: false,
      decisive_recipe_ingredient_ids: [501],
      reasons: [
        {
          kind: 'direct',
          status: 'may_contain',
          property_code: 'gluten',
          source: 'label:oats',
          recipe_ingredient_id: 501,
        },
      ],
    },
    {
      type: 'allergen',
      code: 'milk',
      status: 'unknown',
      incomplete: true,
      has_conflict: false,
      decisive_recipe_ingredient_ids: [502],
      reasons: [
        {
          kind: 'missing_assessment',
          status: 'unknown',
          property_code: 'milk',
          source: null,
          recipe_ingredient_id: 502,
        },
      ],
    },
  ],
};

const INCOMPATIBLE_PROFILE: RecipeCompatibilityPayload = {
  recipe_id: 77,
  status: 'incompatible',
  requirements: [
    {
      field: 'allergies',
      value: 'gluten',
      status: 'incompatible',
      reason: 'potential_presence',
      classification: DIETARY_CLASSIFICATION.properties[3],
      product_id: null,
      recipe_ingredient_ids: [501],
    },
  ],
  preferences: [{ field: 'diet_type', value: 'flexitarian', fulfilled: true }],
};

const COMPATIBLE_PROFILE: RecipeCompatibilityPayload = {
  recipe_id: 77,
  status: 'compatible',
  requirements: [
    {
      field: 'diet_type',
      value: 'vegan',
      status: 'compatible',
      reason: 'diet_satisfied',
      classification: DIETARY_CLASSIFICATION.properties[0],
      product_id: null,
      recipe_ingredient_ids: [501, 502],
    },
  ],
  preferences: [],
};

const USER_A: AuthUser = {
  id: 10,
  name: 'Anna',
  email: 'anna@mealmind.local',
  role: 'user',
  two_factor_enabled: false,
};

const USER_B: AuthUser = {
  id: 20,
  name: 'Jan',
  email: 'jan@mealmind.local',
  role: 'user',
  two_factor_enabled: false,
};

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

function LocationSearchProbe() {
  const location = useLocation();
  return <output data-testid="location-search">{location.search}</output>;
}

beforeEach(() => {
  mockAuthState = {
    isInitializing: false,
    isAuthenticated: false,
    user: null,
    sessionEpoch: 0,
  };
  resetApiAuth();
});

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
});

describe('Public Recipe Catalog (#50)', () => {
  it('allows guests to browse, filter, reset filters, and preserve URL filters across navigation', async () => {
    const listPayload: RecipeListPayload = {
      items: [PUBLIC_RECIPE],
      pagination: { page: 1, per_page: 12, total: 1, last_page: 1 },
    };

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.includes('/recipe-categories')) {
        return jsonResponse({ data: { items: CATEGORIES } });
      }
      if (url.includes('/recipes/public/tags')) {
        return jsonResponse({ data: { items: PUBLIC_TAGS } });
      }
      if (url.includes('/recipes/public')) {
        if (url.includes('q=brak')) {
          return jsonResponse({
            data: { items: [], pagination: { page: 1, per_page: 12, total: 0, last_page: 1 } },
          });
        }
        return jsonResponse({ data: listPayload });
      }
      if (url.endsWith('/recipes/77')) {
        return jsonResponse({ data: PUBLIC_RECIPE });
      }
      if (url.includes('/recipes/77/nutrition')) {
        return jsonResponse({ data: makeNutritionPayload(2) });
      }
      if (url.includes('/recipes/77/dietary-classification')) {
        return jsonResponse({ data: DIETARY_CLASSIFICATION });
      }

      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/catalog']}>
        <Routes>
          <Route
            path="/catalog"
            element={
              <>
                <PublicCatalogView />
                <LocationSearchProbe />
              </>
            }
          />
          <Route path="/catalog/:recipeId" element={<PublicRecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Publiczny katalog przepisów' }),
    ).toBeInTheDocument();
    expect(await screen.findByText('Owsianka z bananem')).toBeInTheDocument();

    // Guest requests must not send an Authorization header
    for (const [, init] of fetchMock.mock.calls) {
      const headers = (init?.headers ?? {}) as Record<string, string>;
      expect(headers.Authorization).toBeUndefined();
    }

    // Apply diet and category filters
    fireEvent.change(screen.getByLabelText('Dieta'), { target: { value: 'vegan' } });
    fireEvent.change(screen.getByLabelText('Kategoria'), { target: { value: '1' } });

    await waitFor(() => {
      expect(screen.getByTestId('location-search')).toHaveTextContent('category_id=1&diet=vegan');
    });

    // Navigate into public recipe details and come back preserving URL query parameters
    fireEvent.click(screen.getByRole('link', { name: 'Zobacz przepis' }));
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Owsianka z bananem' }),
    ).toBeInTheDocument();

    fireEvent.click(screen.getByRole('link', { name: '← Wróć do publicznego katalogu' }));
    await waitFor(() => {
      expect(screen.getByTestId('location-search')).toHaveTextContent('category_id=1&diet=vegan');
    });

    // Search returning empty state -> reset filters
    fireEvent.change(screen.getByLabelText('Szukaj po nazwie lub tagu'), {
      target: { value: 'brak' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Zastosuj' }));
    expect(await screen.findByText('Brak przepisów spełniających kryteria')).toBeInTheDocument();

    fireEvent.click(screen.getAllByRole('button', { name: 'Wyczyść filtry' })[0]);
    expect(await screen.findByText('Owsianka z bananem')).toBeInTheDocument();
    expect(screen.getByTestId('location-search')).toHaveTextContent('');
  });

  it('prevents stale earlier search responses from overwriting newer catalog results', async () => {
    let resolveSlowFirst!: (response: Response) => void;

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input);

      if (url.includes('/recipe-categories')) {
        return Promise.resolve(jsonResponse({ data: { items: CATEGORIES } }));
      }
      if (url.includes('/recipes/public/tags')) {
        return Promise.resolve(jsonResponse({ data: { items: [] } }));
      }
      if (url.includes('/recipes/public') && !url.includes('diet=vegan')) {
        return new Promise<Response>((resolve, reject) => {
          resolveSlowFirst = resolve;
          init?.signal?.addEventListener('abort', () => {
            reject(new DOMException('Aborted', 'AbortError'));
          });
        });
      }
      if (url.includes('/recipes/public') && url.includes('diet=vegan')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              items: [{ ...PUBLIC_RECIPE, title: 'Świeży wynik wegański' }],
              pagination: { page: 1, per_page: 12, total: 1, last_page: 1 },
            },
          }),
        );
      }

      return Promise.resolve(
        jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404),
      );
    });

    render(
      <MemoryRouter initialEntries={['/catalog']}>
        <Routes>
          <Route path="/catalog" element={<PublicCatalogView />} />
        </Routes>
      </MemoryRouter>,
    );

    // Trigger a newer request while the initial request is still pending
    fireEvent.change(screen.getByLabelText('Dieta'), { target: { value: 'vegan' } });

    expect(await screen.findByText('Świeży wynik wegański')).toBeInTheDocument();

    // Resolving the stale request must not overwrite the current result
    resolveSlowFirst(
      jsonResponse({
        data: {
          items: [{ ...PUBLIC_RECIPE, title: 'Stary wynik' }],
          pagination: { page: 1, per_page: 12, total: 1, last_page: 1 },
        },
      }),
    );

    await waitFor(() => {
      expect(screen.getByText('Świeży wynik wegański')).toBeInTheDocument();
      expect(screen.queryByText('Stary wynik')).not.toBeInTheDocument();
    });
  });

  it('synchronizes portion scaling with nutrition, distinguishes zero from missing data, and shows guest dietary classification', async () => {
    const scaledTo3: ScaledRecipePayload = {
      recipe_id: 77,
      base_servings: 2,
      target_servings: 3,
      factor: '1.500000',
      failure: null,
      ingredients: [
        {
          id: 501,
          position: 1,
          ingredient_id: 12,
          ingredient: { id: 12, name: 'Płatki owsiane', is_active: true },
          unit_id: 1,
          unit: { id: 1, code: 'g', name: 'Gram', symbol: 'g', dimension: 'mass' },
          source_quantity: '100.000000',
          scaled_quantity: '150.000000',
          source_ingredient_name: null,
          source_quantity_text: null,
          notes: 'Górskie',
          failure: null,
        },
        {
          id: 502,
          position: 2,
          ingredient_id: 13,
          ingredient: { id: 13, name: 'Sól morska', is_active: true },
          unit_id: 5,
          unit: { id: 5, code: 'pinch', name: 'Szczypta', symbol: 'szczypta', dimension: 'mass' },
          source_quantity: '1.000000',
          scaled_quantity: '1.500000',
          source_ingredient_name: null,
          source_quantity_text: null,
          notes: null,
          failure: null,
        },
      ],
    };

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.endsWith('/recipes/77')) {
        return jsonResponse({ data: PUBLIC_RECIPE });
      }
      if (url.includes('/recipes/77/scaled?servings=3')) {
        return jsonResponse({ data: scaledTo3 });
      }
      if (url.includes('/recipes/77/nutrition?servings=3')) {
        return jsonResponse({ data: makeNutritionPayload(3) });
      }
      if (url.includes('/recipes/77/nutrition')) {
        return jsonResponse({ data: makeNutritionPayload(2) });
      }
      if (url.includes('/recipes/77/dietary-classification')) {
        return jsonResponse({ data: DIETARY_CLASSIFICATION });
      }

      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    render(
      <MemoryRouter initialEntries={['/catalog/77']}>
        <Routes>
          <Route path="/catalog/:recipeId" element={<PublicRecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Owsianka z bananem' }),
    ).toBeInTheDocument();

    // Guest sees read-only details (no edit/delete buttons) and login prompt for personal compatibility
    expect(screen.queryByRole('link', { name: 'Edytuj' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Usuń przepis' })).not.toBeInTheDocument();
    expect(screen.getByText('Dostępne po zalogowaniu')).toBeInTheDocument();
    expect(fetchMock.mock.calls.some(([url]) => String(url).includes('/compatibility'))).toBe(
      false,
    );

    // Nutrition panel distinguishes real zero (0 g) from unavailable (Brak danych) and marks partial status
    expect(await screen.findByText('Niekompletne dane żywieniowe')).toBeInTheDocument();
    expect(screen.getAllByText('~ 0 g (częściowe)').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Brak danych').length).toBeGreaterThan(0);

    // Dietary classification shows confirmed diet, may_contain allergen, unknown diet, and safety disclaimer
    expect(await screen.findByText('Klasyfikacja dietetyczna i alergeny')).toBeInTheDocument();
    expect(screen.getByText('Może zawierać')).toBeInTheDocument();
    expect(screen.getByText('Nieznana zgodność')).toBeInTheDocument();
    expect(
      screen.getByText(/nie stanowi gwarancji bezpieczeństwa zdrowotnego/i),
    ).toBeInTheDocument();

    // Scaling servings from 2 -> 3 updates both ingredient quantities and synchronized nutrition breakdown
    fireEvent.click(screen.getByRole('button', { name: 'Zwiększ liczbę porcji' }));

    expect(await screen.findByText('150 g')).toBeInTheDocument();
    expect(await screen.findByText('Wybrane (3 porcje)')).toBeInTheDocument();
    expect(await screen.findByText('~ 600 kcal (częściowe)')).toBeInTheDocument();
  });

  it('shows personalized compatibility for authenticated users, clears it on logout, and isolates users', async () => {
    let activeToken: string | null = 'token-user-a';

    configureApiAuth({
      getAccessToken: () => activeToken,
      refreshAccessToken: async () => ({
        ok: false,
        error: { kind: 'api_error', message: 'Expired', status: 401, code: 'session_expired' },
        sessionInvalidated: true,
      }),
    });

    mockAuthState = {
      isInitializing: false,
      isAuthenticated: true,
      user: USER_A,
      sessionEpoch: 1,
    };

    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      const headers = (init?.headers ?? {}) as Record<string, string>;

      if (url.endsWith('/recipes/77')) {
        return jsonResponse({
          data: { ...PUBLIC_RECIPE, is_owner: headers.Authorization === 'Bearer token-user-a' },
        });
      }
      if (url.includes('/recipes/77/nutrition')) {
        return jsonResponse({ data: makeNutritionPayload(2) });
      }
      if (url.includes('/recipes/77/dietary-classification')) {
        return jsonResponse({ data: DIETARY_CLASSIFICATION });
      }
      if (url.includes('/recipes/77/compatibility')) {
        if (headers.Authorization === 'Bearer token-user-a') {
          return jsonResponse({ data: INCOMPATIBLE_PROFILE });
        }
        if (headers.Authorization === 'Bearer token-user-b') {
          return jsonResponse({ data: COMPATIBLE_PROFILE });
        }
        return jsonResponse(
          { error: { code: 'unauthenticated', message: 'Unauthenticated' } },
          401,
        );
      }

      return jsonResponse({ error: { code: 'not_found', message: 'Not found' } }, 404);
    });

    const { rerender } = render(
      <MemoryRouter initialEntries={['/catalog/77']}>
        <Routes>
          <Route path="/catalog/:recipeId" element={<PublicRecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    // Owner (User A) sees edit/delete actions and their own incompatibility reason + soft preference
    expect(await screen.findByRole('link', { name: 'Edytuj' })).toBeInTheDocument();
    expect((await screen.findAllByText('Niezgodny z Twoim profilem')).length).toBeGreaterThan(0);
    expect(
      screen.getByText(/Co najmniej jeden składnik może zawierać śladowe ilości/i),
    ).toBeInTheDocument();
    expect(screen.getByText('Spełniona')).toBeInTheDocument();

    // Logout immediately clears User A's personal compatibility and owner actions
    activeToken = null;
    mockAuthState = {
      isInitializing: false,
      isAuthenticated: false,
      user: null,
      sessionEpoch: 2,
    };

    rerender(
      <MemoryRouter initialEntries={['/catalog/77']}>
        <Routes>
          <Route path="/catalog/:recipeId" element={<PublicRecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect(await screen.findByText('Dostępne po zalogowaniu')).toBeInTheDocument();
    expect(screen.queryByText('Niezgodny z Twoim profilem')).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Edytuj' })).not.toBeInTheDocument();

    // Switching to User B loads User B's compatibility without edit controls
    activeToken = 'token-user-b';
    mockAuthState = {
      isInitializing: false,
      isAuthenticated: true,
      user: USER_B,
      sessionEpoch: 3,
    };

    rerender(
      <MemoryRouter initialEntries={['/catalog/77']}>
        <Routes>
          <Route path="/catalog/:recipeId" element={<PublicRecipeDetailView />} />
        </Routes>
      </MemoryRouter>,
    );

    expect((await screen.findAllByText('Zgodny z Twoim profilem')).length).toBeGreaterThan(0);
    expect(screen.queryByText('Niezgodny z Twoim profilem')).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Edytuj' })).not.toBeInTheDocument();
  });
});
