import type {
  DietaryPropertyStatus,
  DietaryPropertyType,
  PublicRecipeDietFilter,
  PublicRecipeListQuery,
  PublicRecipeSort,
  RecipeCompatibilityStatus,
  RecipeListQuery,
  RecipeNutritionStatus,
  RecipeOwnerType,
  RecipeSort,
  RecipeSource,
  RecipeVisibility,
  UnitDimension,
} from '../types/api';

const VALID_SORTS: ReadonlySet<RecipeSort> = new Set([
  'created_at',
  'updated_at',
  'title',
  'preparation_time_minutes',
]);

const VALID_PUBLIC_SORTS: ReadonlySet<PublicRecipeSort> = new Set([
  'created_at',
  'title',
  'preparation_time_minutes',
]);

const VALID_VISIBILITIES: ReadonlySet<RecipeVisibility> = new Set(['private', 'public']);

const VALID_PUBLIC_DIETS: ReadonlySet<PublicRecipeDietFilter> = new Set([
  'vegan',
  'vegetarian',
  'pescatarian',
]);

export interface RecipeSortOption {
  value: string;
  label: string;
  sort: RecipeSort;
  direction: 'asc' | 'desc';
}

export interface PublicRecipeSortOption {
  value: string;
  label: string;
  sort: PublicRecipeSort;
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

export const PUBLIC_RECIPE_SORT_OPTIONS: readonly PublicRecipeSortOption[] = [
  { value: 'created_at:desc', label: 'Najnowsze', sort: 'created_at', direction: 'desc' },
  { value: 'created_at:asc', label: 'Najstarsze', sort: 'created_at', direction: 'asc' },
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

export const PUBLIC_DIET_OPTIONS: readonly { value: PublicRecipeDietFilter; label: string }[] = [
  { value: 'vegan', label: 'Wegańska' },
  { value: 'vegetarian', label: 'Wegetariańska' },
  { value: 'pescatarian', label: 'Peskatariańska' },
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

/**
 * Formats a 4-decimal backend nutrition value while preserving exact zeros
 * (`"0.0000"` -> `"0"`) and keeping small positive values distinguishable from zero.
 */
export function formatNutrientValue(raw: string | null): string | null {
  if (raw === null) {
    return null;
  }

  const trimmed = raw.trim();
  if (trimmed === '') {
    return null;
  }

  if (/^0(?:\.0+)?$/.test(trimmed)) {
    return '0';
  }

  const numeric = Number(trimmed);
  if (Number.isFinite(numeric) && numeric >= 0.1) {
    const rounded = numeric.toFixed(1);
    return rounded.endsWith('.0') ? rounded.slice(0, -2) : rounded.replace('.', ',');
  }

  return formatQuantity(trimmed);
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

export function formatRecipeOriginLabel(source: RecipeSource, ownerType: RecipeOwnerType): string {
  if (source === 'themealdb') {
    return 'Import z TheMealDB';
  }

  if (ownerType === 'system') {
    return 'Katalog MealMind';
  }

  return 'Przepis społeczności';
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

export function formatNutritionStatusLabel(status: RecipeNutritionStatus): string {
  switch (status) {
    case 'complete':
      return 'Dane kompletne';
    case 'partial':
      return 'Dane częściowe';
    case 'unavailable':
      return 'Brak danych';
  }
}

export function formatNutritionIssueLabel(code: string): string {
  switch (code) {
    case 'no_ingredients':
      return 'Przepis nie zawiera jeszcze żadnych składników.';
    case 'missing_servings':
      return 'Nie określono bazowej liczby porcji — wartości na porcję i dla wybranej liczby porcji są niedostępne.';
    case 'missing_ingredient':
      return 'Część składników opisowych nie jest powiązana z produktem katalogowym.';
    case 'missing_nutrition':
      return 'Co najmniej jeden produkt w przepisie nie ma zapisanych wartości odżywczych.';
    case 'missing_nutrient':
      return 'W katalogu brakuje części wartości makroskładników dla jednego lub więcej produktów.';
    case 'missing_quantity':
      return 'Co najmniej jeden składnik nie ma podanej ilości liczbowej.';
    case 'missing_unit':
      return 'Co najmniej jeden składnik nie ma przypisanej jednostki miary.';
    case 'incompatible_units':
      return 'Jednostki jednego ze składników nie można przeliczyć na gramy.';
    case 'missing_density':
      return 'Brak gęstości produktu (g/ml) potrzebnej do przeliczenia jednostki objętości na gramy.';
    case 'missing_unit_conversion':
      return 'Brak przelicznika jednostki na gramy dla jednego ze składników.';
    case 'result_out_of_range':
      return 'Przeliczona ilość składnika przekracza dopuszczalny zakres obliczeń.';
    default:
      return 'Nie udało się uwzględnić pełnych danych jednego ze składników.';
  }
}

const DIETARY_CODE_LABELS: Readonly<Record<string, string>> = {
  vegan: 'Wegańska',
  vegetarian: 'Wegetariańska',
  pescatarian: 'Peskatariańska',
  omnivore: 'Wszystkożerna',
  flexitarian: 'Fleksitariańska',
  gluten: 'Gluten',
  milk: 'Mleko',
  eggs: 'Jaja',
  peanuts: 'Orzeszki ziemne',
  tree_nuts: 'Orzechy',
  soy: 'Soja',
  fish: 'Ryby',
  crustaceans: 'Skorupiaki',
  molluscs: 'Mięczaki',
  sesame: 'Sezam',
  celery: 'Seler',
  mustard: 'Gorczyca',
  lupin: 'Łubin',
  sulphites: 'Dwutlenek siarki i siarczyny',
  lactose: 'Laktoza',
  fructose: 'Fruktoza',
  sorbitol: 'Sorbitol',
  beef: 'Wołowina',
  pork: 'Wieprzowina',
  alcohol: 'Alkohol',
  added_sugar: 'Dodany cukier',
  processed_food: 'Żywność przetworzona',
};

export function formatDietaryCodeLabel(code: string): string {
  return DIETARY_CODE_LABELS[code] ?? code.replace(/_/g, ' ');
}

export function formatDietaryStatusLabel(
  type: DietaryPropertyType,
  status: DietaryPropertyStatus,
): string {
  if (type === 'diet') {
    switch (status) {
      case 'present':
        return 'Zgodny';
      case 'absent':
        return 'Niezgodny';
      case 'may_contain':
      case 'unknown':
        return 'Nieznana zgodność';
    }
  }

  switch (status) {
    case 'present':
      return 'Obecny';
    case 'absent':
      return 'Potwierdzony brak';
    case 'may_contain':
      return 'Może zawierać';
    case 'unknown':
      return 'Brak pełnych danych';
  }
}

export function formatCompatibilityStatusLabel(status: RecipeCompatibilityStatus): string {
  switch (status) {
    case 'compatible':
      return 'Zgodny z Twoim profilem';
    case 'incompatible':
      return 'Niezgodny z Twoim profilem';
    case 'unknown':
      return 'Nieznana zgodność z profilem';
  }
}

export function formatCompatibilityFieldLabel(
  field: 'diet_type' | 'allergies' | 'intolerances' | 'food_restrictions' | 'food_preferences',
): string {
  switch (field) {
    case 'diet_type':
      return 'Dieta';
    case 'allergies':
      return 'Alergia';
    case 'intolerances':
      return 'Nietolerancja';
    case 'food_restrictions':
      return 'Ograniczenie';
    case 'food_preferences':
      return 'Preferencja';
  }
}

export function formatCompatibilityReasonLabel(reason: string): string {
  switch (reason) {
    case 'diet_satisfied':
      return 'Wszystkie składniki mają potwierdzoną zgodność z wybraną dietą.';
    case 'diet_not_satisfied':
      return 'Co najmniej jeden składnik nie spełnia wymagań wybranej diety.';
    case 'confirmed_presence':
      return 'Wykryto potwierdzoną obecność składnika lub czynnika w przepisie.';
    case 'confirmed_absence':
      return 'Potwierdzono brak tego alergenu lub czynnika we wszystkich składnikach.';
    case 'potential_presence':
      return 'Co najmniej jeden składnik może zawierać śladowe ilości tego czynnika.';
    case 'restricted_product_present':
      return 'Przepis zawiera wykluczony produkt z Twojej listy ograniczeń.';
    case 'restricted_product_absent':
      return 'Wykluczony produkt nie występuje na liście składników.';
    case 'incomplete_product_data':
      return 'Przepis zawiera niepowiązane składniki opisowe lub nie ma pełnej listy produktów.';
    case 'inconclusive_classification':
      return 'Brak wystarczających lub spójnych danych klasyfikacyjnych dla części składników.';
    case 'missing_classification':
      return 'Brak klasyfikacji tej właściwości w słowniku dietetycznym.';
    case 'unrecognized_requirement':
      return 'Wymaganie z profilu nie zostało dopasowane do słownika dietetycznego ani produktu w katalogu.';
    case 'ambiguous_product':
      return 'Nazwa ograniczenia pasuje do więcej niż jednego produktu w katalogu.';
    default:
      return 'Wynik na podstawie dostępnych danych składników.';
  }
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

export function parsePublicRecipeListParams(searchParams: URLSearchParams): PublicRecipeListQuery {
  const query: PublicRecipeListQuery = {};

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

  const maxTimeRaw = searchParams.get('max_preparation_time');
  if (maxTimeRaw && /^\d+$/.test(maxTimeRaw)) {
    const parsed = Number.parseInt(maxTimeRaw, 10);
    if (parsed >= 0 && parsed <= 10080) {
      query.max_preparation_time = parsed;
    }
  }

  const diet = searchParams.get('diet');
  if (diet && VALID_PUBLIC_DIETS.has(diet as PublicRecipeDietFilter)) {
    query.diet = diet as PublicRecipeDietFilter;
  }

  const sort = searchParams.get('sort');
  if (sort && VALID_PUBLIC_SORTS.has(sort as PublicRecipeSort)) {
    query.sort = sort as PublicRecipeSort;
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

export function serializePublicRecipeListParams(query: PublicRecipeListQuery): URLSearchParams {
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

  if (query.max_preparation_time !== undefined) {
    params.set('max_preparation_time', String(query.max_preparation_time));
  }

  if (query.diet !== undefined) {
    params.set('diet', query.diet);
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

export function getSelectedPublicSortKey(query: PublicRecipeListQuery): string {
  const sort = query.sort ?? 'created_at';
  const defaultDir = sort === 'title' || sort === 'preparation_time_minutes' ? 'asc' : 'desc';
  const direction = query.direction ?? defaultDir;

  return `${sort}:${direction}`;
}
