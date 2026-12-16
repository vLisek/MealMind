import type {
  AdminIngredientDetail,
  ApiClientError,
  IngredientAliasLocale,
  IngredientNutrition,
  IngredientPayload,
} from '../types/api';
import { NUTRIENTS, formatDecimal } from './format';

/* Limits of the backend contract (docs/ingredient-catalog.md, section 6.1). */
export const MAX_NAME_LENGTH = 255;
export const MAX_DESCRIPTION_LENGTH = 2000;
export const MAX_ALIASES = 30;

type NutrientKey = keyof IngredientNutrition;

export interface AliasValues {
  /** Stable React key, never sent to the server. */
  key: number;
  name: string;
  locale: IngredientAliasLocale | '';
}

export interface IngredientFormValues {
  name: string;
  description: string;
  density: string;
  isActive: boolean;
  aliases: AliasValues[];
  nutrition: Record<NutrientKey, string>;
}

/** Keys match the field names of the backend's 422 `details`. */
export type FormErrors = Record<string, string>;

export function emptyFormValues(): IngredientFormValues {
  return {
    name: '',
    description: '',
    density: '',
    isActive: true,
    aliases: [],
    nutrition: { energy_kcal: '', protein_g: '', carbohydrates_g: '', fat_g: '' },
  };
}

export function formValuesFrom(data: AdminIngredientDetail): IngredientFormValues {
  const values = emptyFormValues();

  values.name = data.name;
  values.description = data.description ?? '';
  values.density = data.density_g_per_ml ? formatDecimal(data.density_g_per_ml) : '';
  values.isActive = data.is_active;
  values.aliases = data.aliases.map((alias, key) => ({
    key,
    name: alias.name,
    locale: alias.locale ?? '',
  }));

  for (const { key } of NUTRIENTS) {
    const value = data.nutrition?.[key] ?? null;
    values.nutrition[key] = value === null ? '' : formatDecimal(value);
  }

  return values;
}

/**
 * Accepts a comma or a dot, but only one separator, so "1,234.5" is never
 * guessed. Returns the canonical text, `null` for an empty field (unknown,
 * which is not zero) or `undefined` when the text is not such a number.
 */
export function parseDecimal(raw: string, decimals: number): string | null | undefined {
  const text = raw.trim();

  if (text === '') {
    return null;
  }

  const match = /^(\d+)(?:[.,](\d+))?$/.exec(text);

  if (!match) {
    return undefined;
  }

  const integer = match[1].replace(/^0+(?=\d)/, '');
  const fraction = (match[2] ?? '').replace(/0+$/, '');

  if (fraction.length > decimals) {
    return undefined;
  }

  return fraction ? `${integer}.${fraction}` : integer;
}

/** Characters as the backend counts them, not UTF-16 units. */
function length(text: string): number {
  return [...text].length;
}

/** Close to the backend normalization; the server stays authoritative. */
function comparableName(name: string): string {
  return name
    .normalize('NFKC')
    .trim()
    .replace(/\s+/g, ' ')
    .toLowerCase()
    .replace(/ł/g, 'l')
    .replace(/[ąćęńóśźż]/g, (letter) => letter.normalize('NFD')[0]);
}

function nameError(name: string): string | undefined {
  if (name.trim() === '') {
    return 'Podaj nazwę.';
  }

  return length(name.trim()) > MAX_NAME_LENGTH
    ? `Nazwa może mieć najwyżej ${MAX_NAME_LENGTH} znaków.`
    : undefined;
}

export function validateForm(values: IngredientFormValues): FormErrors {
  const errors: FormErrors = {};

  const main = nameError(values.name);
  if (main) {
    errors.name = main;
  }

  if (length(values.description.trim()) > MAX_DESCRIPTION_LENGTH) {
    errors.description = `Opis może mieć najwyżej ${MAX_DESCRIPTION_LENGTH} znaków.`;
  }

  const density = parseDecimal(values.density, 6);

  if (
    density === undefined ||
    (density !== null && (Number(density) <= 0 || Number(density) >= 1_000_000))
  ) {
    errors.density_g_per_ml =
      'Podaj liczbę większą od zera i mniejszą od 1 000 000, najwyżej 6 miejsc po przecinku.';
  }

  if (values.aliases.length > MAX_ALIASES) {
    errors.aliases = `Można dodać najwyżej ${MAX_ALIASES} nazw.`;
  }

  const seen = new Set<string>();

  values.aliases.forEach((alias, index) => {
    const comparable = comparableName(alias.name);
    const error =
      nameError(alias.name) ??
      (seen.has(comparable) ? 'Ta nazwa powtarza się wśród innych nazw.' : undefined);

    if (error) {
      errors[`aliases.${index}.name`] = error;
    }

    seen.add(comparable);
  });

  for (const { key, unit } of NUTRIENTS) {
    const value = parseDecimal(values.nutrition[key], 4);
    const max = unit === 'kcal' ? 1000 : 100;

    if (value === undefined || (value !== null && Number(value) > max)) {
      errors[`nutrition.${key}`] =
        `Podaj liczbę od 0 do ${max}, najwyżej 4 miejsca po przecinku, albo zostaw puste.`;
    }
  }

  return errors;
}

/** All fields of already validated values, in the form sent to the API. */
function toFields(values: IngredientFormValues) {
  const nutrition: IngredientNutrition = {
    energy_kcal: null,
    protein_g: null,
    carbohydrates_g: null,
    fat_g: null,
  };

  for (const { key } of NUTRIENTS) {
    nutrition[key] = parseDecimal(values.nutrition[key], 4) ?? null;
  }

  return {
    name: values.name.trim(),
    description: values.description.trim() || null,
    density_g_per_ml: parseDecimal(values.density, 6) ?? null,
    is_active: values.isActive,
    aliases: values.aliases.map((alias) => ({
      name: alias.name.trim(),
      locale: alias.locale || null,
    })),
    nutrition,
  };
}

export function createPayload(values: IngredientFormValues): IngredientPayload {
  const { nutrition, ...fields } = toFields(values);
  const hasNutrition = Object.values(nutrition).some((value) => value !== null);

  return hasNutrition ? { ...fields, nutrition } : fields;
}

/** Only what differs from the loaded product, so PATCH leaves the rest alone. */
export function updatePayload(
  initial: IngredientFormValues,
  values: IngredientFormValues,
): IngredientPayload {
  const before = toFields(initial);
  const after = toFields(values);
  const payload: IngredientPayload = {};

  if (after.name !== before.name) {
    payload.name = after.name;
  }
  if (after.description !== before.description) {
    payload.description = after.description;
  }
  if (after.density_g_per_ml !== before.density_g_per_ml) {
    payload.density_g_per_ml = after.density_g_per_ml;
  }
  if (after.is_active !== before.is_active) {
    payload.is_active = after.is_active;
  }
  if (JSON.stringify(after.aliases) !== JSON.stringify(before.aliases)) {
    payload.aliases = after.aliases;
  }

  const changed = NUTRIENTS.filter(({ key }) => after.nutrition[key] !== before.nutrition[key]);

  if (changed.length > 0) {
    payload.nutrition = Object.fromEntries(changed.map(({ key }) => [key, after.nutrition[key]]));
  }

  return payload;
}

function translate(message: string): string {
  const lower = message.toLowerCase();

  if (lower.includes('duplicates')) {
    return 'Ta nazwa powtarza się wśród innych nazw.';
  }
  if (lower.includes('control characters')) {
    return 'Pole zawiera niedozwolone znaki.';
  }
  if (lower.includes('required') || lower.includes('must not be empty')) {
    return 'To pole jest wymagane.';
  }
  if (lower.includes('characters')) {
    return 'Tekst jest zbyt długi.';
  }
  if (lower.includes('items')) {
    return `Można dodać najwyżej ${MAX_ALIASES} nazw.`;
  }
  if (lower.includes('greater than zero')) {
    return 'Wartość musi być większa od zera.';
  }

  return 'Wartość w tym polu jest nieprawidłowa.';
}

export function serverFieldErrors(error: ApiClientError): FormErrors {
  return Object.fromEntries(
    Object.entries(error.details ?? {}).map(([field, messages]) => [
      field,
      translate(messages[0] ?? ''),
    ]),
  );
}
