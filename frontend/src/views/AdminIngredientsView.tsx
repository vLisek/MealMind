import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useSearchParams } from 'react-router';
import { getApiErrorMessage } from '../auth';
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
import { NUTRITION_STATUS_LABELS, ORIGIN_LABELS, originLabel } from '../ingredients/format';
import {
  DEFAULT_SORT,
  SEARCH_MAX_LENGTH,
  SORT_OPTIONS,
  readListQuery,
} from '../ingredients/listParams';
import { readRouteState } from '../ingredients/routeState';
import { useScrollToTop } from '../ingredients/useScrollToTop';
import { listAdminIngredients } from '../services/ingredientsApi';
import type { AdminIngredientListQuery, IngredientListPayload } from '../types/api';

export const SEARCH_DEBOUNCE_MS = 300;

interface Loaded {
  key: string;
  data: IngredientListPayload | null;
  error: string | null;
}

interface FilterSelectProps {
  label: string;
  value: string;
  options: readonly { value: string; label: string }[];
  onChange: (value: string) => void;
}

function FilterSelect({ label, value, options, onChange }: FilterSelectProps) {
  return (
    <FormField label={label}>
      {({ id }) => (
        <select
          id={id}
          className="catalog-select"
          value={value}
          onChange={(event) => onChange(event.target.value)}
        >
          {options.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
      )}
    </FormField>
  );
}

function toOptions(labels: Record<string, string>) {
  return [
    { value: '', label: 'Wszystkie' },
    ...Object.entries(labels).map(([value, label]) => ({ value, label })),
  ];
}

function ResultList({ data, search }: { data: IngredientListPayload; search: string }) {
  return (
    <ul className="catalog-list">
      {data.items.map((item) => (
        <li key={item.id} className="catalog-list__item">
          <div className="catalog-list__main">
            <Link
              to={`/admin/ingredients/${item.id}`}
              state={{ listSearch: search }}
              className="catalog-list__name"
            >
              {item.name}
            </Link>
            {item.aliases.length > 0 && (
              <p className="catalog-list__aliases">
                Inne nazwy: {item.aliases.map((alias) => alias.name).join(', ')}
              </p>
            )}
          </div>
          <ul className="catalog-badges">
            <li
              className={`catalog-badge ${item.is_active ? 'catalog-badge--active' : 'catalog-badge--inactive'}`}
            >
              {item.is_active ? 'Aktywny' : 'Nieaktywny'}
            </li>
            <li className="catalog-badge">Pochodzenie: {originLabel(item.origin)}</li>
            <li className="catalog-badge">
              Wartości: {NUTRITION_STATUS_LABELS[item.nutrition_status]}
            </li>
          </ul>
        </li>
      ))}
    </ul>
  );
}

export function AdminIngredientsView() {
  useScrollToTop();
  const location = useLocation();
  const [searchParams, setSearchParams] = useSearchParams();
  const query = readListQuery(searchParams);
  const queryKey = JSON.stringify(query);
  const urlSearch = query.q ?? '';
  const { notice } = readRouteState(location.state);

  const [text, setText] = useState(urlSearch);
  const [syncedSearch, setSyncedSearch] = useState(urlSearch);
  const [retry, setRetry] = useState(0);
  const [loaded, setLoaded] = useState<Loaded | null>(null);

  // Keeps the field in step with "back"/"forward" and with cleared filters.
  if (syncedSearch !== urlSearch) {
    setSyncedSearch(urlSearch);
    setText(urlSearch);
  }

  /** Changing a filter always returns to the first page. */
  const updateParams = useCallback(
    (changes: Record<string, string>, keepPage = false) => {
      const next = new URLSearchParams(searchParams);

      for (const [name, value] of Object.entries(changes)) {
        if (value === '') {
          next.delete(name);
        } else {
          next.set(name, value);
        }
      }

      if (!keepPage) {
        next.delete('page');
      }

      setSearchParams(next, { replace: true });
    },
    [searchParams, setSearchParams],
  );

  useEffect(() => {
    if (text === urlSearch) {
      return;
    }

    const timer = setTimeout(() => updateParams({ q: text }), SEARCH_DEBOUNCE_MS);

    return () => clearTimeout(timer);
  }, [text, urlSearch, updateParams]);

  const requestKey = `${queryKey}#${retry}`;

  useEffect(() => {
    const controller = new AbortController();
    const requested = JSON.parse(queryKey) as AdminIngredientListQuery;

    void (async () => {
      const result = await listAdminIngredients(requested, { signal: controller.signal });

      // A late answer to an earlier set of filters must not replace newer results.
      if (controller.signal.aborted) {
        return;
      }

      if (result.ok) {
        setLoaded({ key: requestKey, data: result.data, error: null });
      } else if (result.error.kind !== 'request_aborted') {
        setLoaded({ key: requestKey, data: null, error: getApiErrorMessage(result.error) });
      }
    })();

    return () => controller.abort();
  }, [queryKey, requestKey]);

  const current = loaded?.key === requestKey ? loaded : null;
  const data = current?.data ?? null;
  const isFiltered = Boolean(query.q || query.is_active || query.source || query.nutrition_status);
  const page = query.page ?? 1;
  const lastPage = data?.pagination.last_page ?? 1;
  // Deleting the only product of the last page leaves an empty one behind.
  const isPastEnd =
    data !== null && data.items.length === 0 && data.pagination.total > 0 && page > lastPage;

  useEffect(() => {
    if (isPastEnd) {
      updateParams({ page: String(lastPage) }, true);
    }
  }, [isPastEnd, lastPage, updateParams]);

  function clearFilters() {
    setText('');
    updateParams({ q: '', is_active: '', source: '', nutrition_status: '' });
  }

  function renderResults() {
    if (!current) {
      return <LoadingState title="Ładowanie produktów…" />;
    }

    if (!data) {
      return (
        <ErrorState
          title="Nie udało się pobrać produktów"
          description={current.error ?? ''}
          onAction={() => setRetry((count) => count + 1)}
        />
      );
    }

    if (data.pagination.total === 0) {
      return isFiltered ? (
        <EmptyState
          title="Brak wyników"
          description="Żaden produkt nie pasuje do wyszukiwania i filtrów."
          action={
            <Button variant="secondary" onClick={clearFilters}>
              Wyczyść filtry
            </Button>
          }
        />
      ) : (
        <EmptyState title="Katalog jest pusty" description="Nie ma jeszcze żadnych produktów." />
      );
    }

    if (isPastEnd) {
      return <LoadingState title="Ładowanie produktów…" />;
    }

    const { total } = data.pagination;

    return (
      <>
        <p className="catalog-summary" role="status">
          Liczba produktów: {total}
        </p>

        <ResultList data={data} search={location.search} />

        <nav className="catalog-pagination" aria-label="Strony katalogu">
          <Button
            variant="secondary"
            disabled={page <= 1}
            onClick={() => updateParams({ page: String(page - 1) }, true)}
          >
            Poprzednia
          </Button>
          <span>
            Strona {page} z {lastPage}
          </span>
          <Button
            variant="secondary"
            disabled={page >= lastPage}
            onClick={() => updateParams({ page: String(page + 1) }, true)}
          >
            Następna
          </Button>
        </nav>
      </>
    );
  }

  return (
    <div className="catalog-view">
      <Card
        title="Katalog produktów"
        headingLevel={1}
        padding="lg"
        description="Centralna lista produktów i ich wartości odżywczych."
      >
        <p className="catalog-back">
          <Link to="/admin">Wróć do strefy administratora</Link>
        </p>

        <div>
          <Link
            to="/admin/ingredients/new"
            state={{ listSearch: location.search }}
            className="ui-button ui-button--primary ui-button--md"
          >
            Dodaj produkt
          </Link>
        </div>

        <form
          className="catalog-filters"
          role="search"
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            updateParams({ q: text });
          }}
        >
          <FormField label="Szukaj po nazwie" className="catalog-filters__search">
            {({ id }) => (
              <Input
                id={id}
                type="search"
                value={text}
                maxLength={SEARCH_MAX_LENGTH}
                autoComplete="off"
                onChange={(event) => setText(event.target.value)}
              />
            )}
          </FormField>
          <FilterSelect
            label="Aktywność"
            value={query.is_active ?? ''}
            options={toOptions({ true: 'Aktywne', false: 'Nieaktywne' })}
            onChange={(value) => updateParams({ is_active: value })}
          />
          <FilterSelect
            label="Powiązane źródło"
            value={query.source ?? ''}
            options={toOptions(ORIGIN_LABELS)}
            onChange={(value) => updateParams({ source: value })}
          />
          <FilterSelect
            label="Wartości odżywcze"
            value={query.nutrition_status ?? ''}
            options={toOptions(NUTRITION_STATUS_LABELS)}
            onChange={(value) => updateParams({ nutrition_status: value })}
          />
          <FilterSelect
            label="Sortowanie"
            value={`${query.sort}:${query.direction}`}
            options={SORT_OPTIONS}
            onChange={(value) => updateParams({ order: value === DEFAULT_SORT ? '' : value })}
          />
        </form>
      </Card>

      {notice && <Alert variant="success">{notice}</Alert>}

      {renderResults()}
    </div>
  );
}
