import type { RecipeListQuery, RecipeSort, RecipeVisibility, UnitDimension } from '../types/api';

const VALID_SORTS: ReadonlySet<RecipeSort> = new Set([
  'created_at',
  'updated_at',
  'title',
  'preparation_time_minutes',
]);

const VALID_VISIBILITIES: ReadonlySet<RecipeVisibility> = new Set(['private', 'public']);

export interface RecipeSortOption {
  value: string;
  label: string;
  sort: RecipeSort;
  direction: 'asc' | 'desc';
}

export const RECIPE_SORT_OPTIONS: readonly RecipeSortOption[] = [
  { value: 'created_at:desc', label: 'Najnowsze', sort: 'created_at', direction: 'desc' },
  { value: 'created_at:asc', label: 'Najstarsze', sort: 'created_at', direction: 'asc' },
  { value: 'updated_at:desc', label: 'Ostatnio zmieniane', sort: 'updated_at', direction: 'desc' },
  { value: 'title:asc', label: 'Nazwa (A–Z)', sort: 'title', direction: 'asc' },
  { value: 'title:desc', label: 'Nazwa (Z–A)', sort: 'title', direction: 'desc' },
  {
    value: 'preparation_time_minutes:asc',
    label: 'Czas przygotowania (najkrótszy)',
    sort: 'preparation_time_minutes',
    direction: 'asc',
  },
  {
    value: 'preparation_time_minutes:desc',
    label: 'Czas przygotowania (najdłuższy)',
    sort: 'preparation_time_minutes',
    direction: 'desc',
  },
];

/**
 * Formats a canonical decimal string from the backend (e.g. "250.000000" or
 * "0.250000") for Polish UI display without float rounding ("250", "0,25").
 */
export function formatQuantity(raw: string | null): string {
  if (raw === null) {
    return '';
  }

  const trimmed = raw.trim();
  if (trimmed === '') {
    return '';
  }

  if (!trimmed.includes('.')) {
    return trimmed;
  }

  const [integerPart, fractionPart] = trimmed.split('.');
  const cleanFraction = fractionPart.replace(/0+$/, '');

  return cleanFraction === '' ? integerPart : `${integerPart},${cleanFraction}`;
}

/**
 * Normalizes a backend decimal string for form input editing ("250.000000" -> "250",
 * "0.250000" -> "0.25").
 */
export function formatQuantityForInput(raw: string | null): string {
  if (raw === null) {
    return '';
  }

  const trimmed = raw.trim();
  if (!trimmed.includes('.')) {
    return trimmed;
  }

  const [integerPart, fractionPart] = trimmed.split('.');
  const cleanFraction = fractionPart.replace(/0+$/, '');

  return cleanFraction === '' ? integerPart : `${integerPart}.${cleanFraction}`;
}

export function formatPreparationTime(minutes: number | null): string {
  if (minutes === null) {
    return 'Nie podano';
  }

  if (minutes === 0) {
    return '0 min';
  }

  if (minutes < 60) {
    return `${minutes} min`;
  }

  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;

  return rest === 0 ? `${hours} godz.` : `${hours} godz. ${rest} min`;
}

export function formatServings(servings: number | null): string {
  if (servings === null) {
    return 'Nie podano';
  }

  if (servings === 1) {
    return '1 porcja';
  }

  const mod10 = servings % 10;
  const mod100 = servings % 100;

  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
    return `${servings} porcje`;
  }

  return `${servings} porcji`;
}

export function formatVisibilityLabel(visibility: RecipeVisibility): string {
  return visibility === 'public' ? 'Publiczny' : 'Prywatny';
}

export function formatUnitDimensionLabel(dimension: UnitDimension): string {
  switch (dimension) {
    case 'mass':
      return 'Masa';
    case 'volume':
      return 'Objętość';
    case 'count':
      return 'Ilość';
  }
}

export function formatFileSize(bytes: number): string {
  if (bytes < 1024) {
    return `${bytes} B`;
  }

  const kb = bytes / 1024;
  if (kb < 1024) {
    return `${kb.toFixed(1).replace('.', ',')} KB`;
  }

  return `${(kb / 1024).toFixed(2).replace('.', ',')} MB`;
}

export function parseRecipeListParams(searchParams: URLSearchParams): RecipeListQuery {
  const query: RecipeListQuery = {};

  const q = searchParams.get('q')?.trim();
  if (q) {
    query.q = q.slice(0, 100);
  }

  const categoryRaw = searchParams.get('category_id');
  if (categoryRaw && /^[1-9]\d*$/.test(categoryRaw)) {
    query.category_id = Number.parseInt(categoryRaw, 10);
  }

  const tag = searchParams.get('tag')?.trim();
  if (tag) {
    query.tag = tag.slice(0, 100);
  }

  const visibility = searchParams.get('visibility');
  if (visibility && VALID_VISIBILITIES.has(visibility as RecipeVisibility)) {
    query.visibility = visibility as RecipeVisibility;
  }

  const maxTimeRaw = searchParams.get('max_preparation_time');
  if (maxTimeRaw && /^\d+$/.test(maxTimeRaw)) {
    const parsed = Number.parseInt(maxTimeRaw, 10);
    if (parsed >= 0 && parsed <= 10080) {
      query.max_preparation_time = parsed;
    }
  }

  const sort = searchParams.get('sort');
  if (sort && VALID_SORTS.has(sort as RecipeSort)) {
    query.sort = sort as RecipeSort;
  }

  const direction = searchParams.get('direction');
  if (direction === 'asc' || direction === 'desc') {
    query.direction = direction;
  }

  const pageRaw = searchParams.get('page');
  if (pageRaw && /^[1-9]\d*$/.test(pageRaw)) {
    query.page = Number.parseInt(pageRaw, 10);
  }

  return query;
}

export function serializeRecipeListParams(query: RecipeListQuery): URLSearchParams {
  const params = new URLSearchParams();

  if (query.q && query.q.trim() !== '') {
    params.set('q', query.q.trim());
  }

  if (query.category_id !== undefined) {
    params.set('category_id', String(query.category_id));
  }

  if (query.tag && query.tag.trim() !== '') {
    params.set('tag', query.tag.trim());
  }

  if (query.visibility !== undefined) {
    params.set('visibility', query.visibility);
  }

  if (query.max_preparation_time !== undefined) {
    params.set('max_preparation_time', String(query.max_preparation_time));
  }

  if (query.sort !== undefined && query.sort !== 'created_at') {
    params.set('sort', query.sort);
  }

  if (query.direction !== undefined) {
    const defaultDir =
      query.sort === 'title' || query.sort === 'preparation_time_minutes' ? 'asc' : 'desc';
    if (query.direction !== defaultDir || (query.sort && query.sort !== 'created_at')) {
      params.set('direction', query.direction);
    }
  }

  if (query.page !== undefined && query.page > 1) {
    params.set('page', String(query.page));
  }

  return params;
}

export function getSelectedSortKey(query: RecipeListQuery): string {
  const sort = query.sort ?? 'created_at';
  const defaultDir = sort === 'title' || sort === 'preparation_time_minutes' ? 'asc' : 'desc';
  const direction = query.direction ?? defaultDir;

  return `${sort}:${direction}`;
}
