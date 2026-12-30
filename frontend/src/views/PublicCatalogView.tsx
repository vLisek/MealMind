import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useOptionalAuth } from '../auth';
import { getApiErrorMessage } from '../auth/errorMessages';
import {
  Button,
  Card,
  EmptyState,
  ErrorState,
  FormField,
  Input,
  LoadingState,
} from '../components/ui';
import {
  getSelectedPublicSortKey,
  parsePublicRecipeListParams,
  PUBLIC_DIET_OPTIONS,
  PUBLIC_RECIPE_SORT_OPTIONS,
  serializePublicRecipeListParams,
} from '../recipes/format';
import { RecipeCard } from '../recipes/RecipeCard';
import {
  listPublicRecipes,
  listPublicRecipeTags,
  listRecipeCategories,
} from '../services/recipesApi';
import type {
  PublicRecipeDietFilter,
  PublicRecipeListQuery,
  RecipeCategoryItem,
  RecipeListPayload,
  RecipeTagItem,
} from '../types/api';

export function PublicCatalogView() {
  const auth = useOptionalAuth();
  const [searchParams, setSearchParams] = useSearchParams();

  const query = useMemo(() => parsePublicRecipeListParams(searchParams), [searchParams]);
  const queryKey = searchParams.toString();
  const urlSearchValue = query.q ?? '';
  const urlMaxTimeValue =
    query.max_preparation_time !== undefined ? String(query.max_preparation_time) : '';

  const isAuthInitializing = auth?.isInitializing ?? false;
  const authScopeKey = auth ? `${auth.sessionEpoch}:${auth.user?.id ?? 'guest'}` : 'standalone';

  // Key unsaved text inputs by their own URL value so changing category, diet,
  // tag, sort or page does not discard text typed before clicking "Zastosuj".
  const [draftSearch, setDraftSearch] = useState<{ base: string; value: string } | null>(null);
  const [draftMaxTime, setDraftMaxTime] = useState<{ base: string; value: string } | null>(null);
  const [filterError, setFilterError] = useState<string | null>(null);
  const [reloadNonce, setReloadNonce] = useState(0);

  const [categories, setCategories] = useState<RecipeCategoryItem[]>([]);
  const [publicTags, setPublicTags] = useState<RecipeTagItem[]>([]);
  const [listState, setListState] = useState<{
    key: string;
    payload: RecipeListPayload | null;
    error: string | null;
  } | null>(null);

  const searchInput = draftSearch?.base === urlSearchValue ? draftSearch.value : urlSearchValue;
  const maxTimeInput =
    draftMaxTime?.base === urlMaxTimeValue ? draftMaxTime.value : urlMaxTimeValue;

  useEffect(() => {
    if (isAuthInitializing) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const [categoriesRes, tagsRes] = await Promise.all([
        listRecipeCategories({ signal: controller.signal }),
        listPublicRecipeTags(undefined, 20, { signal: controller.signal }),
      ]);

      if (!active) {
        return;
      }

      if (categoriesRes.ok) {
        setCategories(categoriesRes.data.items);
      }

      if (tagsRes.ok) {
        setPublicTags(tagsRes.data.items);
      }
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [authScopeKey, isAuthInitializing, reloadNonce]);

  const requestKey = `${queryKey}|${authScopeKey}|${reloadNonce}`;

  useEffect(() => {
    if (isAuthInitializing) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await listPublicRecipes(query, { signal: controller.signal });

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
  }, [isAuthInitializing, query, requestKey]);

  const isLoading = isAuthInitializing || !listState || listState.key !== requestKey;
  const payload = listState?.key === requestKey ? listState.payload : null;
  const error = listState?.key === requestKey ? listState.error : null;

  const hasActiveFilters = Boolean(
    query.q ||
    query.category_id !== undefined ||
    query.tag ||
    query.max_preparation_time !== undefined ||
    query.diet !== undefined,
  );

  const isPageOutOfRange = Boolean(
    payload &&
    payload.items.length === 0 &&
    payload.pagination.total > 0 &&
    payload.pagination.page > payload.pagination.last_page,
  );

  const updateQuery = (patch: Partial<PublicRecipeListQuery>, resetPage = true) => {
    const next: PublicRecipeListQuery = {
      ...query,
      ...patch,
      ...(resetPage ? { page: undefined } : {}),
    };
    setSearchParams(serializePublicRecipeListParams(next));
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

    setDraftSearch(null);
    setDraftMaxTime(null);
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
    const option = PUBLIC_RECIPE_SORT_OPTIONS.find((item) => item.value === combined);
    if (!option) {
      return;
    }

    updateQuery({
      sort: option.sort,
      direction: option.direction,
    });
  };

  const backToCatalogSearch = queryKey ? `?${queryKey}` : '';

  return (
    <div className="recipes-view">
      <Card
        title="Publiczny katalog przepisów"
        description="Przeglądaj, wyszukuj i filtruj publicznie dostępne przepisy bez konieczności logowania. Skaluj porcje oraz sprawdzaj wartości odżywcze i klasyfikację dietetyczną."
        headingLevel={1}
        headerActions={
          auth?.isAuthenticated ? (
            <Link to="/recipes/new" className="ui-button ui-button--primary ui-button--md">
              Dodaj przepis
            </Link>
          ) : undefined
        }
      >
        <form className="recipes-filters" onSubmit={handleFilterSubmit} noValidate>
          <div className="recipes-filters__search">
            <FormField label="Szukaj po nazwie lub tagu">
              {({ id }) => (
                <Input
                  id={id}
                  type="search"
                  placeholder="Np. zupa, owsianka, szybkie…"
                  maxLength={100}
                  value={searchInput}
                  onChange={(event) =>
                    setDraftSearch({ base: urlSearchValue, value: event.target.value })
                  }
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

          <FormField label="Dieta" hint="Pokazuje wyłącznie przepisy z potwierdzoną zgodnością.">
            {({ id, describedBy }) => (
              <select
                id={id}
                className="catalog-select"
                aria-describedby={describedBy}
                value={query.diet ?? ''}
                onChange={(event) =>
                  updateQuery({
                    diet: (event.target.value || undefined) as PublicRecipeDietFilter | undefined,
                  })
                }
              >
                <option value="">Dowolna dieta</option>
                {PUBLIC_DIET_OPTIONS.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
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
                  setDraftMaxTime({ base: urlMaxTimeValue, value: event.target.value });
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
                value={getSelectedPublicSortKey(query)}
                onChange={(event) => handleSortChange(event.target.value)}
              >
                {PUBLIC_RECIPE_SORT_OPTIONS.map((option) => (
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

        {publicTags.length > 0 && (
          <div className="recipes-public-tags" aria-label="Popularne tagi w katalogu">
            <span className="recipes-public-tags__label">Tagi:</span>
            <ul className="recipe-tag-list">
              {publicTags.map((tag) => {
                const isSelected = query.tag === tag.slug;
                return (
                  <li key={tag.id}>
                    <button
                      type="button"
                      className={`recipe-tag-chip ${isSelected ? 'recipe-tag-chip--active' : ''}`}
                      aria-pressed={isSelected}
                      onClick={() => updateQuery({ tag: isSelected ? undefined : tag.slug })}
                    >
                      #{tag.name}
                    </button>
                  </li>
                );
              })}
            </ul>
          </div>
        )}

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
          title="Ładowanie katalogu przepisów…"
          description="Pobieranie publicznie dostępnych przepisów."
        />
      ) : error ? (
        <ErrorState
          title="Nie udało się pobrać katalogu przepisów"
          description={error}
          actionLabel="Spróbuj ponownie"
          onAction={() => setReloadNonce((n) => n + 1)}
        />
      ) : isPageOutOfRange && payload ? (
        <>
          <EmptyState
            title={`Brak przepisów na stronie ${payload.pagination.page}`}
            description={`Dla wybranych kryteriów znaleziono przepisów: ${payload.pagination.total} (dostępnych stron: ${payload.pagination.last_page}).`}
            action={
              <div className="catalog-actions">
                <Button
                  variant="primary"
                  onClick={() => updateQuery({ page: payload.pagination.last_page }, false)}
                >
                  Przejdź do strony {payload.pagination.last_page}
                </Button>
                {hasActiveFilters && (
                  <Button variant="secondary" onClick={handleClearFilters}>
                    Wyczyść filtry
                  </Button>
                )}
              </div>
            }
          />

          <nav className="catalog-pagination" aria-label="Paginacja katalogu przepisów">
            <Button
              variant="secondary"
              size="sm"
              disabled={payload.pagination.page <= 1}
              onClick={() =>
                updateQuery(
                  { page: Math.min(payload.pagination.page - 1, payload.pagination.last_page) },
                  false,
                )
              }
            >
              Poprzednia
            </Button>
            <span className="catalog-summary">
              Strona {payload.pagination.page} z {payload.pagination.last_page}
            </span>
            <Button variant="secondary" size="sm" disabled>
              Następna
            </Button>
          </nav>
        </>
      ) : !payload || payload.items.length === 0 ? (
        hasActiveFilters ? (
          <EmptyState
            title="Brak przepisów spełniających kryteria"
            description="Zmień wyszukiwaną frazę lub wyczyść aktywne filtry, aby zobaczyć wszystkie publiczne przepisy."
            action={
              <Button variant="secondary" onClick={handleClearFilters}>
                Wyczyść filtry
              </Button>
            }
          />
        ) : (
          <EmptyState
            title="Katalog publicznych przepisów jest pusty"
            description="Obecnie nie ma żadnych publicznie udostępnionych przepisów."
            action={
              auth?.isAuthenticated ? (
                <Link to="/recipes/new" className="ui-button ui-button--primary ui-button--md">
                  Dodaj pierwszy przepis
                </Link>
              ) : undefined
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
              <RecipeCard
                key={recipe.id}
                recipe={recipe}
                detailTo={`/catalog/${recipe.id}`}
                detailState={{ fromCatalogSearch: backToCatalogSearch }}
                showOriginBadge
                onTagClick={(slug) => updateQuery({ tag: slug })}
                actions={
                  <Link
                    to={`/catalog/${recipe.id}`}
                    state={{ fromCatalogSearch: backToCatalogSearch }}
                    className="ui-button ui-button--secondary ui-button--sm"
                  >
                    Zobacz przepis
                  </Link>
                }
              />
            ))}
          </ul>

          {payload.pagination.last_page > 1 && (
            <nav className="catalog-pagination" aria-label="Paginacja katalogu przepisów">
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
