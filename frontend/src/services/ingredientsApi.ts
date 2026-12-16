import type {
  AdminIngredientDetail,
  AdminIngredientListQuery,
  ApiActionSuccessPayload,
  Ingredient,
  IngredientAlias,
  IngredientListPayload,
  IngredientNutrition,
  IngredientPayload,
  IngredientSource,
} from '../types/api';
import { apiFetch, type AuthenticatedCallOptions } from './apiClient';

/* Ingredient catalog endpoints for administrators (#45). */

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isNullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string';
}

function isCount(value: unknown): value is number {
  return typeof value === 'number' && Number.isInteger(value) && value >= 0;
}

function isOrigin(value: unknown): boolean {
  return value === 'usda_fdc' || value === 'manual';
}

function isAlias(value: unknown): value is IngredientAlias {
  return (
    isObject(value) &&
    typeof value.name === 'string' &&
    (value.locale === null || value.locale === 'pl' || value.locale === 'en')
  );
}

function isNutrition(value: unknown): value is IngredientNutrition {
  return (
    isObject(value) &&
    isNullableString(value.energy_kcal) &&
    isNullableString(value.protein_g) &&
    isNullableString(value.carbohydrates_g) &&
    isNullableString(value.fat_g)
  );
}

function isIngredient(value: unknown): value is Ingredient {
  return (
    isObject(value) &&
    isCount(value.id) &&
    typeof value.name === 'string' &&
    Array.isArray(value.aliases) &&
    value.aliases.every(isAlias) &&
    typeof value.is_active === 'boolean' &&
    isOrigin(value.origin) &&
    (value.nutrition_source === null || isOrigin(value.nutrition_source)) &&
    (value.nutrition === null || isNutrition(value.nutrition)) &&
    (value.nutrition_status === 'complete' ||
      value.nutrition_status === 'partial' ||
      value.nutrition_status === 'missing')
  );
}

function isSource(value: unknown): value is IngredientSource {
  return (
    isObject(value) &&
    typeof value.source === 'string' &&
    typeof value.external_id === 'string' &&
    isNullableString(value.source_name) &&
    isNullableString(value.source_version) &&
    isNullableString(value.source_updated_at) &&
    isNullableString(value.imported_at)
  );
}

function isAdminDetail(value: unknown): value is AdminIngredientDetail {
  if (!isObject(value) || !isIngredient(value)) {
    return false;
  }

  const detail = value as unknown as Record<string, unknown>;

  return (
    isNullableString(detail.description) &&
    isNullableString(detail.density_g_per_ml) &&
    typeof detail.created_at === 'string' &&
    typeof detail.updated_at === 'string' &&
    Array.isArray(detail.sources) &&
    detail.sources.every(isSource)
  );
}

function isListPayload(value: unknown): value is IngredientListPayload {
  if (!isObject(value) || !Array.isArray(value.items) || !isObject(value.pagination)) {
    return false;
  }

  const { page, per_page, total, last_page } = value.pagination;

  return value.items.every(isIngredient) && [page, per_page, total, last_page].every(isCount);
}

export function listAdminIngredients(
  query: AdminIngredientListQuery,
  options?: AuthenticatedCallOptions,
) {
  const params = new URLSearchParams();

  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== '') {
      params.set(key, String(value));
    }
  }

  const search = params.toString();

  return apiFetch<IngredientListPayload>(`/admin/ingredients${search ? `?${search}` : ''}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isListPayload,
    ...options,
  });
}

export function getAdminIngredient(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<AdminIngredientDetail>(`/admin/ingredients/${id}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isAdminDetail,
    ...options,
  });
}

export function createIngredient(payload: IngredientPayload, options?: AuthenticatedCallOptions) {
  return apiFetch<AdminIngredientDetail>('/admin/ingredients', {
    method: 'POST',
    auth: 'bearer',
    body: payload,
    validateData: isAdminDetail,
    ...options,
  });
}

export function updateIngredient(
  id: number,
  payload: IngredientPayload,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<AdminIngredientDetail>(`/admin/ingredients/${id}`, {
    method: 'PATCH',
    auth: 'bearer',
    body: payload,
    validateData: isAdminDetail,
    ...options,
  });
}

function isDeleted(value: unknown): value is ApiActionSuccessPayload {
  return isObject(value) && value.success === true;
}

export function deleteIngredient(id: number, options?: AuthenticatedCallOptions) {
  return apiFetch<ApiActionSuccessPayload>(`/admin/ingredients/${id}`, {
    method: 'DELETE',
    auth: 'bearer',
    validateData: isDeleted,
    ...options,
  });
}
