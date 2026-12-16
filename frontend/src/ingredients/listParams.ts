import type { AdminIngredientListQuery } from '../types/api';

export const SEARCH_MAX_LENGTH = 100;

const MAX_PAGE = 1_000_000;

export const SORT_OPTIONS = [
  { value: 'name:asc', label: 'Nazwa A–Z' },
  { value: 'name:desc', label: 'Nazwa Z–A' },
  { value: 'created_at:desc', label: 'Ostatnio dodane' },
  { value: 'created_at:asc', label: 'Najdawniej dodane' },
  { value: 'updated_at:desc', label: 'Ostatnio zmienione' },
  { value: 'updated_at:asc', label: 'Najdawniej zmienione' },
] as const;

export const DEFAULT_SORT = 'name:asc';

function oneOf<T extends string>(value: string | null, allowed: readonly T[]): T | undefined {
  return allowed.find((item) => item === value);
}

/** Reads the list filters from the address bar; unsupported values are ignored. */
export function readListQuery(params: URLSearchParams): AdminIngredientListQuery {
  const page = Number(params.get('page') ?? '1');
  const sort = oneOf(
    params.get('order'),
    SORT_OPTIONS.map((option) => option.value),
  );
  const [field, direction] = (sort ?? DEFAULT_SORT).split(':') as [
    AdminIngredientListQuery['sort'],
    AdminIngredientListQuery['direction'],
  ];

  return {
    q: (params.get('q') ?? '').slice(0, SEARCH_MAX_LENGTH) || undefined,
    page: Number.isInteger(page) && page >= 1 && page <= MAX_PAGE ? page : 1,
    sort: field,
    direction,
    is_active: oneOf(params.get('is_active'), ['true', 'false'] as const),
    source: oneOf(params.get('source'), ['usda_fdc', 'manual'] as const),
    nutrition_status: oneOf(params.get('nutrition_status'), [
      'complete',
      'partial',
      'missing',
    ] as const),
  };
}
