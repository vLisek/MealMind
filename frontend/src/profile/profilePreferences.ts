import type {
  DietType,
  NutritionGoal,
  UpdateProfileRequest,
  UserProfilePayload,
} from '../types/api';

export interface SelectOption<T extends string> {
  value: T;
  label: string;
}

export const MAX_COLLECTION_ITEMS = 50;
export const MAX_COLLECTION_ITEM_LENGTH = 64;
export const MIN_DAILY_CALORIES = 1;
export const MAX_DAILY_CALORIES = 10_000;
export const MAX_MACRO_TARGET_G = 1_000;

export const DIET_TYPE_OPTIONS: readonly SelectOption<DietType>[] = [
  { value: 'omnivore', label: 'Tradycyjna' },
  { value: 'vegetarian', label: 'Wegetariańska' },
  { value: 'vegan', label: 'Wegańska' },
  { value: 'pescatarian', label: 'Peskatariańska' },
  { value: 'flexitarian', label: 'Fleksitariańska' },
];

export const NUTRITION_GOAL_OPTIONS: readonly SelectOption<NutritionGoal>[] = [
  { value: 'maintain', label: 'Utrzymanie masy ciała' },
  { value: 'lose_weight', label: 'Redukcja masy ciała' },
  { value: 'gain_muscle', label: 'Budowanie masy mięśniowej' },
];

export const ALLERGY_PRESETS: readonly SelectOption<string>[] = [
  { value: 'peanuts', label: 'Orzeszki ziemne' },
  { value: 'tree_nuts', label: 'Orzechy' },
  { value: 'gluten', label: 'Gluten' },
  { value: 'milk', label: 'Mleko' },
  { value: 'eggs', label: 'Jaja' },
  { value: 'soy', label: 'Soja' },
  { value: 'fish', label: 'Ryby' },
  { value: 'crustaceans', label: 'Skorupiaki' },
  { value: 'sesame', label: 'Sezam' },
  { value: 'celery', label: 'Seler' },
  { value: 'mustard', label: 'Gorczyca' },
  { value: 'molluscs', label: 'Mięczaki' },
  { value: 'lupin', label: 'Łubin' },
  { value: 'sulphites', label: 'Siarczyny' },
];

export const INTOLERANCE_PRESETS: readonly SelectOption<string>[] = [
  { value: 'lactose', label: 'Laktoza' },
  { value: 'fructose', label: 'Fruktoza' },
  { value: 'gluten', label: 'Gluten' },
  { value: 'sorbitol', label: 'Sorbitol' },
];

export const FOOD_PREFERENCE_PRESETS: readonly SelectOption<string>[] = [
  { value: 'spicy', label: 'Ostre potrawy' },
  { value: 'sweet', label: 'Słodkie potrawy' },
  { value: 'quick', label: 'Szybkie przygotowanie' },
  { value: 'high_protein', label: 'Wysoka zawartość białka' },
  { value: 'low_sugar', label: 'Niska zawartość cukru' },
  { value: 'budget_friendly', label: 'Niski koszt' },
];

export const FOOD_RESTRICTION_PRESETS: readonly SelectOption<string>[] = [
  { value: 'pork', label: 'Wieprzowina' },
  { value: 'beef', label: 'Wołowina' },
  { value: 'alcohol', label: 'Alkohol' },
  { value: 'added_sugar', label: 'Dodany cukier' },
  { value: 'processed_food', label: 'Żywność wysokoprzetworzona' },
];

export type ProfileCollectionField =
  'allergies' | 'intolerances' | 'food_preferences' | 'food_restrictions';

export interface ProfileFormValues {
  name: string;
  diet_type: DietType | '';
  allergies: string[];
  intolerances: string[];
  food_preferences: string[];
  food_restrictions: string[];
  nutrition_goal: NutritionGoal | '';
  daily_calorie_target: string;
  protein_target_g: string;
  carbohydrate_target_g: string;
  fat_target_g: string;
}

export type ProfileFieldName = keyof ProfileFormValues;
export type ProfileFieldErrors = Partial<Record<ProfileFieldName, string>>;

export interface ParsedProfileFormValues {
  name: string;
  diet_type: DietType | null;
  allergies: string[];
  intolerances: string[];
  food_preferences: string[];
  food_restrictions: string[];
  nutrition_goal: NutritionGoal | null;
  daily_calorie_target: number | null;
  protein_target_g: number | null;
  carbohydrate_target_g: number | null;
  fat_target_g: number | null;
}

// eslint-disable-next-line no-control-regex
const CONTROL_CHAR_REGEX = /[\x00-\x1f\x7f]/;
const DIET_TYPE_SET: ReadonlySet<string> = new Set(DIET_TYPE_OPTIONS.map((item) => item.value));
const NUTRITION_GOAL_SET: ReadonlySet<string> = new Set(
  NUTRITION_GOAL_OPTIONS.map((item) => item.value),
);

export function normalizeCollectionItem(raw: string): string {
  return raw.trim().toLowerCase();
}

export function getPresetLabel(value: string, presets: readonly SelectOption<string>[]): string {
  return presets.find((preset) => preset.value === value)?.label ?? value;
}

export function validateNewCollectionItem(
  raw: string,
  existingItems: readonly string[],
  presets: readonly SelectOption<string>[] = [],
): { ok: true; value: string } | { ok: false; error: string } {
  if (CONTROL_CHAR_REGEX.test(raw)) {
    return { ok: false, error: 'Pozycja nie może zawierać znaków sterujących.' };
  }

  const normalized = normalizeCollectionItem(raw);

  if (normalized.length === 0) {
    return { ok: false, error: 'Wpisz nazwę pozycji przed dodaniem.' };
  }

  if (normalized.length > MAX_COLLECTION_ITEM_LENGTH) {
    return {
      ok: false,
      error: `Pozycja może mieć maksymalnie ${MAX_COLLECTION_ITEM_LENGTH} znaki.`,
    };
  }

  const matchedPreset = presets.find(
    (preset) => preset.value === normalized || normalizeCollectionItem(preset.label) === normalized,
  );
  const canonicalValue = matchedPreset ? matchedPreset.value : normalized;

  if (existingItems.includes(canonicalValue)) {
    return { ok: false, error: 'Ta pozycja znajduje się już na liście.' };
  }

  if (existingItems.length >= MAX_COLLECTION_ITEMS) {
    return {
      ok: false,
      error: `Możesz dodać maksymalnie ${MAX_COLLECTION_ITEMS} pozycji na jednej liście.`,
    };
  }

  return { ok: true, value: canonicalValue };
}

function formatNumberForInput(value: number | null): string {
  if (value === null) {
    return '';
  }

  return String(value).replace('.', ',');
}

export function profilePayloadToFormValues(payload: UserProfilePayload): ProfileFormValues {
  return {
    name: payload.user.name,
    diet_type: payload.profile.diet_type ?? '',
    allergies: [...payload.profile.allergies],
    intolerances: [...payload.profile.intolerances],
    food_preferences: [...payload.profile.food_preferences],
    food_restrictions: [...payload.profile.food_restrictions],
    nutrition_goal: payload.profile.nutrition_goal ?? '',
    daily_calorie_target:
      payload.profile.daily_calorie_target === null
        ? ''
        : String(payload.profile.daily_calorie_target),
    protein_target_g: formatNumberForInput(payload.profile.protein_target_g),
    carbohydrate_target_g: formatNumberForInput(payload.profile.carbohydrate_target_g),
    fat_target_g: formatNumberForInput(payload.profile.fat_target_g),
  };
}

function arraysEqual(left: readonly string[], right: readonly string[]): boolean {
  if (left.length !== right.length) {
    return false;
  }

  return left.every((item, index) => item === right[index]);
}

export function hasFormChanges(current: ProfileFormValues, baseline: ProfileFormValues): boolean {
  return (
    current.name !== baseline.name ||
    current.diet_type !== baseline.diet_type ||
    current.nutrition_goal !== baseline.nutrition_goal ||
    current.daily_calorie_target !== baseline.daily_calorie_target ||
    current.protein_target_g !== baseline.protein_target_g ||
    current.carbohydrate_target_g !== baseline.carbohydrate_target_g ||
    current.fat_target_g !== baseline.fat_target_g ||
    !arraysEqual(current.allergies, baseline.allergies) ||
    !arraysEqual(current.intolerances, baseline.intolerances) ||
    !arraysEqual(current.food_preferences, baseline.food_preferences) ||
    !arraysEqual(current.food_restrictions, baseline.food_restrictions)
  );
}

function parseCaloriesInput(
  raw: string,
): { ok: true; value: number | null } | { ok: false; error: string } {
  const trimmed = raw.trim();
  if (trimmed.length === 0) {
    return { ok: true, value: null };
  }

  if (/^-/.test(trimmed)) {
    return {
      ok: false,
      error: 'Dzienny cel kaloryczny musi być liczbą całkowitą z zakresu od 1 do 10 000 kcal.',
    };
  }

  if (/^\d+[.,]\d+$/.test(trimmed)) {
    return {
      ok: false,
      error: 'Dzienny cel kaloryczny musi być liczbą całkowitą (bez części ułamkowej).',
    };
  }

  if (!/^\d+$/.test(trimmed)) {
    return { ok: false, error: 'Podaj poprawną liczbę całkowitą w kcal.' };
  }

  const parsed = Number.parseInt(trimmed, 10);
  if (!Number.isSafeInteger(parsed) || parsed < MIN_DAILY_CALORIES || parsed > MAX_DAILY_CALORIES) {
    return {
      ok: false,
      error: 'Dzienny cel kaloryczny musi mieścić się w zakresie od 1 do 10 000 kcal.',
    };
  }

  return { ok: true, value: parsed };
}

function parseMacroInput(
  raw: string,
): { ok: true; value: number | null } | { ok: false; error: string } {
  const trimmed = raw.trim();
  if (trimmed.length === 0) {
    return { ok: true, value: null };
  }

  if (/^-/.test(trimmed)) {
    return { ok: false, error: 'Wartość nie może być ujemna.' };
  }

  if (!/^\d+(?:[.,]\d+)?$/.test(trimmed)) {
    return { ok: false, error: 'Podaj poprawną wartość liczbową (np. 120 lub 75,5).' };
  }

  const normalized = trimmed.replace(',', '.');
  const decimalPart = normalized.split('.')[1];
  if (decimalPart && decimalPart.length > 2) {
    return { ok: false, error: 'Podaj maksymalnie dwa miejsca po przecinku.' };
  }

  const parsed = Number(normalized);
  if (!Number.isFinite(parsed) || parsed < 0 || parsed > MAX_MACRO_TARGET_G) {
    return { ok: false, error: 'Wartość musi mieścić się w zakresie od 0 do 1000 g.' };
  }

  return { ok: true, value: Math.round(parsed * 100) / 100 };
}

function validateCollectionValues(
  items: readonly string[],
): { ok: true; value: string[] } | { ok: false; error: string } {
  if (items.length > MAX_COLLECTION_ITEMS) {
    return {
      ok: false,
      error: `Możesz zapisać maksymalnie ${MAX_COLLECTION_ITEMS} pozycji na liście.`,
    };
  }

  const normalized: string[] = [];
  const seen = new Set<string>();

  for (const item of items) {
    if (CONTROL_CHAR_REGEX.test(item)) {
      return { ok: false, error: 'Pozycje na liście nie mogą zawierać znaków sterujących.' };
    }

    const clean = normalizeCollectionItem(item);
    if (clean.length === 0) {
      return { ok: false, error: 'Pozycje na liście nie mogą być puste.' };
    }

    if (clean.length > MAX_COLLECTION_ITEM_LENGTH) {
      return {
        ok: false,
        error: `Każda pozycja może mieć maksymalnie ${MAX_COLLECTION_ITEM_LENGTH} znaki.`,
      };
    }

    if (seen.has(clean)) {
      return { ok: false, error: 'Lista zawiera zduplikowane pozycje.' };
    }

    seen.add(clean);
    normalized.push(clean);
  }

  return { ok: true, value: normalized };
}

export function validateProfileForm(
  values: ProfileFormValues,
): { ok: true; data: ParsedProfileFormValues } | { ok: false; errors: ProfileFieldErrors } {
  const errors: ProfileFieldErrors = {};

  const trimmedName = values.name.trim();
  if (CONTROL_CHAR_REGEX.test(values.name)) {
    errors.name = 'Nazwa użytkownika zawiera niedozwolone znaki sterujące.';
  } else if (trimmedName.length === 0) {
    errors.name = 'Podaj imię lub nazwę użytkownika.';
  } else if (values.name.length > 255 || trimmedName.length > 255) {
    errors.name = 'Nazwa może mieć maksymalnie 255 znaków.';
  }

  let dietType: DietType | null = null;
  if (values.diet_type !== '') {
    if (!DIET_TYPE_SET.has(values.diet_type)) {
      errors.diet_type = 'Wybrany rodzaj diety jest nieprawidłowy.';
    } else {
      dietType = values.diet_type;
    }
  }

  let nutritionGoal: NutritionGoal | null = null;
  if (values.nutrition_goal !== '') {
    if (!NUTRITION_GOAL_SET.has(values.nutrition_goal)) {
      errors.nutrition_goal = 'Wybrany cel żywieniowy jest nieprawidłowy.';
    } else {
      nutritionGoal = values.nutrition_goal;
    }
  }

  const allergies = validateCollectionValues(values.allergies);
  if (!allergies.ok) {
    errors.allergies = allergies.error;
  }

  const intolerances = validateCollectionValues(values.intolerances);
  if (!intolerances.ok) {
    errors.intolerances = intolerances.error;
  }

  const foodPreferences = validateCollectionValues(values.food_preferences);
  if (!foodPreferences.ok) {
    errors.food_preferences = foodPreferences.error;
  }

  const foodRestrictions = validateCollectionValues(values.food_restrictions);
  if (!foodRestrictions.ok) {
    errors.food_restrictions = foodRestrictions.error;
  }

  const calories = parseCaloriesInput(values.daily_calorie_target);
  if (!calories.ok) {
    errors.daily_calorie_target = calories.error;
  }

  const protein = parseMacroInput(values.protein_target_g);
  if (!protein.ok) {
    errors.protein_target_g = protein.error;
  }

  const carbs = parseMacroInput(values.carbohydrate_target_g);
  if (!carbs.ok) {
    errors.carbohydrate_target_g = carbs.error;
  }

  const fat = parseMacroInput(values.fat_target_g);
  if (!fat.ok) {
    errors.fat_target_g = fat.error;
  }

  if (
    Object.keys(errors).length > 0 ||
    !allergies.ok ||
    !intolerances.ok ||
    !foodPreferences.ok ||
    !foodRestrictions.ok ||
    !calories.ok ||
    !protein.ok ||
    !carbs.ok ||
    !fat.ok
  ) {
    return { ok: false, errors };
  }

  return {
    ok: true,
    data: {
      name: trimmedName,
      diet_type: dietType,
      allergies: allergies.value,
      intolerances: intolerances.value,
      food_preferences: foodPreferences.value,
      food_restrictions: foodRestrictions.value,
      nutrition_goal: nutritionGoal,
      daily_calorie_target: calories.value,
      protein_target_g: protein.value,
      carbohydrate_target_g: carbs.value,
      fat_target_g: fat.value,
    },
  };
}

/**
 * Builds a minimal PATCH payload containing ONLY fields that actually changed
 * relative to the last saved backend snapshot, preserving explicit `null`, `0`, and `[]`.
 */
export function buildProfilePatch(
  baseline: UserProfilePayload,
  parsed: ParsedProfileFormValues,
): UpdateProfileRequest {
  const patch: UpdateProfileRequest = {};

  if (parsed.name !== baseline.user.name) {
    patch.name = parsed.name;
  }

  if (parsed.diet_type !== baseline.profile.diet_type) {
    patch.diet_type = parsed.diet_type;
  }

  if (!arraysEqual(parsed.allergies, baseline.profile.allergies)) {
    patch.allergies = parsed.allergies;
  }

  if (!arraysEqual(parsed.intolerances, baseline.profile.intolerances)) {
    patch.intolerances = parsed.intolerances;
  }

  if (!arraysEqual(parsed.food_preferences, baseline.profile.food_preferences)) {
    patch.food_preferences = parsed.food_preferences;
  }

  if (!arraysEqual(parsed.food_restrictions, baseline.profile.food_restrictions)) {
    patch.food_restrictions = parsed.food_restrictions;
  }

  if (parsed.nutrition_goal !== baseline.profile.nutrition_goal) {
    patch.nutrition_goal = parsed.nutrition_goal;
  }

  if (parsed.daily_calorie_target !== baseline.profile.daily_calorie_target) {
    patch.daily_calorie_target = parsed.daily_calorie_target;
  }

  if (parsed.protein_target_g !== baseline.profile.protein_target_g) {
    patch.protein_target_g = parsed.protein_target_g;
  }

  if (parsed.carbohydrate_target_g !== baseline.profile.carbohydrate_target_g) {
    patch.carbohydrate_target_g = parsed.carbohydrate_target_g;
  }

  if (parsed.fat_target_g !== baseline.profile.fat_target_g) {
    patch.fat_target_g = parsed.fat_target_g;
  }

  return patch;
}
