import type {
  RecipeImportStart,
  RecipeImportTask,
  ThemealdbSearchItem,
  ThemealdbSearchPayload,
} from '../types/api';
import { apiFetch, type AuthenticatedCallOptions } from './apiClient';

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isRecipeId(value: unknown): value is number {
  return typeof value === 'number' && Number.isInteger(value) && value >= 1;
}

function isSearchItem(value: unknown): value is ThemealdbSearchItem {
  return (
    isObject(value) &&
    typeof value.external_id === 'string' &&
    typeof value.title === 'string' &&
    (value.category === null || typeof value.category === 'string') &&
    (value.area === null || typeof value.area === 'string') &&
    (value.catalog_recipe_id === null || isRecipeId(value.catalog_recipe_id)) &&
    (value.my_recipe_id === null || isRecipeId(value.my_recipe_id))
  );
}

function isSearchPayload(value: unknown): value is ThemealdbSearchPayload {
  return isObject(value) && Array.isArray(value.items) && value.items.every(isSearchItem);
}

function isImportResult(value: unknown): boolean {
  return (
    isObject(value) && isRecipeId(value.recipe_id) && typeof value.already_exists === 'boolean'
  );
}

/** `200` returns the existing copy, `202` the task run to poll. */
function isImportStart(value: unknown): value is RecipeImportStart {
  return (
    isImportResult(value) ||
    (isObject(value) && typeof value.id === 'string' && typeof value.status === 'string')
  );
}

function isImportTask(value: unknown): value is RecipeImportTask {
  if (!isObject(value) || typeof value.id !== 'string') {
    return false;
  }

  switch (value.status) {
    case 'queued':
    case 'running':
      return true;
    case 'succeeded':
      return isImportResult(value.result);
    case 'failed':
      return (
        isObject(value.error) &&
        typeof value.error.code === 'string' &&
        typeof value.error.message === 'string'
      );
    default:
      return false;
  }
}

export function searchThemealdb(query: string, options?: AuthenticatedCallOptions) {
  return apiFetch<ThemealdbSearchPayload>(`/themealdb/meals?q=${encodeURIComponent(query)}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isSearchPayload,
    ...options,
  });
}

export function startRecipeImport(externalId: string, options?: AuthenticatedCallOptions) {
  return apiFetch<RecipeImportStart>('/recipe-imports', {
    method: 'POST',
    auth: 'bearer',
    body: { external_id: externalId },
    validateData: isImportStart,
    ...options,
  });
}

export function getRecipeImportTask(id: string, options?: AuthenticatedCallOptions) {
  return apiFetch<RecipeImportTask>(`/tasks/${encodeURIComponent(id)}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isImportTask,
    ...options,
  });
}
