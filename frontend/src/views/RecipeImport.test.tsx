import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  buildUpdateRecipePayload,
  createDraftFromRecipe,
  validateRecipeDraft,
} from '../recipes/form';
import { RecipeSourcePanel } from '../recipes/RecipeSourcePanel';
import { configureApiAuth, resetApiAuth } from '../services/apiClient';
import type { RecipeDetail, RecipeProvenance } from '../types/api';
import { RecipeImportView } from './RecipeImportView';

const PROVENANCE: RecipeProvenance = {
  name: 'TheMealDB',
  url: 'https://www.themealdb.com/meal/52772',
  external_id: '52772',
  source_url: 'javascript:alert(1)',
  category: 'Chicken',
  area: 'Japanese',
  meal_role: 'main',
  image: { attribution: 'TheMealDB', license: null, source_url: null },
};

const IMPORTED: RecipeDetail = {
  id: 7,
  owner_type: 'user',
  title: 'Teriyaki',
  description: null,
  preparation_time_minutes: null,
  servings: null,
  visibility: 'private',
  source: 'themealdb',
  category: null,
  tags: [],
  image: null,
  ingredients_count: 1,
  steps_count: 1,
  created_at: '2026-12-31T10:00:00Z',
  updated_at: '2026-12-31T10:00:00Z',
  ingredients: [
    {
      id: 11,
      position: 1,
      ingredient_id: null,
      ingredient: null,
      unit_id: null,
      unit: null,
      quantity: null,
      normalized_quantity: null,
      normalized_unit: null,
      is_normalized: false,
      source_ingredient_name: 'Mystery salt',
      source_quantity_text: 'To taste',
      notes: null,
    },
  ],
  steps: [{ id: 1, position: 1, instruction: 'Mix.' }],
  provenance: PROVENANCE,
  missing: {
    servings: true,
    preparation_time: true,
    ingredient_ids: [11],
    quantity_ids: [11],
    unit_ids: [11],
  },
};

function json(data: unknown, status = 200): Response {
  return new Response(JSON.stringify({ data }), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

function searchResult(myRecipeId: number | null) {
  return {
    items: [
      {
        external_id: '52772',
        title: 'Teriyaki',
        category: 'Chicken',
        area: 'Japanese',
        catalog_recipe_id: null,
        my_recipe_id: myRecipeId,
      },
    ],
  };
}

async function searchFor(term: string) {
  render(
    <MemoryRouter>
      <RecipeImportView />
    </MemoryRouter>,
  );
  fireEvent.change(screen.getByLabelText(/Nazwa przepisu/), { target: { value: term } });
  fireEvent.click(screen.getByRole('button', { name: 'Szukaj' }));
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

describe('TheMealDB import (#52)', () => {
  it('searches, starts the import and follows the task to the own recipe', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.includes('/themealdb/meals')) {
        return json(searchResult(null));
      }

      if (url.includes('/recipe-imports')) {
        return json({ id: 'task-1', status: 'queued' }, 202);
      }

      return json({
        id: 'task-1',
        status: 'succeeded',
        result: { recipe_id: 7, already_exists: false },
      });
    });

    await searchFor('teriyaki');
    fireEvent.click(await screen.findByRole('button', { name: 'Importuj: Teriyaki' }));

    expect(await screen.findByRole('link', { name: 'Otwórz mój przepis' })).toHaveAttribute(
      'href',
      '/recipes/7',
    );
    expect(screen.getByRole('link', { name: 'Uzupełnij dane' })).toHaveAttribute(
      'href',
      '/recipes/7/edit',
    );
    expect(fetchMock.mock.calls.some(([url]) => String(url).includes('/tasks/task-1'))).toBe(true);
  });

  it('shows the failure of an import task', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.includes('/themealdb/meals')) {
        return json(searchResult(null));
      }

      return url.includes('/recipe-imports')
        ? json({ id: 'task-1', status: 'queued' }, 202)
        : json({
            id: 'task-1',
            status: 'failed',
            error: { code: 'not_found', message: 'internal text' },
          });
    });

    await searchFor('teriyaki');
    fireEvent.click(await screen.findByRole('button', { name: 'Importuj: Teriyaki' }));

    expect(await screen.findByText(/nie ma już przepisu/)).toBeInTheDocument();
    expect(screen.queryByText('internal text')).not.toBeInTheDocument();
  });

  it('keeps the import visible across searches and resumes it after the time limit', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    let finished = false;
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.includes('/themealdb/meals')) {
        return json(url.includes('soup') ? { items: [] } : searchResult(null));
      }

      if (url.includes('/recipe-imports')) {
        return json({ id: 'task-1', status: 'queued' }, 202);
      }

      return json(
        finished
          ? { id: 'task-1', status: 'succeeded', result: { recipe_id: 7, already_exists: false } }
          : { id: 'task-1', status: 'running' },
      );
    });

    try {
      await searchFor('teriyaki');
      fireEvent.click(await screen.findByRole('button', { name: 'Importuj: Teriyaki' }));
      expect(await screen.findByText('Importowanie przepisu…')).toBeInTheDocument();

      fireEvent.change(screen.getByLabelText(/Nazwa przepisu/), { target: { value: 'soup' } });
      fireEvent.click(screen.getByRole('button', { name: 'Szukaj' }));
      expect(await screen.findByText(/Nie znaleziono przepisów/)).toBeInTheDocument();
      expect(screen.getByText('Importowanie przepisu…')).toBeInTheDocument();

      await act(() => vi.advanceTimersByTimeAsync(121_000));
      finished = true;
      fireEvent.click(screen.getByRole('button', { name: 'Sprawdź ponownie' }));

      expect(await screen.findByRole('link', { name: 'Otwórz mój przepis' })).toHaveAttribute(
        'href',
        '/recipes/7',
      );
      expect(
        fetchMock.mock.calls.filter(([url]) => String(url).includes('/recipe-imports')),
      ).toHaveLength(1);
    } finally {
      vi.useRealTimers();
    }
  });

  it('does not let another import replace a task that timed out', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    let finished = false;
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);

      if (url.includes('/themealdb/meals')) {
        return json(
          url.includes('curry')
            ? {
                items: [
                  {
                    external_id: '52773',
                    title: 'Curry',
                    category: 'Chicken',
                    area: 'Indian',
                    catalog_recipe_id: null,
                    my_recipe_id: null,
                  },
                ],
              }
            : searchResult(null),
        );
      }

      if (url.includes('/recipe-imports')) {
        return json({ id: 'task-1', status: 'queued' }, 202);
      }

      return json(
        finished
          ? { id: 'task-1', status: 'succeeded', result: { recipe_id: 7, already_exists: false } }
          : { id: 'task-1', status: 'running' },
      );
    });

    try {
      await searchFor('teriyaki');
      fireEvent.click(await screen.findByRole('button', { name: 'Importuj: Teriyaki' }));
      expect(await screen.findByText('Importowanie przepisu…')).toBeInTheDocument();

      await act(() => vi.advanceTimersByTimeAsync(121_000));
      expect(screen.getByRole('button', { name: 'Sprawdź ponownie' })).toBeInTheDocument();

      // Another recipe is found, but it cannot be imported over the pending task.
      fireEvent.change(screen.getByLabelText(/Nazwa przepisu/), { target: { value: 'curry' } });
      fireEvent.click(screen.getByRole('button', { name: 'Szukaj' }));
      const other = await screen.findByRole('button', { name: 'Importuj: Curry' });
      expect(other).toBeDisabled();

      fireEvent.click(other);
      expect(screen.getByRole('button', { name: 'Sprawdź ponownie' })).toBeInTheDocument();

      finished = true;
      fireEvent.click(screen.getByRole('button', { name: 'Sprawdź ponownie' }));

      expect(await screen.findByRole('link', { name: 'Otwórz mój przepis' })).toHaveAttribute(
        'href',
        '/recipes/7',
      );
      expect(
        fetchMock.mock.calls.filter(([url]) => String(url).includes('/recipe-imports')),
      ).toHaveLength(1);
      expect(
        fetchMock.mock.calls.filter(([url]) => String(url).includes('/tasks/task-1')).length,
      ).toBeGreaterThan(0);
    } finally {
      vi.useRealTimers();
    }
  });

  it('links to an existing copy instead of importing again', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async () => json(searchResult(3)));

    await searchFor('teriyaki');

    expect(
      await screen.findByRole('link', { name: 'Otwórz mój przepis: Teriyaki' }),
    ).toHaveAttribute('href', '/recipes/3');
    expect(screen.queryByRole('button', { name: /Importuj:/ })).not.toBeInTheDocument();
  });

  it('does not search for a single character', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch');

    await searchFor('a');

    await waitFor(() => expect(screen.getByText(/co najmniej 2 znaki/)).toBeInTheDocument());
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('shows attribution and missing data, and follows only web links', () => {
    render(
      <MemoryRouter>
        <RecipeSourcePanel recipe={IMPORTED} provenance={PROVENANCE} canEdit canImport={false} />
      </MemoryRouter>,
    );

    expect(screen.getByRole('link', { name: 'TheMealDB' })).toHaveAttribute('href', PROVENANCE.url);
    expect(screen.queryByRole('link', { name: 'strona autora przepisu' })).not.toBeInTheDocument();
    expect(screen.getByText(/nie potwierdza licencji/)).toBeInTheDocument();
    expect(screen.getByText('produkt z katalogu: Mystery salt')).toBeInTheDocument();
    expect(screen.getByText('liczba porcji')).toBeInTheDocument();
  });

  it('keeps unknown values unknown when editing and lets the user fill them in', () => {
    const draft = createDraftFromRecipe(IMPORTED);

    expect(draft.servings).toBe('');
    expect(validateRecipeDraft(draft)).toEqual({});

    const unchanged = buildUpdateRecipePayload(draft);
    expect(unchanged).not.toHaveProperty('servings');
    expect(unchanged.ingredients?.[0]).toMatchObject({
      id: 11,
      ingredient_id: null,
      unit_id: null,
      quantity: null,
      source_quantity_text: 'To taste',
    });

    const completed = buildUpdateRecipePayload({
      ...draft,
      servings: '4',
      ingredients: [{ ...draft.ingredients[0], ingredientId: 5, unitId: '1', quantity: '2,5' }],
    });
    expect(completed.servings).toBe(4);
    expect(completed.ingredients?.[0]).toMatchObject({
      id: 11,
      ingredient_id: 5,
      unit_id: 1,
      quantity: '2.5',
      source_ingredient_name: 'Mystery salt',
    });
  });
});
