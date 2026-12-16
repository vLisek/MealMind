import { useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router';
import { getApiErrorMessage } from '../auth';
import { Alert, Card, EmptyState, ErrorState, LoadingState } from '../components/ui';
import {
  NO_DATA,
  NUTRIENTS,
  NUTRITION_STATUS_LABELS,
  ORIGIN_LABELS,
  formatDateTime,
  formatDecimal,
} from '../ingredients/format';
import { getAdminIngredient } from '../services/ingredientsApi';
import type { AdminIngredientDetail } from '../types/api';

const LOCALE_LABELS = { pl: 'polski', en: 'angielski' } as const;

type State =
  | { status: 'loading' }
  | { status: 'ready'; data: AdminIngredientDetail }
  | { status: 'missing' }
  | { status: 'error'; message: string };

/** Only a query string of the list itself is accepted as the way back. */
function readListSearch(state: unknown): string {
  const search = (state as { listSearch?: unknown } | null)?.listSearch;

  return typeof search === 'string' && search.startsWith('?') ? search : '';
}

function Facts({ items }: { items: readonly [string, string][] }) {
  return (
    <dl className="catalog-facts">
      {items.map(([term, value]) => (
        <div key={term} className="catalog-facts__row">
          <dt>{term}</dt>
          <dd>{value}</dd>
        </div>
      ))}
    </dl>
  );
}

function Details({ data }: { data: AdminIngredientDetail }) {
  return (
    <>
      <Card title={data.name} headingLevel={1} padding="lg">
        <Facts
          items={[
            ['Stan', data.is_active ? 'Aktywny' : 'Nieaktywny'],
            ['Pochodzenie produktu', ORIGIN_LABELS[data.origin]],
            [
              'Źródło wartości odżywczych',
              data.nutrition_source ? ORIGIN_LABELS[data.nutrition_source] : NO_DATA,
            ],
            ['Kompletność wartości', NUTRITION_STATUS_LABELS[data.nutrition_status]],
            [
              'Gęstość',
              data.density_g_per_ml ? `${formatDecimal(data.density_g_per_ml)} g/ml` : NO_DATA,
            ],
            ['Opis', data.description ?? NO_DATA],
            ['Utworzono', formatDateTime(data.created_at)],
            ['Zmieniono', formatDateTime(data.updated_at)],
          ]}
        />
      </Card>

      <Card title="Wartości odżywcze na 100 g">
        <Facts
          items={NUTRIENTS.map(({ key, label, unit }): [string, string] => {
            const value = data.nutrition?.[key] ?? null;

            return [label, value === null ? NO_DATA : `${formatDecimal(value)} ${unit} /100 g`];
          })}
        />
        <Alert variant="info">
          Wartości odżywcze nie są źródłem informacji o alergenach ani o przydatności w dietach.
        </Alert>
      </Card>

      <Card title="Inne nazwy">
        {data.aliases.length === 0 ? (
          <p className="catalog-summary">Brak innych nazw.</p>
        ) : (
          <ul>
            {data.aliases.map((alias) => (
              <li key={alias.name}>
                {alias.name}
                {alias.locale && ` (${LOCALE_LABELS[alias.locale]})`}
              </li>
            ))}
          </ul>
        )}
      </Card>

      <Card title="Dane źródłowe">
        {data.sources.length === 0 ? (
          <p className="catalog-summary">Produkt dodany ręcznie, bez zewnętrznego źródła.</p>
        ) : (
          data.sources.map((source) => (
            <Facts
              key={`${source.source}:${source.external_id}`}
              items={[
                ['Źródło', source.source === 'usda_fdc' ? ORIGIN_LABELS.usda_fdc : source.source],
                ['Identyfikator zewnętrzny', source.external_id],
                ['Nazwa w źródle', source.source_name ?? NO_DATA],
                ['Wydanie', source.source_version ?? NO_DATA],
                ['Data aktualizacji w źródle', formatDateTime(source.source_updated_at)],
                ['Zaimportowano', formatDateTime(source.imported_at)],
              ]}
            />
          ))
        )}
      </Card>
    </>
  );
}

function IngredientDetail({ id }: { id: number }) {
  const [state, setState] = useState<State>({ status: 'loading' });
  const [retry, setRetry] = useState(0);

  useEffect(() => {
    const controller = new AbortController();

    void (async () => {
      const result = await getAdminIngredient(id, { signal: controller.signal });

      if (controller.signal.aborted) {
        return;
      }

      if (result.ok) {
        setState({ status: 'ready', data: result.data });
      } else if (result.error.status === 404) {
        setState({ status: 'missing' });
      } else if (result.error.kind !== 'request_aborted') {
        setState({ status: 'error', message: getApiErrorMessage(result.error) });
      }
    })();

    return () => controller.abort();
  }, [id, retry]);

  if (state.status === 'loading') {
    return <LoadingState title="Ładowanie produktu…" />;
  }

  if (state.status === 'missing') {
    return <EmptyState title="Nie znaleziono produktu" />;
  }

  if (state.status === 'error') {
    return (
      <ErrorState
        title="Nie udało się pobrać produktu"
        description={state.message}
        onAction={() => {
          setState({ status: 'loading' });
          setRetry((count) => count + 1);
        }}
      />
    );
  }

  return <Details data={state.data} />;
}

export function AdminIngredientDetailView() {
  const { ingredientId = '' } = useParams();
  const location = useLocation();
  const isValidId = /^[1-9]\d{0,14}$/.test(ingredientId);

  return (
    <div className="catalog-view">
      <p className="catalog-back">
        <Link to={`/admin/ingredients${readListSearch(location.state)}`}>Wróć do listy</Link>
      </p>
      {isValidId ? (
        <IngredientDetail key={ingredientId} id={Number(ingredientId)} />
      ) : (
        <EmptyState title="Nie znaleziono produktu" />
      )}
    </div>
  );
}
