import type {
  ApiActionSuccessPayload,
  CreateRecipeRequestPayload,
  Ingredient,
  IngredientAlias,
  IngredientListPayload,
  IngredientNutrition,
  RecipeCategoryItem,
  RecipeDetail,
  RecipeImageMeta,
  RecipeIngredientItem,
  RecipeListPayload,
  RecipeListQuery,
  RecipeStepItem,
  RecipeSummary,
  RecipeTagItem,
  ScaledRecipeIngredientItem,
  ScaledRecipePayload,
  UnitDimension,
  UnitItem,
  UpdateRecipeRequestPayload,
} from '../types/api';
import { apiFetch, apiFetchBlob, type AuthenticatedCallOptions } from './apiClient';

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isNullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string';
}

function isNonNegativeInt(value: unknown): value is number {
  return typeof value === 'number' && Number.isInteger(value) && value >= 0;
}

function isPositiveInt(value: unknown): value is number {
  return typeof value === 'number' && Number.isInteger(value) && value >= 1;
}

function isUnitDimension(value: unknown): value is UnitDimension {
  return value === 'mass' || value === 'volume' || value === 'count';
}

function isUnitItem(value: unknown): value is UnitItem {
  return (
    isObject(value) &&
    isPositiveInt(value.id) &&
    typeof value.code === 'string' &&
    typeof value.name === 'string' &&
    typeof value.symbol === 'string' &&
    isUnitDimension(value.dimension) &&
    isNullableString(value.conversion_factor) &&
    typeof value.is_base === 'boolean' &&
    typeof value.is_active === 'boolean'
  );
}

function isRecipeCategoryItem(value: unknown): value is RecipeCategoryItem {
  return (
    isObject(value) &&
    isPositiveInt(value.id) &&
    typeof value.name === 'string' &&
    typeof value.slug === 'string' &&
    isNullableString(value.description)
  );
}

function isRecipeTagItem(value: unknown): value is RecipeTagItem {
  return (
    isObject(value) &&
    isPositiveInt(value.id) &&
    typeof value.name === 'string' &&
    typeof value.slug === 'string'
  );
}

function isRecipeImageMeta(value: unknown): value is RecipeImageMeta {
  return (
    isObject(value) &&
    typeof value.url === 'string' &&
    typeof value.mime_type === 'string' &&
    isPositiveInt(value.size_bytes) &&
    isPositiveInt(value.width) &&
    isPositiveInt(value.height) &&
    isNullableString(value.updated_at)
  );
}

function isRecipeIngredientItem(value: unknown): value is RecipeIngredientItem {
  if (!isObject(value)) {
    return false;
  }

  const ingredientValid =
    value.ingredient === null ||
    (isObject(value.ingredient) &&
      isPositiveInt(value.ingredient.id) &&
      typeof value.ingredient.name === 'string' &&
      typeof value.ingredient.is_active === 'boolean');

  const unitValid =
    value.unit === null ||
    (isObject(value.unit) &&
      isPositiveInt(value.unit.id) &&
      typeof value.unit.code === 'string' &&
      typeof value.unit.name === 'string' &&
      typeof value.unit.symbol === 'string' &&
      isUnitDimension(value.unit.dimension) &&
      typeof value.unit.is_base === 'boolean' &&
      typeof value.unit.is_active === 'boolean');

  const normalizedUnitValid =
    value.normalized_unit === null ||
    (isObject(value.normalized_unit) &&
      isPositiveInt(value.normalized_unit.id) &&
      typeof value.normalized_unit.code === 'string' &&
      typeof value.normalized_unit.name === 'string' &&
      typeof value.normalized_unit.symbol === 'string' &&
      isUnitDimension(value.normalized_unit.dimension));

  return (
    isPositiveInt(value.id) &&
    isPositiveInt(value.position) &&
    (value.ingredient_id === null || isPositiveInt(value.ingredient_id)) &&
    ingredientValid &&
    (value.unit_id === null || isPositiveInt(value.unit_id)) &&
    unitValid &&
    isNullableString(value.quantity) &&
    isNullableString(value.normalized_quantity) &&
    normalizedUnitValid &&
    typeof value.is_normalized === 'boolean' &&
    isNullableString(value.source_ingredient_name) &&
    isNullableString(value.source_quantity_text) &&
    isNullableString(value.notes)
  );
}

function isRecipeStepItem(value: unknown): value is RecipeStepItem {
  return (
    isObject(value) &&
    isPositiveInt(value.id) &&
    isPositiveInt(value.position) &&
    typeof value.instruction === 'string'
  );
}

function isRecipeSummary(value: unknown): value is RecipeSummary {
  return (
    isObject(value) &&
    isPositiveInt(value.id) &&
    (value.owner_type === 'user' || value.owner_type === 'system') &&
    typeof value.title === 'string' &&
    isNullableString(value.description) &&
    (value.preparation_time_minutes === null || isNonNegativeInt(value.preparation_time_minutes)) &&
    (value.servings === null || isPositiveInt(value.servings)) &&
    (value.visibility === 'private' || value.visibility === 'public') &&
    (value.source === 'manual' || value.source === 'themealdb') &&
    (value.category === null || isRecipeCategoryItem(value.category)) &&
    Array.isArray(value.tags) &&
    value.tags.every(isRecipeTagItem) &&
    (value.image === null || isRecipeImageMeta(value.image)) &&
    isNonNegativeInt(value.ingredients_count) &&
    isNonNegativeInt(value.steps_count) &&
    isNullableString(value.created_at) &&
    isNullableString(value.updated_at)
  );
}

function isRecipeDetail(value: unknown): value is RecipeDetail {
  if (!isRecipeSummary(value)) {
    return false;
  }

  const record = value as unknown as Record<string, unknown>;

  return (
    Array.isArray(record.ingredients) &&
    record.ingredients.every(isRecipeIngredientItem) &&
    Array.isArray(record.steps) &&
    record.steps.every(isRecipeStepItem)
  );
}

function isRecipeListPayload(value: unknown): value is RecipeListPayload {
  if (!isObject(value) || !Array.isArray(value.items) || !isObject(value.pagination)) {
    return false;
  }

  const { page, per_page, total, last_page } = value.pagination;

  return (
    value.items.every(isRecipeSummary) && [page, per_page, total, last_page].every(isNonNegativeInt)
  );
}

function isScaledIngredientItem(value: unknown): value is ScaledRecipeIngredientItem {
  if (!isObject(value)) {
    return false;
  }

  const ingredientValid =
    value.ingredient === null ||
    (isObject(value.ingredient) &&
      isPositiveInt(value.ingredient.id) &&
      typeof value.ingredient.name === 'string' &&
      typeof value.ingredient.is_active === 'boolean');

  const unitValid =
    value.unit === null ||
    (isObject(value.unit) &&
      isPositiveInt(value.unit.id) &&
      typeof value.unit.code === 'string' &&
      typeof value.unit.name === 'string' &&
      typeof value.unit.symbol === 'string' &&
      isUnitDimension(value.unit.dimension));

  return (
    isPositiveInt(value.id) &&
    isPositiveInt(value.position) &&
    (value.ingredient_id === null || isPositiveInt(value.ingredient_id)) &&
    ingredientValid &&
    (value.unit_id === null || isPositiveInt(value.unit_id)) &&
    unitValid &&
    isNullableString(value.source_quantity) &&
    isNullableString(value.scaled_quantity) &&
    isNullableString(value.source_ingredient_name) &&
    isNullableString(value.source_quantity_text) &&
    isNullableString(value.notes) &&
    (value.failure === null ||
      value.failure === 'missing_quantity' ||
      value.failure === 'result_out_of_range')
  );
}

function isScaledRecipePayload(value: unknown): value is ScaledRecipePayload {
  return (
    isObject(value) &&
    isPositiveInt(value.recipe_id) &&
    (value.base_servings === null || isPositiveInt(value.base_servings)) &&
    isPositiveInt(value.target_servings) &&
    isNullableString(value.factor) &&
    (value.failure === null || value.failure === 'missing_servings') &&
    Array.isArray(value.ingredients) &&
    value.ingredients.every(isScaledIngredientItem)
  );
}

function isActionSuccess(value: unknown): value is ApiActionSuccessPayload {
  return isObject(value) && value.success === true;
}

function isIngredientAlias(value: unknown): value is IngredientAlias {
  return isObject(value) && typeof value.name === 'string' && isNullableString(value.locale);
}

function isIngredientNutrition(value: unknown): value is IngredientNutrition {
  return (
    isObject(value) &&
    isNullableString(value.energy_kcal) &&
    isNullableString(value.protein_g) &&
    isNullableString(value.carbohydrates_g) &&
    isNullableString(value.fat_g)
  );
}

function isCatalogIngredient(value: unknown): value is Ingredient {
  return (
    isObject(value) &&
    isNonNegativeInt(value.id) &&
    typeof value.name === 'string' &&
    Array.isArray(value.aliases) &&
    value.aliases.every(isIngredientAlias) &&
    typeof value.is_active === 'boolean' &&
    typeof value.origin === 'string' &&
    isNullableString(value.nutrition_source) &&
    (value.nutrition === null || isIngredientNutrition(value.nutrition)) &&
    (value.nutrition_status === 'complete' ||
      value.nutrition_status === 'partial' ||
      value.nutrition_status === 'missing')
  );
}

function isIngredientListPayload(value: unknown): value is IngredientListPayload {
  if (!isObject(value) || !Array.isArray(value.items) || !isObject(value.pagination)) {
    return false;
  }

  const { page, per_page, total, last_page } = value.pagination;

  return (
    value.items.every(isCatalogIngredient) &&
    [page, per_page, total, last_page].every(isNonNegativeInt)
  );
}

export function listUnits(dimension?: UnitDimension, options?: AuthenticatedCallOptions) {
  const query = dimension ? `?dimension=${encodeURIComponent(dimension)}` : '';

  return apiFetch<{ items: UnitItem[] }>(`/units${query}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: (value): value is { items: UnitItem[] } =>
      isObject(value) && Array.isArray(value.items) && value.items.every(isUnitItem),
    ...options,
  });
}

export function listRecipeCategories(options?: AuthenticatedCallOptions) {
  return apiFetch<{ items: RecipeCategoryItem[] }>('/recipe-categories', {
    method: 'GET',
    auth: 'bearer',
    validateData: (value): value is { items: RecipeCategoryItem[] } =>
      isObject(value) && Array.isArray(value.items) && value.items.every(isRecipeCategoryItem),
    ...options,
  });
}

export function listRecipeTags(q?: string, limit = 30, options?: AuthenticatedCallOptions) {
  const params = new URLSearchParams();
  if (q && q.trim().length > 0) {
    params.set('q', q.trim());
  }
  params.set('limit', String(limit));

  return apiFetch<{ items: RecipeTagItem[] }>(`/recipe-tags?${params.toString()}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: (value): value is { items: RecipeTagItem[] } =>
      isObject(value) && Array.isArray(value.items) && value.items.every(isRecipeTagItem),
    ...options,
  });
}

export function searchCatalogIngredients(
  q: string,
  perPage = 15,
  options?: AuthenticatedCallOptions,
) {
  const params = new URLSearchParams();
  if (q.trim().length > 0) {
    params.set('q', q.trim());
  }
  params.set('per_page', String(perPage));

  return apiFetch<IngredientListPayload>(`/ingredients?${params.toString()}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isIngredientListPayload,
    ...options,
  });
}

export function listMyRecipes(query: RecipeListQuery = {}, options?: AuthenticatedCallOptions) {
  const params = new URLSearchParams();

  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== '') {
      params.set(key, String(value));
    }
  }

  const search = params.toString();

  return apiFetch<RecipeListPayload>(`/recipes${search ? `?${search}` : ''}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isRecipeListPayload,
    ...options,
  });
}

export function getRecipe(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<RecipeDetail>(`/recipes/${id}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isRecipeDetail,
    ...options,
  });
}

export function createRecipe(
  payload: CreateRecipeRequestPayload,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<RecipeDetail>('/recipes', {
    method: 'POST',
    auth: 'bearer',
    body: payload,
    validateData: isRecipeDetail,
    ...options,
  });
}

export function updateRecipe(
  id: number,
  payload: UpdateRecipeRequestPayload,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<RecipeDetail>(`/recipes/${id}`, {
    method: 'PATCH',
    auth: 'bearer',
    body: payload,
    validateData: isRecipeDetail,
    ...options,
  });
}

export function deleteRecipe(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<ApiActionSuccessPayload>(`/recipes/${id}`, {
    method: 'DELETE',
    auth: 'bearer',
    validateData: isActionSuccess,
    ...options,
  });
}

export function getScaledRecipe(
  id: number,
  targetServings: number,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<ScaledRecipePayload>(
    `/recipes/${id}/scaled?servings=${encodeURIComponent(String(targetServings))}`,
    {
      method: 'GET',
      auth: 'bearer',
      validateData: isScaledRecipePayload,
      ...options,
    },
  );
}

export function uploadRecipeImage(id: number, file: File, options?: AuthenticatedCallOptions) {
  const formData = new FormData();
  formData.append('image', file);

  return apiFetch<RecipeImageMeta>(`/recipes/${id}/image`, {
    method: 'POST',
    auth: 'bearer',
    body: formData,
    timeoutMs: 30_000,
    validateData: isRecipeImageMeta,
    ...options,
  });
}

export function deleteRecipeImage(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<ApiActionSuccessPayload>(`/recipes/${id}/image`, {
    method: 'DELETE',
    auth: 'bearer',
    validateData: isActionSuccess,
    ...options,
  });
}

export function fetchRecipeImageBlob(recipeId: number, options?: AuthenticatedCallOptions) {
  return apiFetchBlob(`/recipes/${recipeId}/image`, options);
}
