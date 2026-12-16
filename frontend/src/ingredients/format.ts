import type { IngredientNutrition, IngredientOrigin, NutritionStatus } from '../types/api';

export const NO_DATA = 'Brak danych';

export const ORIGIN_LABELS: Record<IngredientOrigin, string> = {
  usda_fdc: 'USDA FoodData Central',
  manual: 'Ręczne',
};

/** A source without a label is shown by its identifier. */
export function originLabel(source: string): string {
  return Object.hasOwn(ORIGIN_LABELS, source) ? ORIGIN_LABELS[source as IngredientOrigin] : source;
}

export const NUTRITION_STATUS_LABELS: Record<NutritionStatus, string> = {
  complete: 'Kompletne',
  partial: 'Częściowe',
  missing: 'Brak danych',
};

export const NUTRIENTS: readonly { key: keyof IngredientNutrition; label: string; unit: string }[] =
  [
    { key: 'energy_kcal', label: 'Energia', unit: 'kcal' },
    { key: 'protein_g', label: 'Białko', unit: 'g' },
    { key: 'carbohydrates_g', label: 'Węglowodany', unit: 'g' },
    { key: 'fat_g', label: 'Tłuszcz', unit: 'g' },
  ];

/** "0.8500" -> "0,85", "717.0000" -> "717". Works on text, so nothing is rounded. */
export function formatDecimal(value: string): string {
  const trimmed = value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value;

  return trimmed.replace('.', ',');
}

export function formatDateTime(value: string | null): string {
  if (value === null) {
    return NO_DATA;
  }

  const date = new Date(value);

  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('pl-PL');
}
