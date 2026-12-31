import type {
  ApiActionSuccessPayload,
  CreateRecipeRequestPayload,
  DietaryClassificationReason,
  DietaryPropertyClassification,
  DietaryPropertyStatus,
  DietaryPropertyType,
  Ingredient,
  IngredientAlias,
  IngredientListPayload,
  IngredientNutrition,
  PublicRecipeListQuery,
  RecipeCategoryItem,
  RecipeCompatibilityPayload,
  RecipeCompatibilityPreference,
  RecipeCompatibilityRequirement,
  RecipeCompatibilityStatus,
  RecipeDetail,
  RecipeDietaryClassificationPayload,
  RecipeImageMeta,
  RecipeIngredientItem,
  RecipeListPayload,
  RecipeListQuery,
  RecipeNutritionBreakdown,
  RecipeNutritionIssue,
  RecipeNutritionPayload,
  RecipeNutritionStatus,
  RecipeNutritionValue,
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

function isRecipeProvenance(value: unknown): boolean {
  if (!isObject(value)) {
    return false;
  }

  const image = value.image;

  return (
    typeof value.name === 'string' &&
    typeof value.url === 'string' &&
    typeof value.external_id === 'string' &&
    isNullableString(value.source_url) &&
    isNullableString(value.category) &&
    isNullableString(value.area) &&
    isNullableString(value.meal_role) &&
    (image === null ||
      (isObject(image) &&
        typeof image.attribution === 'string' &&
        isNullableString(image.license) &&
        isNullableString(image.source_url)))
  );
}

function isRecipeMissingData(value: unknown): boolean {
  return (
    isObject(value) &&
    typeof value.servings === 'boolean' &&
    typeof value.preparation_time === 'boolean' &&
    [value.ingredient_ids, value.quantity_ids, value.unit_ids].every(
      (ids) => Array.isArray(ids) && ids.every(isPositiveInt),
    )
  );
}

function isRecipeDetail(value: unknown): value is RecipeDetail {
  if (!isRecipeSummary(value)) {
    return false;
  }

  const record = value as unknown as Record<string, unknown>;

  return (
    (record.is_owner === undefined || typeof record.is_owner === 'boolean') &&
    Array.isArray(record.ingredients) &&
    record.ingredients.every(isRecipeIngredientItem) &&
    Array.isArray(record.steps) &&
    record.steps.every(isRecipeStepItem) &&
    (record.provenance === undefined ||
      record.provenance === null ||
      isRecipeProvenance(record.provenance)) &&
    (record.missing === undefined || isRecipeMissingData(record.missing))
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

function isRecipeNutritionStatus(value: unknown): value is RecipeNutritionStatus {
  return value === 'complete' || value === 'partial' || value === 'unavailable';
}

function isRecipeNutritionValue(value: unknown): value is RecipeNutritionValue {
  return isObject(value) && isNullableString(value.value) && isRecipeNutritionStatus(value.status);
}

function isRecipeNutritionBreakdown(value: unknown): value is RecipeNutritionBreakdown {
  return (
    isObject(value) &&
    isRecipeNutritionStatus(value.status) &&
    isRecipeNutritionValue(value.energy_kcal) &&
    isRecipeNutritionValue(value.protein_g) &&
    isRecipeNutritionValue(value.carbohydrates_g) &&
    isRecipeNutritionValue(value.fat_g)
  );
}

function isRecipeNutritionIssue(value: unknown): value is RecipeNutritionIssue {
  return (
    isObject(value) &&
    typeof value.code === 'string' &&
    (value.recipe_ingredient_id === null || isPositiveInt(value.recipe_ingredient_id)) &&
    Array.isArray(value.nutrients) &&
    value.nutrients.every((item) => typeof item === 'string') &&
    Array.isArray(value.scopes) &&
    value.scopes.every((item) => typeof item === 'string')
  );
}

function isRecipeNutritionPayload(value: unknown): value is RecipeNutritionPayload {
  return (
    isObject(value) &&
    isPositiveInt(value.recipe_id) &&
    (value.base_servings === null || isPositiveInt(value.base_servings)) &&
    (value.target_servings === null || isPositiveInt(value.target_servings)) &&
    isRecipeNutritionBreakdown(value.total) &&
    isRecipeNutritionBreakdown(value.per_serving) &&
    isRecipeNutritionBreakdown(value.for_target_servings) &&
    isRecipeNutritionStatus(value.status) &&
    Array.isArray(value.issues) &&
    value.issues.every(isRecipeNutritionIssue)
  );
}

function isDietaryPropertyType(value: unknown): value is DietaryPropertyType {
  return (
    value === 'diet' || value === 'allergen' || value === 'intolerance' || value === 'restriction'
  );
}

function isDietaryPropertyStatus(value: unknown): value is DietaryPropertyStatus {
  return (
    value === 'present' || value === 'absent' || value === 'may_contain' || value === 'unknown'
  );
}

function isDietaryClassificationReason(value: unknown): value is DietaryClassificationReason {
  return (
    isObject(value) &&
    typeof value.kind === 'string' &&
    isDietaryPropertyStatus(value.status) &&
    isNullableString(value.property_code) &&
    isNullableString(value.source) &&
    (value.recipe_ingredient_id === null || isPositiveInt(value.recipe_ingredient_id))
  );
}

function isDietaryPropertyClassification(value: unknown): value is DietaryPropertyClassification {
  return (
    isObject(value) &&
    isDietaryPropertyType(value.type) &&
    typeof value.code === 'string' &&
    isDietaryPropertyStatus(value.status) &&
    typeof value.incomplete === 'boolean' &&
    typeof value.has_conflict === 'boolean' &&
    Array.isArray(value.decisive_recipe_ingredient_ids) &&
    value.decisive_recipe_ingredient_ids.every(isPositiveInt) &&
    Array.isArray(value.reasons) &&
    value.reasons.every(isDietaryClassificationReason)
  );
}

function isRecipeDietaryClassificationPayload(
  value: unknown,
): value is RecipeDietaryClassificationPayload {
  return (
    isObject(value) &&
    isPositiveInt(value.recipe_id) &&
    Array.isArray(value.properties) &&
    value.properties.every(isDietaryPropertyClassification)
  );
}

function isRecipeCompatibilityStatus(value: unknown): value is RecipeCompatibilityStatus {
  return value === 'compatible' || value === 'unknown' || value === 'incompatible';
}

function isRecipeCompatibilityRequirement(value: unknown): value is RecipeCompatibilityRequirement {
  return (
    isObject(value) &&
    (value.field === 'diet_type' ||
      value.field === 'allergies' ||
      value.field === 'intolerances' ||
      value.field === 'food_restrictions') &&
    typeof value.value === 'string' &&
    isRecipeCompatibilityStatus(value.status) &&
    typeof value.reason === 'string' &&
    (value.classification === null || isDietaryPropertyClassification(value.classification)) &&
    (value.product_id === null || isPositiveInt(value.product_id)) &&
    Array.isArray(value.recipe_ingredient_ids) &&
    value.recipe_ingredient_ids.every(isPositiveInt)
  );
}

function isRecipeCompatibilityPreference(value: unknown): value is RecipeCompatibilityPreference {
  return (
    isObject(value) &&
    (value.field === 'diet_type' || value.field === 'food_preferences') &&
    typeof value.value === 'string' &&
    (value.fulfilled === null || typeof value.fulfilled === 'boolean')
  );
}

function isRecipeCompatibilityPayload(value: unknown): value is RecipeCompatibilityPayload {
  return (
    isObject(value) &&
    isPositiveInt(value.recipe_id) &&
    isRecipeCompatibilityStatus(value.status) &&
    Array.isArray(value.requirements) &&
    value.requirements.every(isRecipeCompatibilityRequirement) &&
    Array.isArray(value.preferences) &&
    value.preferences.every(isRecipeCompatibilityPreference)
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
    auth: 'optional',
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

export function listPublicRecipeTags(q?: string, limit = 30, options?: AuthenticatedCallOptions) {
  const params = new URLSearchParams();
  if (q && q.trim().length > 0) {
    params.set('q', q.trim());
  }
  params.set('limit', String(limit));

  return apiFetch<{ items: RecipeTagItem[] }>(`/recipes/public/tags?${params.toString()}`, {
    method: 'GET',
    auth: 'optional',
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

export function listPublicRecipes(
  query: PublicRecipeListQuery = {},
  options?: AuthenticatedCallOptions,
) {
  const params = new URLSearchParams();

  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== '') {
      params.set(key, String(value));
    }
  }

  const search = params.toString();

  return apiFetch<RecipeListPayload>(`/recipes/public${search ? `?${search}` : ''}`, {
    method: 'GET',
    auth: 'optional',
    validateData: isRecipeListPayload,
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
    auth: 'optional',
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
      auth: 'optional',
      validateData: isScaledRecipePayload,
      ...options,
    },
  );
}

export function getRecipeNutrition(
  id: number,
  targetServings?: number,
  options?: AuthenticatedCallOptions,
) {
  const query =
    targetServings !== undefined ? `?servings=${encodeURIComponent(String(targetServings))}` : '';

  return apiFetch<RecipeNutritionPayload>(`/recipes/${id}/nutrition${query}`, {
    method: 'GET',
    auth: 'optional',
    validateData: isRecipeNutritionPayload,
    ...options,
  });
}

export function getRecipeDietaryClassification(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<RecipeDietaryClassificationPayload>(`/recipes/${id}/dietary-classification`, {
    method: 'GET',
    auth: 'optional',
    validateData: isRecipeDietaryClassificationPayload,
    ...options,
  });
}

export function getRecipeCompatibility(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<RecipeCompatibilityPayload>(`/recipes/${id}/compatibility`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isRecipeCompatibilityPayload,
    ...options,
  });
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
  return apiFetchBlob(`/recipes/${recipeId}/image`, {
    auth: 'optional',
    ...options,
  });
}
