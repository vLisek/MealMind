import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { useOptionalAuth } from '../auth';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Alert, Button, Card, ErrorState, Input, LoadingState } from '../components/ui';
import { DeleteRecipeAction } from '../recipes/DeleteRecipeAction';
import {
  formatPreparationTime,
  formatQuantity,
  formatRecipeOriginLabel,
  formatServings,
  formatVisibilityLabel,
} from '../recipes/format';
import { RecipeCompatibilityPanel } from '../recipes/RecipeCompatibilityPanel';
import { RecipeDietaryPanel } from '../recipes/RecipeDietaryPanel';
import { RecipeImage } from '../recipes/RecipeImage';
import { RecipeNutritionPanel } from '../recipes/RecipeNutritionPanel';
import { RecipeSourcePanel } from '../recipes/RecipeSourcePanel';
import { getRecipe, getScaledRecipe } from '../services/recipesApi';
import type { RecipeDetail, ScaledRecipePayload } from '../types/api';

interface LocationState {
  notice?: string;
  fromCatalogSearch?: string;
}

export interface RecipeDetailViewProps {
  mode?: 'cookbook' | 'public';
  /** Extension slot prepared for integrating ratings and comments in #53. */
  reviewsSlot?: ReactNode;
}

const MIN_SERVINGS = 1;
const MAX_SERVINGS = 100;

function sanitizeCatalogSearch(raw: unknown): string {
  if (typeof raw !== 'string' || raw === '') {
    return '';
  }

  return raw.startsWith('?') ? raw : '';
}

export function RecipeDetailView({ mode = 'cookbook', reviewsSlot }: RecipeDetailViewProps) {
  const auth = useOptionalAuth();
  const { recipeId: rawId } = useParams();
  const location = useLocation();
  const navigate = useNavigate();

  const locationState = (location.state as LocationState | null) ?? null;
  const notice = locationState?.notice ?? null;
  const catalogBackSearch = sanitizeCatalogSearch(locationState?.fromCatalogSearch);

  const isPublicMode = mode === 'public';
  const backPath = isPublicMode ? `/catalog${catalogBackSearch}` : '/recipes';
  const backLabel = isPublicMode
    ? '← Wróć do publicznego katalogu'
    : '← Wróć do listy Moje przepisy';
  const tagBasePath = isPublicMode ? '/catalog' : '/recipes';

  const parsedId = rawId && /^[1-9]\d{0,17}$/.test(rawId) ? Number.parseInt(rawId, 10) : null;
  const isAuthInitializing = auth?.isInitializing ?? false;
  const authScopeKey = auth ? `${auth.sessionEpoch}:${auth.user?.id ?? 'guest'}` : 'standalone';

  const [reloadNonce, setReloadNonce] = useState(0);
  const [scaleReloadNonce, setScaleReloadNonce] = useState(0);
  const [detailState, setDetailState] = useState<{
    key: string;
    recipe: RecipeDetail | null;
    error: string | null;
    notFound: boolean;
  } | null>(null);

  const [selectedServings, setSelectedServings] = useState<{
    recipeId: number;
    value: number;
    inputText: string;
  } | null>(null);
  const [servingsInputError, setServingsInputError] = useState<string | null>(null);

  const [scaledState, setScaledState] = useState<{
    key: string;
    payload: ScaledRecipePayload | null;
    error: string | null;
  } | null>(null);

  const requestKey = `${parsedId ?? 'invalid'}|${authScopeKey}|${reloadNonce}`;

  useEffect(() => {
    if (parsedId === null || isAuthInitializing) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await getRecipe(parsedId, { signal: controller.signal });

      if (!active) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind !== 'request_aborted') {
          setDetailState({
            key: requestKey,
            recipe: null,
            error: getApiErrorMessage(result.error),
            notFound: result.error.status === 404,
          });
        }
        return;
      }

      setDetailState({
        key: requestKey,
        recipe: result.data,
        error: null,
        notFound: false,
      });
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [isAuthInitializing, parsedId, requestKey]);

  const recipe = detailState?.key === requestKey ? detailState.recipe : null;
  const baseServings = recipe?.servings ?? null;
  const activeTargetServings =
    recipe && selectedServings?.recipeId === recipe.id ? selectedServings.value : baseServings;
  const activeServingsInput =
    recipe && selectedServings?.recipeId === recipe.id
      ? selectedServings.inputText
      : baseServings !== null
        ? String(baseServings)
        : '';

  const shouldFetchScaled =
    recipe !== null &&
    baseServings !== null &&
    activeTargetServings !== null &&
    activeTargetServings !== baseServings;

  const scaleKey =
    shouldFetchScaled && recipe && activeTargetServings !== null
      ? `${recipe.id}:${activeTargetServings}:${authScopeKey}:${scaleReloadNonce}`
      : null;

  useEffect(() => {
    if (!scaleKey || !recipe || activeTargetServings === null) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await getScaledRecipe(recipe.id, activeTargetServings, {
        signal: controller.signal,
      });

      if (!active) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind !== 'request_aborted') {
          setScaledState({
            key: scaleKey,
            payload: null,
            error: getApiErrorMessage(result.error),
          });
        }
        return;
      }

      setScaledState({
        key: scaleKey,
        payload: result.data,
        error: null,
      });
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [activeTargetServings, recipe, scaleKey]);

  const ingredientNamesById = useMemo(() => {
    const map = new Map<number, string>();
    if (!recipe) {
      return map;
    }
    for (const item of recipe.ingredients) {
      map.set(item.id, item.ingredient?.name ?? item.source_ingredient_name ?? 'Składnik');
    }
    return map;
  }, [recipe]);

  if (parsedId === null) {
    return (
      <ErrorState
        title="Nie znaleziono przepisu"
        description="Podany identyfikator przepisu jest nieprawidłowy."
        action={
          <Link to={backPath} className="ui-button ui-button--secondary ui-button--md">
            {isPublicMode ? 'Wróć do katalogu' : 'Wróć do listy przepisów'}
          </Link>
        }
      />
    );
  }

  const isLoading = isAuthInitializing || !detailState || detailState.key !== requestKey;

  if (isLoading) {
    return (
      <LoadingState title="Ładowanie przepisu…" description="Pobieranie szczegółów przepisu." />
    );
  }

  if (!recipe) {
    return (
      <ErrorState
        title={detailState.notFound ? 'Nie znaleziono przepisu' : 'Nie udało się wczytać przepisu'}
        description={
          detailState.notFound
            ? 'Ten przepis nie istnieje albo nie masz do niego dostępu.'
            : (detailState.error ?? 'Wystąpił błąd podczas pobierania przepisu.')
        }
        action={
          <div className="catalog-actions">
            {!detailState.notFound && (
              <Button variant="primary" onClick={() => setReloadNonce((n) => n + 1)}>
                Spróbuj ponownie
              </Button>
            )}
            <Link to={backPath} className="ui-button ui-button--secondary ui-button--md">
              {isPublicMode ? 'Wróć do katalogu' : 'Wróć do listy przepisów'}
            </Link>
          </div>
        }
      />
    );
  }

  // Owners can edit/delete their own recipes from both cookbook and catalog views;
  // guests and non-owners only see read-only actions.
  const canManageRecipe = isPublicMode
    ? Boolean(auth?.isAuthenticated && recipe.is_owner === true)
    : recipe.is_owner !== false;

  const isScaling = Boolean(scaleKey && (!scaledState || scaledState.key !== scaleKey));
  const scaledPayload = scaleKey && scaledState?.key === scaleKey ? scaledState.payload : null;
  const scalingError = scaleKey && scaledState?.key === scaleKey ? scaledState.error : null;

  // Keep ingredients and nutrition strictly synchronized on the same confirmed
  // serving count: while scaling is in flight both show loading; on scaling
  // error both stay on baseServings rather than mixing base and target counts.
  const confirmedServings = shouldFetchScaled
    ? scaledPayload
      ? scaledPayload.target_servings
      : baseServings
    : baseServings;

  const setTargetServings = (nextValue: number) => {
    const clamped = Math.min(MAX_SERVINGS, Math.max(MIN_SERVINGS, nextValue));
    setServingsInputError(null);
    setSelectedServings({
      recipeId: recipe.id,
      value: clamped,
      inputText: String(clamped),
    });
  };

  const handleServingsInputChange = (raw: string) => {
    setSelectedServings((prev) => ({
      recipeId: recipe.id,
      value: prev?.recipeId === recipe.id ? prev.value : (baseServings ?? 1),
      inputText: raw,
    }));

    const trimmed = raw.trim();
    if (trimmed === '') {
      setServingsInputError('Podaj liczbę porcji z zakresu 1–100.');
      return;
    }

    if (!/^\d+$/.test(trimmed)) {
      setServingsInputError('Liczba porcji musi być liczbą całkowitą.');
      return;
    }

    const parsed = Number.parseInt(trimmed, 10);
    if (parsed < MIN_SERVINGS || parsed > MAX_SERVINGS) {
      setServingsInputError('Liczba porcji musi mieścić się w zakresie od 1 do 100.');
      return;
    }

    setServingsInputError(null);
    setSelectedServings({
      recipeId: recipe.id,
      value: parsed,
      inputText: trimmed,
    });
  };

  const displayedIngredients = scaledPayload
    ? scaledPayload.ingredients.map((item) => ({
        id: item.id,
        name: item.ingredient?.name ?? item.source_ingredient_name ?? 'Składnik',
        isInactive: item.ingredient !== null && !item.ingredient.is_active,
        quantity: item.scaled_quantity,
        sourceQuantityText: item.source_quantity_text,
        unitSymbol: item.unit?.symbol ?? null,
        notes: item.notes,
        scalingFailure: item.failure,
      }))
    : recipe.ingredients.map((item) => ({
        id: item.id,
        name: item.ingredient?.name ?? item.source_ingredient_name ?? 'Składnik',
        isInactive: item.ingredient !== null && !item.ingredient.is_active,
        quantity: item.quantity,
        sourceQuantityText: item.source_quantity_text,
        unitSymbol: item.unit?.symbol ?? null,
        notes: item.notes,
        scalingFailure: null as 'missing_quantity' | 'result_out_of_range' | null,
      }));

  return (
    <div className="recipes-view">
      <p className="catalog-back">
        <Link to={backPath}>{backLabel}</Link>
      </p>

      {notice && (
        <Alert
          variant="success"
          actions={
            <Button
              variant="ghost"
              size="sm"
              onClick={() => navigate(location.pathname, { replace: true, state: null })}
            >
              Ukryj
            </Button>
          }
        >
          {notice}
        </Alert>
      )}

      <Card
        title={recipe.title}
        headingLevel={1}
        headerActions={
          canManageRecipe ? (
            <Link
              to={`/recipes/${recipe.id}/edit`}
              className="ui-button ui-button--secondary ui-button--sm"
            >
              Edytuj
            </Link>
          ) : undefined
        }
        footer={
          canManageRecipe ? (
            <DeleteRecipeAction
              recipeId={recipe.id}
              recipeTitle={recipe.title}
              onDeleted={() =>
                navigate('/recipes', {
                  replace: true,
                  state: { notice: `Przepis „${recipe.title}” został usunięty.` },
                })
              }
            />
          ) : undefined
        }
      >
        <div className="recipe-detail__hero">
          <RecipeImage
            recipeId={recipe.id}
            title={recipe.title}
            image={recipe.image}
            variant="detail"
          />

          <div className="recipe-detail__summary">
            <div className="recipe-card__badges">
              {(!isPublicMode || canManageRecipe) && (
                <span
                  className={`catalog-badge ${
                    recipe.visibility === 'public'
                      ? 'catalog-badge--active'
                      : 'recipes-badge--private'
                  }`}
                >
                  {formatVisibilityLabel(recipe.visibility)}
                </span>
              )}
              <span className="catalog-badge recipes-badge--origin">
                {formatRecipeOriginLabel(recipe.source, recipe.owner_type)}
              </span>
              {recipe.category && <span className="catalog-badge">{recipe.category.name}</span>}
            </div>

            <dl className="catalog-facts">
              <div className="catalog-facts__row">
                <dt>Czas przygotowania</dt>
                <dd>{formatPreparationTime(recipe.preparation_time_minutes)}</dd>
              </div>
              <div className="catalog-facts__row">
                <dt>Bazowa liczba porcji</dt>
                <dd>{formatServings(recipe.servings)}</dd>
              </div>
              <div className="catalog-facts__row">
                <dt>Pochodzenie</dt>
                <dd>{formatRecipeOriginLabel(recipe.source, recipe.owner_type)}</dd>
              </div>
              <div className="catalog-facts__row">
                <dt>Liczba składników</dt>
                <dd>{recipe.ingredients.length}</dd>
              </div>
              <div className="catalog-facts__row">
                <dt>Liczba kroków</dt>
                <dd>{recipe.steps.length}</dd>
              </div>
            </dl>

            {recipe.tags.length > 0 && (
              <ul className="recipe-tag-list" aria-label="Tagi przepisu">
                {recipe.tags.map((tag) => (
                  <li key={tag.id}>
                    <Link
                      to={`${tagBasePath}?tag=${encodeURIComponent(tag.slug)}`}
                      className="recipe-tag-chip"
                    >
                      #{tag.name}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </div>

        {recipe.description && (
          <div className="recipe-detail__description">
            <h2 className="recipe-section-heading">Opis</h2>
            <p className="recipe-detail__text">{recipe.description}</p>
          </div>
        )}
      </Card>

      {recipe.provenance && (
        <RecipeSourcePanel
          key={`${recipe.id}:${authScopeKey}`}
          recipe={recipe}
          provenance={recipe.provenance}
          canEdit={canManageRecipe}
          // Only the catalog original: another user's copy may have been edited.
          canImport={Boolean(
            auth?.isAuthenticated && recipe.is_owner === false && recipe.owner_type === 'system',
          )}
        />
      )}

      <div className="recipe-detail__columns">
        <Card title="Składniki" headingLevel={2}>
          {baseServings !== null && activeTargetServings !== null ? (
            <div className="recipe-scaler" aria-label="Skalowanie liczby porcji">
              <div className="recipe-scaler__controls">
                <span className="recipe-scaler__label">Liczba porcji:</span>
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  aria-label="Zmniejsz liczbę porcji"
                  disabled={activeTargetServings <= MIN_SERVINGS}
                  onClick={() => setTargetServings(activeTargetServings - 1)}
                >
                  −
                </Button>
                <Input
                  type="text"
                  inputMode="numeric"
                  aria-label="Docelowa liczba porcji"
                  className="recipe-scaler__input"
                  value={activeServingsInput}
                  invalid={servingsInputError !== null}
                  onChange={(event) => handleServingsInputChange(event.target.value)}
                />
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  aria-label="Zwiększ liczbę porcji"
                  disabled={activeTargetServings >= MAX_SERVINGS}
                  onClick={() => setTargetServings(activeTargetServings + 1)}
                >
                  +
                </Button>
                {activeTargetServings !== baseServings && (
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setTargetServings(baseServings)}
                  >
                    Przywróć bazowe ({baseServings})
                  </Button>
                )}
              </div>

              {servingsInputError && (
                <p className="recipe-scaler__error" role="alert">
                  {servingsInputError}
                </p>
              )}

              {isScaling && !servingsInputError && (
                <p className="recipe-scaler__hint">
                  Przeliczanie ilości składników dla {formatServings(activeTargetServings)}…
                </p>
              )}

              {!isScaling &&
                !scalingError &&
                !servingsInputError &&
                scaledPayload !== null &&
                confirmedServings !== null &&
                confirmedServings !== baseServings && (
                  <p className="recipe-scaler__hint">
                    Podgląd dla {formatServings(confirmedServings)} (oryginalny przepis dla{' '}
                    {formatServings(baseServings)} pozostaje bez zmian).
                  </p>
                )}

              {scalingError && (
                <Alert
                  variant="error"
                  actions={
                    <Button
                      type="button"
                      variant="secondary"
                      size="sm"
                      onClick={() => setScaleReloadNonce((n) => n + 1)}
                    >
                      Spróbuj ponownie
                    </Button>
                  }
                >
                  {scalingError} Wyświetlane ilości składników i wartości odżywcze dotyczą bazowej
                  liczby porcji ({formatServings(baseServings)}).
                </Alert>
              )}
            </div>
          ) : (
            <p className="catalog-summary">
              Ten przepis nie ma określonej bazowej liczby porcji — skalowanie jest niedostępne.
            </p>
          )}

          {isScaling ? (
            <LoadingState
              size="sm"
              title="Przeliczanie składników…"
              description={`Pobieranie przeskalowanych ilości dla ${formatServings(activeTargetServings)}.`}
            />
          ) : displayedIngredients.length === 0 ? (
            <p className="catalog-summary">Ten przepis nie ma jeszcze zapisanych składników.</p>
          ) : (
            <ul className="recipe-ingredients-list">
              {displayedIngredients.map((item) => {
                const formattedQty = formatQuantity(item.quantity);
                const measureText =
                  item.scalingFailure === 'result_out_of_range'
                    ? 'poza zakresem'
                    : formattedQty !== ''
                      ? item.unitSymbol
                        ? `${formattedQty} ${item.unitSymbol}`
                        : formattedQty
                      : (item.sourceQuantityText ?? 'według uznania');

                return (
                  <li key={item.id} className="recipe-ingredients-list__item">
                    <div className="recipe-ingredients-list__main">
                      <span className="recipe-ingredients-list__name">{item.name}</span>
                      {item.isInactive && (
                        <span className="catalog-badge catalog-badge--inactive">Nieaktywny</span>
                      )}
                      {item.notes && (
                        <span className="recipe-ingredients-list__notes">({item.notes})</span>
                      )}
                    </div>
                    <span className="recipe-ingredients-list__amount">{measureText}</span>
                  </li>
                );
              })}
            </ul>
          )}
        </Card>

        <Card title="Sposób przygotowania" headingLevel={2}>
          {recipe.steps.length === 0 ? (
            <p className="catalog-summary">
              Ten przepis nie ma jeszcze zapisanych kroków przygotowania.
            </p>
          ) : (
            <ol className="recipe-steps-list">
              {recipe.steps.map((step) => (
                <li key={step.id} className="recipe-steps-list__item">
                  <span className="recipe-steps-list__number" aria-hidden="true">
                    {step.position}
                  </span>
                  <p className="recipe-steps-list__text">{step.instruction}</p>
                </li>
              ))}
            </ol>
          )}
        </Card>
      </div>

      <RecipeNutritionPanel
        recipeId={recipe.id}
        baseServings={baseServings}
        targetServings={confirmedServings}
        waitingForScaling={isScaling}
      />

      <div className="recipe-detail__insights">
        <RecipeDietaryPanel recipeId={recipe.id} ingredientNamesById={ingredientNamesById} />
        <RecipeCompatibilityPanel recipeId={recipe.id} ingredientNamesById={ingredientNamesById} />
      </div>

      {reviewsSlot && <section className="recipe-detail__reviews">{reviewsSlot}</section>}
    </div>
  );
}

export function PublicRecipeDetailView() {
  return <RecipeDetailView mode="public" />;
}
