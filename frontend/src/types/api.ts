// Shared shapes for the backend's JSON API contract (see backend/config/cors.php,
// backend/bootstrap/app.php, and docs/security-contract.md).

/** Envelope returned by the backend for every successful api/* response. */
export interface ApiSuccessEnvelope<T> {
  data: T;
}

/** Body of the `error` key in a failed api/* response. */
export interface ApiErrorBody {
  code: string;
  message: string;
  /** Present only for 422 validation errors: field name -> list of messages. */
  details?: Record<string, string[]>;
}

/** Envelope returned by the backend for every failed api/* response. */
export interface ApiErrorEnvelope {
  error: ApiErrorBody;
}

/**
 * Reasons an API call can fail from the client's point of view.
 */
export type ApiClientErrorKind =
  | 'network_error'
  | 'request_timeout'
  | 'request_aborted'
  | 'invalid_response'
  | 'api_error'
  | 'auth_coordination_error';

export interface ApiClientError {
  kind: ApiClientErrorKind;
  message: string;
  /** HTTP status code, when one was received. */
  status?: number;
  /** Machine-readable error code from the envelope (only set for `api_error`). */
  code?: string;
  /** Field -> messages map, present only for 422 validation errors. */
  details?: Record<string, string[]>;
  /** Parsed `Retry-After` delay in seconds, when provided by the backend (e.g. HTTP 429). */
  retryAfterSeconds?: number;
  /** Raw `WWW-Authenticate` response header, when provided (e.g. Bearer HTTP 401). */
  wwwAuthenticate?: string;
}

export type ApiResult<T> = { ok: true; data: T } | { ok: false; error: ApiClientError };

/** Lifecycle states of an asynchronous task run (see backend TaskRun model). */
export type TaskStatus = 'queued' | 'running' | 'succeeded' | 'failed';

/** `data` payload returned by `POST /api/tasks`. */
export interface CreateTaskPayload {
  id: string;
  status: TaskStatus;
}

export interface TaskErrorPayload {
  code: string;
  message: string;
}

/** `data` payload returned by `GET /api/tasks/{id}`. */
export interface TaskPayload {
  id: string;
  status: TaskStatus;
  result: { message: string } | null;
  error: TaskErrorPayload | null;
  attempts: number;
  created_at: string;
  updated_at: string;
  started_at: string | null;
  finished_at: string | null;
}

/** Roles supported by the backend User model. */
export type UserRole = 'user' | 'admin';

/** Safe user representation returned by auth endpoints. */
export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  two_factor_enabled: boolean;
}

/** Generic success payload for operations without extra return data. */
export interface ApiActionSuccessPayload {
  success: true;
}

/** `data` payload returned by `POST /api/auth/register` and `GET /api/auth/me`. */
export interface AuthUserPayload {
  user: AuthUser;
}

export interface RegisterRequest {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export interface LoginRequest {
  email: string;
  password: string;
}

export interface LoginAuthenticatedPayload {
  two_factor_required: false;
  access_token: string;
  token_type: 'Bearer';
  expires_in: number;
  session_expires_at?: string;
  user: AuthUser;
}

export interface LoginChallengePayload {
  two_factor_required: true;
  challenge_token: string;
  expires_in: number;
}

export type LoginPayload = LoginAuthenticatedPayload | LoginChallengePayload;

export interface RefreshPayload {
  access_token: string;
  token_type: 'Bearer';
  expires_in: number;
  session_expires_at: string;
}

export interface ForgotPasswordRequest {
  email: string;
}

export interface ResetPasswordRequest {
  email: string;
  token: string;
  password: string;
  password_confirmation: string;
}

export type SecondFactorInput = { code: string } | { recovery_code: string };

export type VerifyTwoFactorRequest = { challenge_token: string } & SecondFactorInput;

export interface TwoFactorSetupRequest {
  current_password: string;
}

export interface TwoFactorSetupPayload {
  secret: string;
  otpauth_uri: string;
  expires_at: string;
}

export interface TwoFactorConfirmRequest {
  code: string;
}

export interface RecoveryCodesPayload {
  recovery_codes: string[];
}

export type TwoFactorReauthRequest = { current_password: string } & SecondFactorInput;

export type DietType = 'omnivore' | 'vegetarian' | 'vegan' | 'pescatarian' | 'flexitarian';

export type NutritionGoal = 'maintain' | 'lose_weight' | 'gain_muscle';

export interface UserProfile {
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
  created_at: string | null;
  updated_at: string | null;
}

export interface UserProfilePayload {
  user: AuthUser;
  profile: UserProfile;
}

export interface UpdateProfileRequest {
  name?: string;
  diet_type?: DietType | null;
  allergies?: string[];
  intolerances?: string[];
  food_preferences?: string[];
  food_restrictions?: string[];
  nutrition_goal?: NutritionGoal | null;
  daily_calorie_target?: number | null;
  protein_target_g?: number | null;
  carbohydrate_target_g?: number | null;
  fat_target_g?: number | null;
}

/** Where a catalog product comes from, and where its nutrition values come from (#45). */
export type IngredientOrigin = 'usda_fdc' | 'manual';

export type NutritionStatus = 'complete' | 'partial' | 'missing';

export interface IngredientAlias {
  name: string;
  locale: string | null;
}

export interface IngredientNutrition {
  energy_kcal: string | null;
  protein_g: string | null;
  carbohydrates_g: string | null;
  fat_g: string | null;
}

export interface Ingredient {
  id: number;
  name: string;
  aliases: IngredientAlias[];
  is_active: boolean;
  origin: string;
  nutrition_source: string | null;
  nutrition: IngredientNutrition | null;
  nutrition_status: NutritionStatus;
}

export interface IngredientSource {
  source: string;
  external_id: string;
  source_name: string | null;
  source_version: string | null;
  source_updated_at: string | null;
  imported_at: string | null;
}

export interface AdminIngredientDetail extends Ingredient {
  description: string | null;
  density_g_per_ml: string | null;
  created_at: string;
  updated_at: string;
  sources: IngredientSource[];
}

export interface IngredientListPayload {
  items: Ingredient[];
  pagination: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}

export type IngredientSort = 'name' | 'created_at' | 'updated_at';

export interface IngredientPayload {
  name?: string;
  description?: string | null;
  density_g_per_ml?: string | null;
  is_active?: boolean;
  aliases?: IngredientAlias[];
  nutrition?: Partial<IngredientNutrition>;
}

export interface AdminIngredientListQuery {
  q?: string;
  page?: number;
  sort?: IngredientSort;
  direction?: 'asc' | 'desc';
  nutrition_status?: NutritionStatus;
  is_active?: 'true' | 'false';
  source?: IngredientOrigin;
}

/* -------------------------------------------------------------------------- */
/* Dictionaries, Cookbook & Public Recipe Catalog (#47, #48, #49, #50)        */
/* -------------------------------------------------------------------------- */

export type UnitDimension = 'mass' | 'volume' | 'count';

export interface UnitItem {
  id: number;
  code: string;
  name: string;
  symbol: string;
  dimension: UnitDimension;
  conversion_factor: string | null;
  is_base: boolean;
  is_active: boolean;
}

export interface RecipeCategoryItem {
  id: number;
  name: string;
  slug: string;
  description: string | null;
}

export interface RecipeTagItem {
  id: number;
  name: string;
  slug: string;
}

export type RecipeVisibility = 'private' | 'public';
export type RecipeOwnerType = 'user' | 'system';
export type RecipeSource = 'manual' | 'themealdb';

export interface RecipeImageMeta {
  url: string;
  mime_type: string;
  size_bytes: number;
  width: number;
  height: number;
  updated_at: string | null;
}

export interface RecipeIngredientItem {
  id: number;
  position: number;
  ingredient_id: number | null;
  ingredient: {
    id: number;
    name: string;
    is_active: boolean;
  } | null;
  unit_id: number | null;
  unit: {
    id: number;
    code: string;
    name: string;
    symbol: string;
    dimension: UnitDimension;
    is_base: boolean;
    is_active: boolean;
  } | null;
  quantity: string | null;
  normalized_quantity: string | null;
  normalized_unit: {
    id: number;
    code: string;
    name: string;
    symbol: string;
    dimension: UnitDimension;
  } | null;
  is_normalized: boolean;
  source_ingredient_name: string | null;
  source_quantity_text: string | null;
  notes: string | null;
}

export interface RecipeStepItem {
  id: number;
  position: number;
  instruction: string;
}

export interface RecipeSummary {
  id: number;
  owner_type: RecipeOwnerType;
  title: string;
  description: string | null;
  preparation_time_minutes: number | null;
  servings: number | null;
  visibility: RecipeVisibility;
  source: RecipeSource;
  category: RecipeCategoryItem | null;
  tags: RecipeTagItem[];
  image: RecipeImageMeta | null;
  ingredients_count: number;
  steps_count: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface RecipeDetail extends RecipeSummary {
  /** Whether the currently authenticated user owns this recipe (`false` for guests). */
  is_owner?: boolean;
  ingredients: RecipeIngredientItem[];
  steps: RecipeStepItem[];
  /** Origin of an imported recipe; `null` for manual ones (#52). */
  provenance?: RecipeProvenance | null;
  missing?: RecipeMissingData;
}

export interface RecipeProvenance {
  name: string;
  url: string;
  external_id: string;
  source_url: string | null;
  category: string | null;
  area: string | null;
  meal_role: string | null;
  image: { attribution: string; license: string | null; source_url: string | null } | null;
}

/** Ids are `recipe_ingredients.id` of rows without product, quantity or unit. */
export interface RecipeMissingData {
  servings: boolean;
  preparation_time: boolean;
  ingredient_ids: number[];
  quantity_ids: number[];
  unit_ids: number[];
}

export interface ThemealdbSearchItem {
  external_id: string;
  title: string;
  category: string | null;
  area: string | null;
  catalog_recipe_id: number | null;
  my_recipe_id: number | null;
}

export interface ThemealdbSearchPayload {
  items: ThemealdbSearchItem[];
}

export interface RecipeImportResult {
  recipe_id: number;
  already_exists: boolean;
}

export type RecipeImportStart = RecipeImportResult | { id: string; status: string };

export type RecipeImportTask =
  | { id: string; status: 'queued' | 'running' }
  | { id: string; status: 'succeeded'; result: RecipeImportResult }
  | { id: string; status: 'failed'; error: TaskErrorPayload };

export interface RecipeListPayload {
  items: RecipeSummary[];
  pagination: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}

export type RecipeSort = 'created_at' | 'updated_at' | 'title' | 'preparation_time_minutes';
export type PublicRecipeSort = 'created_at' | 'title' | 'preparation_time_minutes';
export type PublicRecipeDietFilter = 'vegan' | 'vegetarian' | 'pescatarian';

export interface RecipeListQuery {
  q?: string;
  category_id?: number;
  tag?: string;
  visibility?: RecipeVisibility;
  max_preparation_time?: number;
  sort?: RecipeSort;
  direction?: 'asc' | 'desc';
  page?: number;
  per_page?: number;
}

export interface PublicRecipeListQuery {
  q?: string;
  category_id?: number;
  tag?: string;
  max_preparation_time?: number;
  diet?: PublicRecipeDietFilter;
  sort?: PublicRecipeSort;
  direction?: 'asc' | 'desc';
  page?: number;
  per_page?: number;
}

export interface CreateRecipeIngredientInput {
  ingredient_id: number;
  unit_id: number;
  quantity: string;
  notes?: string | null;
}

export interface UpdateRecipeIngredientInput {
  id?: number | null;
  ingredient_id?: number | null;
  unit_id?: number | null;
  quantity?: string | null;
  notes?: string | null;
  source_ingredient_name?: string | null;
  source_quantity_text?: string | null;
}

export interface RecipeStepInput {
  instruction: string;
}

export interface CreateRecipeRequestPayload {
  title: string;
  description?: string | null;
  preparation_time_minutes?: number | null;
  servings: number;
  category_id?: number | null;
  visibility?: RecipeVisibility;
  tags?: string[];
  ingredients: CreateRecipeIngredientInput[];
  steps: RecipeStepInput[];
}

/** Imported recipes may lack `servings`; the field is then left out. */
export interface UpdateRecipeRequestPayload {
  title?: string;
  description?: string | null;
  preparation_time_minutes?: number | null;
  servings?: number;
  category_id?: number | null;
  visibility?: RecipeVisibility;
  tags?: string[];
  ingredients?: UpdateRecipeIngredientInput[];
  steps?: RecipeStepInput[];
}

export interface ScaledRecipeIngredientItem {
  id: number;
  position: number;
  ingredient_id: number | null;
  ingredient: {
    id: number;
    name: string;
    is_active: boolean;
  } | null;
  unit_id: number | null;
  unit: {
    id: number;
    code: string;
    name: string;
    symbol: string;
    dimension: UnitDimension;
  } | null;
  source_quantity: string | null;
  scaled_quantity: string | null;
  source_ingredient_name: string | null;
  source_quantity_text: string | null;
  notes: string | null;
  failure: 'missing_quantity' | 'result_out_of_range' | null;
}

export interface ScaledRecipePayload {
  recipe_id: number;
  base_servings: number | null;
  target_servings: number;
  factor: string | null;
  failure: 'missing_servings' | null;
  ingredients: ScaledRecipeIngredientItem[];
}

/* -------------------------------------------------------------------------- */
/* Recipe Nutrition (#48)                                                     */
/* -------------------------------------------------------------------------- */

export type RecipeNutritionStatus = 'complete' | 'partial' | 'unavailable';

export interface RecipeNutritionValue {
  value: string | null;
  status: RecipeNutritionStatus;
}

export interface RecipeNutritionBreakdown {
  status: RecipeNutritionStatus;
  energy_kcal: RecipeNutritionValue;
  protein_g: RecipeNutritionValue;
  carbohydrates_g: RecipeNutritionValue;
  fat_g: RecipeNutritionValue;
}

export interface RecipeNutritionIssue {
  code: string;
  recipe_ingredient_id: number | null;
  nutrients: string[];
  scopes: string[];
}

export interface RecipeNutritionPayload {
  recipe_id: number;
  base_servings: number | null;
  target_servings: number | null;
  total: RecipeNutritionBreakdown;
  per_serving: RecipeNutritionBreakdown;
  for_target_servings: RecipeNutritionBreakdown;
  status: RecipeNutritionStatus;
  issues: RecipeNutritionIssue[];
}

/* -------------------------------------------------------------------------- */
/* Recipe Dietary Classification & Profile Compatibility (#49)                */
/* -------------------------------------------------------------------------- */

export type DietaryPropertyType = 'diet' | 'allergen' | 'intolerance' | 'restriction';
export type DietaryPropertyStatus = 'present' | 'absent' | 'may_contain' | 'unknown';

export interface DietaryClassificationReason {
  kind: string;
  status: DietaryPropertyStatus;
  property_code: string | null;
  source: string | null;
  recipe_ingredient_id: number | null;
}

export interface DietaryPropertyClassification {
  type: DietaryPropertyType;
  code: string;
  status: DietaryPropertyStatus;
  incomplete: boolean;
  has_conflict: boolean;
  decisive_recipe_ingredient_ids: number[];
  reasons: DietaryClassificationReason[];
}

export interface RecipeDietaryClassificationPayload {
  recipe_id: number;
  properties: DietaryPropertyClassification[];
}

export type RecipeCompatibilityStatus = 'compatible' | 'unknown' | 'incompatible';

export interface RecipeCompatibilityRequirement {
  field: 'diet_type' | 'allergies' | 'intolerances' | 'food_restrictions';
  value: string;
  status: RecipeCompatibilityStatus;
  reason: string;
  classification: DietaryPropertyClassification | null;
  product_id: number | null;
  recipe_ingredient_ids: number[];
}

export interface RecipeCompatibilityPreference {
  field: 'diet_type' | 'food_preferences';
  value: string;
  fulfilled: boolean | null;
}

export interface RecipeCompatibilityPayload {
  recipe_id: number;
  status: RecipeCompatibilityStatus;
  requirements: RecipeCompatibilityRequirement[];
  preferences: RecipeCompatibilityPreference[];
}
