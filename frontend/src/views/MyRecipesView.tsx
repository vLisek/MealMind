import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router';
import { getApiErrorMessage } from '../auth/errorMessages';
import {
  Alert,
  Button,
  Card,
  EmptyState,
  ErrorState,
  FormField,
  Input,
  LoadingState,
} from '../components/ui';
import {
  formatPreparationTime,
  formatServings,
  formatVisibilityLabel,
  getSelectedSortKey,
  parseRecipeListParams,
  RECIPE_SORT_OPTIONS,
  serializeRecipeListParams,
} from '../recipes/format';
import { RecipeImage } from '../recipes/RecipeImage';
import { listMyRecipes, listRecipeCategories } from '../services/recipesApi';
import type {
  RecipeCategoryItem,
  RecipeListPayload,
  RecipeListQuery,
  RecipeVisibility,
} from '../types/api';

interface LocationState {
  notice?: string;
}

export function MyRecipesView() {
  const [searchParams, setSearchParams] = useSearchParams();
  const location = useLocation();
  const navigate = useNavigate();

  const notice = (location.state as LocationState | null)?.notice ?? null;

  const query = useMemo(() => parseRecipeListParams(searchParams), [searchParams]);
  const queryKey = searchParams.toString();

  const [draftSearch, setDraftSearch] = useState<{ key: string; value: string } | null>(null);
  const [draftMaxTime, setDraftMaxTime] = useState<{ key: string; value: string } | null>(null);
  const [filterError, setFilterError] = useState<string | null>(null);
  const [reloadNonce, setReloadNonce] = useState(0);

  const [categories, setCategories] = useState<RecipeCategoryItem[]>([]);
  const [listState, setListState] = useState<{
    key: string;
    payload: RecipeListPayload | null;
    error: string | null;
  } | null>(null);

  const searchInput = draftSearch?.key === queryKey ? draftSearch.value : (query.q ?? '');
  const maxTimeInput =
    draftMaxTime?.key === queryKey
      ? draftMaxTime.value
      : query.max_preparation_time !== undefined
        ? String(query.max_preparation_time)
        : '';

  useEffect(() => {
    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await listRecipeCategories({ signal: controller.signal });
      if (active && result.ok) {
        setCategories(result.data.items);
      }
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, []);

  const requestKey = `${queryKey}|${reloadNonce}`;

  useEffect(() => {
    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await listMyRecipes(query, { signal: controller.signal });

      if (!active) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind !== 'request_aborted') {
          setListState({
            key: requestKey,
            payload: null,
            error: getApiErrorMessage(result.error),
          });
        }
        return;
      }

      setListState({
        key: requestKey,
        payload: result.data,
        error: null,
      });
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [query, requestKey]);

  const isLoading = !listState || listState.key !== requestKey;
  const payload = listState?.key === requestKey ? listState.payload : null;
  const error = listState?.key === requestKey ? listState.error : null;

  const hasActiveFilters = Boolean(
    query.q ||
    query.category_id !== undefined ||
    query.tag ||
    query.visibility !== undefined ||
    query.max_preparation_time !== undefined,
  );

  const updateQuery = (patch: Partial<RecipeListQuery>, resetPage = true) => {
    const next: RecipeListQuery = {
      ...query,
      ...patch,
      ...(resetPage ? { page: undefined } : {}),
    };
    setSearchParams(serializeRecipeListParams(next));
  };

  const handleFilterSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setFilterError(null);

    const trimmedTime = maxTimeInput.trim();
    let parsedTime: number | undefined;

    if (trimmedTime !== '') {
      if (!/^\d+$/.test(trimmedTime)) {
        setFilterError('Maksymalny czas przygotowania musi być liczbą całkowitą w minutach.');
        return;
      }
      parsedTime = Number.parseInt(trimmedTime, 10);
      if (parsedTime < 0 || parsedTime > 10080) {
        setFilterError('Maksymalny czas przygotowania musi mieścić się w zakresie 0–10 080 minut.');
        return;
      }
    }

    updateQuery({
      q: searchInput.trim() || undefined,
      max_preparation_time: parsedTime,
    });
  };

  const handleClearFilters = () => {
    setDraftSearch(null);
    setDraftMaxTime(null);
    setFilterError(null);
    setSearchParams(new URLSearchParams());
  };

  const handleSortChange = (combined: string) => {
    const option = RECIPE_SORT_OPTIONS.find((item) => item.value === combined);
    if (!option) {
      return;
    }

    updateQuery({
      sort: option.sort,
      direction: option.direction,
    });
  };

  const handleDismissNotice = () => {
    navigate(location.pathname + location.search, { replace: true, state: null });
  };

  return (
    <div className="recipes-view">
      <Card
        title="Moje przepisy"
        description="Twoja osobista książka kucharska. Dodawaj własne przepisy, skaluj porcje i zarządzaj ich widocznością."
        headingLevel={1}
        headerActions={
          <Link to="/recipes/new" className="ui-button ui-button--primary ui-button--md">
            Dodaj przepis
          </Link>
        }
      >
        {notice && (
          <Alert
            variant="success"
            actions={
              <Button variant="ghost" size="sm" onClick={handleDismissNotice}>
                Ukryj
              </Button>
            }
          >
            {notice}
          </Alert>
        )}

        <form className="recipes-filters" onSubmit={handleFilterSubmit} noValidate>
          <div className="recipes-filters__search">
            <FormField label="Szukaj po nazwie lub tagu">
              {({ id }) => (
                <Input
                  id={id}
                  type="search"
                  placeholder="Np. naleśniki, szybkie…"
                  maxLength={100}
                  value={searchInput}
                  onChange={(event) => setDraftSearch({ key: queryKey, value: event.target.value })}
                />
              )}
            </FormField>
          </div>

          <FormField label="Kategoria">
            {({ id }) => (
              <select
                id={id}
                className="catalog-select"
                value={query.category_id !== undefined ? String(query.category_id) : ''}
                onChange={(event) =>
                  updateQuery({
                    category_id: event.target.value
                      ? Number.parseInt(event.target.value, 10)
                      : undefined,
                  })
                }
              >
                <option value="">Wszystkie kategorie</option>
                {categories.map((category) => (
                  <option key={category.id} value={String(category.id)}>
                    {category.name}
                  </option>
                ))}
              </select>
            )}
          </FormField>

          <FormField label="Widoczność">
            {({ id }) => (
              <select
                id={id}
                className="catalog-select"
                value={query.visibility ?? ''}
                onChange={(event) =>
                  updateQuery({
                    visibility: (event.target.value || undefined) as RecipeVisibility | undefined,
                  })
                }
              >
                <option value="">Wszystkie</option>
                <option value="private">Prywatne</option>
                <option value="public">Publiczne</option>
              </select>
            )}
          </FormField>

          <FormField label="Maks. czas (min)" error={filterError ?? undefined}>
            {({ id, describedBy, invalid }) => (
              <Input
                id={id}
                type="text"
                inputMode="numeric"
                placeholder="np. 30"
                value={maxTimeInput}
                invalid={invalid}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setDraftMaxTime({ key: queryKey, value: event.target.value });
                  setFilterError(null);
                }}
              />
            )}
          </FormField>

          <FormField label="Sortowanie">
            {({ id }) => (
              <select
                id={id}
                className="catalog-select"
                value={getSelectedSortKey(query)}
                onChange={(event) => handleSortChange(event.target.value)}
              >
                {RECIPE_SORT_OPTIONS.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
            )}
          </FormField>

          <div className="recipes-filters__actions">
            <Button type="submit" variant="primary">
              Zastosuj
            </Button>
            {hasActiveFilters && (
              <Button type="button" variant="secondary" onClick={handleClearFilters}>
                Wyczyść filtry
              </Button>
            )}
          </div>
        </form>

        {query.tag && (
          <div className="recipes-active-tag">
            <span>
              Aktywny filtr tagu: <strong>#{query.tag}</strong>
            </span>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => updateQuery({ tag: undefined })}
            >
              Usuń filtr tagu
            </Button>
          </div>
        )}
      </Card>

      {isLoading ? (
        <LoadingState
          title="Ładowanie przepisów…"
          description="Pobieranie Twojej książki kucharskiej."
        />
      ) : error ? (
        <ErrorState
          title="Nie udało się pobrać przepisów"
          description={error}
          actionLabel="Spróbuj ponownie"
          onAction={() => setReloadNonce((n) => n + 1)}
        />
      ) : !payload || payload.items.length === 0 ? (
        hasActiveFilters ? (
          <EmptyState
            title="Brak przepisów spełniających kryteria"
            description="Zmień wyszukiwaną frazę lub wyczyść aktywne filtry, aby zobaczyć wszystkie przepisy."
            action={
              <Button variant="secondary" onClick={handleClearFilters}>
                Wyczyść filtry
              </Button>
            }
          />
        ) : (
          <EmptyState
            title="Nie masz jeszcze żadnych przepisów"
            description="Dodaj swój pierwszy przepis ze składnikami, krokami przygotowania i zdjęciem."
            action={
              <Link to="/recipes/new" className="ui-button ui-button--primary ui-button--md">
                Dodaj pierwszy przepis
              </Link>
            }
          />
        )
      ) : (
        <>
          <p className="catalog-summary">
            Znaleziono przepisów: <strong>{payload.pagination.total}</strong> (strona{' '}
            {payload.pagination.page} z {payload.pagination.last_page}).
          </p>

          <ul className="recipes-grid">
            {payload.items.map((recipe) => (
              <li key={recipe.id} className="recipe-card">
                <Link to={`/recipes/${recipe.id}`} className="recipe-card__media-link">
                  <RecipeImage
                    recipeId={recipe.id}
                    title={recipe.title}
                    image={recipe.image}
                    variant="card"
                  />
                </Link>

                <div className="recipe-card__body">
                  <div className="recipe-card__badges">
                    <span
                      className={`catalog-badge ${
                        recipe.visibility === 'public'
                          ? 'catalog-badge--active'
                          : 'recipes-badge--private'
                      }`}
                    >
                      {formatVisibilityLabel(recipe.visibility)}
                    </span>
                    {recipe.category && (
                      <span className="catalog-badge">{recipe.category.name}</span>
                    )}
                  </div>

                  <h2 className="recipe-card__title">
                    <Link to={`/recipes/${recipe.id}`} className="recipe-card__title-link">
                      {recipe.title}
                    </Link>
                  </h2>

                  {recipe.description && (
                    <p className="recipe-card__description">{recipe.description}</p>
                  )}

                  <dl className="recipe-card__meta">
                    <div>
                      <dt>Czas</dt>
                      <dd>{formatPreparationTime(recipe.preparation_time_minutes)}</dd>
                    </div>
                    <div>
                      <dt>Porcje</dt>
                      <dd>{formatServings(recipe.servings)}</dd>
                    </div>
                    <div>
                      <dt>Składniki</dt>
                      <dd>{recipe.ingredients_count}</dd>
                    </div>
                    <div>
                      <dt>Kroki</dt>
                      <dd>{recipe.steps_count}</dd>
                    </div>
                  </dl>

                  {recipe.tags.length > 0 && (
                    <ul className="recipe-tag-list" aria-label="Tagi przepisu">
                      {recipe.tags.map((tag) => (
                        <li key={tag.id}>
                          <button
                            type="button"
                            className="recipe-tag-chip"
                            onClick={() => updateQuery({ tag: tag.slug })}
                          >
                            #{tag.name}
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}

                  <div className="recipe-card__actions">
                    <Link
                      to={`/recipes/${recipe.id}`}
                      className="ui-button ui-button--secondary ui-button--sm"
                    >
                      Szczegóły
                    </Link>
                    <Link
                      to={`/recipes/${recipe.id}/edit`}
                      className="ui-button ui-button--ghost ui-button--sm"
                    >
                      Edytuj
                    </Link>
                  </div>
                </div>
              </li>
            ))}
          </ul>

          {payload.pagination.last_page > 1 && (
            <nav className="catalog-pagination" aria-label="Paginacja listy przepisów">
              <Button
                variant="secondary"
                size="sm"
                disabled={payload.pagination.page <= 1}
                onClick={() => updateQuery({ page: payload.pagination.page - 1 }, false)}
              >
                Poprzednia
              </Button>
              <span className="catalog-summary">
                Strona {payload.pagination.page} z {payload.pagination.last_page}
              </span>
              <Button
                variant="secondary"
                size="sm"
                disabled={payload.pagination.page >= payload.pagination.last_page}
                onClick={() => updateQuery({ page: payload.pagination.page + 1 }, false)}
              >
                Następna
              </Button>
            </nav>
          )}
        </>
      )}
    </div>
  );
}
