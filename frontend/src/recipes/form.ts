import type {
  CreateRecipeRequestPayload,
  RecipeDetail,
  RecipeVisibility,
  UpdateRecipeRequestPayload,
} from '../types/api';
import { formatQuantityForInput } from './format';

export const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
export const ALLOWED_IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'] as const;

export interface PreservedInactiveUnit {
  id: number;
  name: string;
  symbol: string;
}

export interface IngredientRowDraft {
  key: string;
  id: number | null;
  ingredientId: number | null;
  ingredientName: string;
  ingredientIsActive: boolean;
  unitId: string;
  preservedInactiveUnit: PreservedInactiveUnit | null;
  quantity: string;
  notes: string;
  sourceIngredientName: string | null;
  sourceQuantityText: string | null;
  isLegacyDescriptive: boolean;
  /** Saved without a value (imported data), so it may stay empty. */
  quantityWasMissing: boolean;
  unitWasMissing: boolean;
}

export interface StepRowDraft {
  key: string;
  instruction: string;
}

export interface RecipeFormDraft {
  title: string;
  description: string;
  preparationTimeMinutes: string;
  servings: string;
  servingsWasMissing: boolean;
  categoryId: string;
  visibility: RecipeVisibility;
  tags: string[];
  ingredients: IngredientRowDraft[];
  steps: StepRowDraft[];
}

let draftCounter = 1;

export function nextDraftKey(prefix: string): string {
  draftCounter += 1;
  return `${prefix}-${draftCounter}`;
}

export function createEmptyIngredientRow(): IngredientRowDraft {
  return {
    key: nextDraftKey('ing'),
    id: null,
    ingredientId: null,
    ingredientName: '',
    ingredientIsActive: true,
    unitId: '',
    preservedInactiveUnit: null,
    quantity: '',
    notes: '',
    sourceIngredientName: null,
    sourceQuantityText: null,
    isLegacyDescriptive: false,
    quantityWasMissing: false,
    unitWasMissing: false,
  };
}

export function createEmptyStepRow(): StepRowDraft {
  return {
    key: nextDraftKey('step'),
    instruction: '',
  };
}

export function createEmptyRecipeDraft(): RecipeFormDraft {
  return {
    title: '',
    description: '',
    preparationTimeMinutes: '',
    servings: '2',
    servingsWasMissing: false,
    categoryId: '',
    visibility: 'private',
    tags: [],
    ingredients: [createEmptyIngredientRow()],
    steps: [createEmptyStepRow()],
  };
}

export function createDraftFromRecipe(recipe: RecipeDetail): RecipeFormDraft {
  return {
    title: recipe.title,
    description: recipe.description ?? '',
    preparationTimeMinutes:
      recipe.preparation_time_minutes !== null ? String(recipe.preparation_time_minutes) : '',
    servings: recipe.servings !== null ? String(recipe.servings) : '',
    servingsWasMissing: recipe.servings === null,
    categoryId: recipe.category ? String(recipe.category.id) : '',
    visibility: recipe.visibility,
    tags: recipe.tags.map((tag) => tag.name),
    ingredients:
      recipe.ingredients.length > 0
        ? recipe.ingredients.map((item) => ({
            key: nextDraftKey('ing'),
            id: item.id,
            ingredientId: item.ingredient_id,
            ingredientName: item.ingredient?.name ?? item.source_ingredient_name ?? '',
            ingredientIsActive: item.ingredient?.is_active ?? true,
            unitId: item.unit_id !== null ? String(item.unit_id) : '',
            preservedInactiveUnit:
              item.unit !== null && !item.unit.is_active
                ? {
                    id: item.unit.id,
                    name: item.unit.name,
                    symbol: item.unit.symbol,
                  }
                : null,
            quantity: formatQuantityForInput(item.quantity),
            notes: item.notes ?? '',
            sourceIngredientName: item.source_ingredient_name,
            sourceQuantityText: item.source_quantity_text,
            isLegacyDescriptive: item.ingredient_id === null,
            quantityWasMissing: item.quantity === null,
            unitWasMissing: item.unit_id === null,
          }))
        : [createEmptyIngredientRow()],
    steps:
      recipe.steps.length > 0
        ? recipe.steps.map((step) => ({
            key: nextDraftKey('step'),
            instruction: step.instruction,
          }))
        : [createEmptyStepRow()],
  };
}

/**
 * Normalizes a tag label client-side for duplicate detection before submission.
 */
export function normalizeTagKey(raw: string): string {
  const polishMap: Record<string, string> = {
    ą: 'a',
    ć: 'c',
    ę: 'e',
    ł: 'l',
    ń: 'n',
    ó: 'o',
    ś: 's',
    ź: 'z',
    ż: 'z',
  };

  return raw
    .trim()
    .toLowerCase()
    .replace(/[ąćęłńóśźż]/g, (ch) => polishMap[ch] ?? ch)
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');
}

export function validateImageFileClient(file: File): string | null {
  if (file.size <= 0) {
    return 'Wybrany plik zdjęcia jest pusty.';
  }

  if (file.size > MAX_IMAGE_BYTES) {
    return 'Rozmiar zdjęcia nie może przekraczać 5 MB.';
  }

  if (
    file.type &&
    !ALLOWED_IMAGE_MIME_TYPES.includes(file.type as (typeof ALLOWED_IMAGE_MIME_TYPES)[number])
  ) {
    return 'Dozwolone formaty zdjęcia to wyłącznie JPEG, PNG oraz WebP.';
  }

  return null;
}

export function validateRecipeDraft(draft: RecipeFormDraft): Record<string, string> {
  const errors: Record<string, string> = {};

  const title = draft.title.trim();
  if (title === '') {
    errors.title = 'Podaj nazwę przepisu.';
  } else if (title.length > 255) {
    errors.title = 'Nazwa przepisu może mieć maksymalnie 255 znaków.';
  }

  if (draft.description.trim().length > 5000) {
    errors.description = 'Opis może mieć maksymalnie 5000 znaków.';
  }

  const prepRaw = draft.preparationTimeMinutes.trim();
  if (prepRaw !== '') {
    if (!/^\d+$/.test(prepRaw)) {
      errors.preparation_time_minutes = 'Czas przygotowania musi być liczbą całkowitą w minutach.';
    } else {
      const parsed = Number.parseInt(prepRaw, 10);
      if (parsed < 0 || parsed > 10080) {
        errors.preparation_time_minutes =
          'Czas przygotowania musi mieścić się w zakresie od 0 do 10 080 minut.';
      }
    }
  }

  const servingsRaw = draft.servings.trim();
  if (servingsRaw === '' && draft.servingsWasMissing) {
    // Still unknown.
  } else if (!/^\d+$/.test(servingsRaw)) {
    errors.servings = 'Podaj liczbę porcji jako liczbę całkowitą (1–100).';
  } else {
    const parsed = Number.parseInt(servingsRaw, 10);
    if (parsed < 1 || parsed > 100) {
      errors.servings = 'Liczba porcji musi mieścić się w zakresie od 1 do 100.';
    }
  }

  if (draft.tags.length > 10) {
    errors.tags = 'Możesz dodać maksymalnie 10 tagów do przepisu.';
  }

  if (draft.ingredients.length === 0) {
    errors.ingredients = 'Dodaj co najmniej jeden składnik przepisu.';
  } else {
    draft.ingredients.forEach((row, index) => {
      // A descriptive row may stay without a catalog product.
      if (row.ingredientId === null && !row.isLegacyDescriptive) {
        errors[`ingredients.${index}.ingredient_id`] = 'Wybierz produkt z katalogu.';
      }

      if (row.unitId === '' && !row.unitWasMissing) {
        errors[`ingredients.${index}.unit_id`] = 'Wybierz jednostkę miary.';
      }

      const qtyNormalized = row.quantity.trim().replace(',', '.');
      if (qtyNormalized === '') {
        if (!row.quantityWasMissing) {
          errors[`ingredients.${index}.quantity`] = 'Podaj ilość składnika.';
        }
      } else if (!/^\d+(?:\.\d{1,6})?$/.test(qtyNormalized)) {
        errors[`ingredients.${index}.quantity`] =
          'Podaj dodatnią liczbę (maksymalnie 6 miejsc po przecinku).';
      } else if (Number.parseFloat(qtyNormalized) <= 0) {
        errors[`ingredients.${index}.quantity`] = 'Ilość musi być większa od zera.';
      }

      if (row.notes.trim().length > 500) {
        errors[`ingredients.${index}.notes`] = 'Uwagi mogą mieć maksymalnie 500 znaków.';
      }
    });
  }

  if (draft.steps.length === 0) {
    errors.steps = 'Dodaj co najmniej jeden krok przygotowania.';
  } else {
    draft.steps.forEach((step, index) => {
      const text = step.instruction.trim();
      if (text === '') {
        errors[`steps.${index}.instruction`] = 'Wpisz treść kroku przygotowania.';
      } else if (text.length > 2000) {
        errors[`steps.${index}.instruction`] = 'Treść kroku może mieć maksymalnie 2000 znaków.';
      }
    });
  }

  return errors;
}

export function buildCreateRecipePayload(draft: RecipeFormDraft): CreateRecipeRequestPayload {
  const prepRaw = draft.preparationTimeMinutes.trim();

  return {
    title: draft.title.trim(),
    description: draft.description.trim() === '' ? null : draft.description.trim(),
    preparation_time_minutes: prepRaw === '' ? null : Number.parseInt(prepRaw, 10),
    servings: Number.parseInt(draft.servings.trim(), 10),
    category_id: draft.categoryId === '' ? null : Number.parseInt(draft.categoryId, 10),
    visibility: draft.visibility,
    tags: draft.tags,
    ingredients: draft.ingredients.map((row) => ({
      ingredient_id: row.ingredientId as number,
      unit_id: Number.parseInt(row.unitId, 10),
      quantity: row.quantity.trim().replace(',', '.'),
      notes: row.notes.trim() === '' ? null : row.notes.trim(),
    })),
    steps: draft.steps.map((step) => ({
      instruction: step.instruction.trim(),
    })),
  };
}

export function buildUpdateRecipePayload(draft: RecipeFormDraft): UpdateRecipeRequestPayload {
  const prepRaw = draft.preparationTimeMinutes.trim();

  return {
    title: draft.title.trim(),
    description: draft.description.trim() === '' ? null : draft.description.trim(),
    preparation_time_minutes: prepRaw === '' ? null : Number.parseInt(prepRaw, 10),
    ...(draft.servings.trim() === ''
      ? {}
      : { servings: Number.parseInt(draft.servings.trim(), 10) }),
    category_id: draft.categoryId === '' ? null : Number.parseInt(draft.categoryId, 10),
    visibility: draft.visibility,
    tags: draft.tags,
    ingredients: draft.ingredients.map((row) => {
      const unitId = row.unitId === '' ? null : Number.parseInt(row.unitId, 10);
      const quantity = row.quantity.trim() === '' ? null : row.quantity.trim().replace(',', '.');
      if (row.isLegacyDescriptive && row.id !== null) {
        return {
          id: row.id,
          ingredient_id: row.ingredientId,
          unit_id: unitId,
          quantity,
          source_ingredient_name: row.sourceIngredientName,
          source_quantity_text: row.sourceQuantityText,
          notes: row.notes.trim() === '' ? null : row.notes.trim(),
        };
      }

      return {
        ...(row.id !== null ? { id: row.id } : {}),
        ingredient_id: row.ingredientId as number,
        unit_id: unitId,
        quantity,
        notes: row.notes.trim() === '' ? null : row.notes.trim(),
      };
    }),
    steps: draft.steps.map((step) => ({
      instruction: step.instruction.trim(),
    })),
  };
}
