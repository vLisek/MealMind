import { Link, useLocation, useNavigate } from 'react-router';
import { Alert, Card } from '../components/ui';
import { DeleteIngredient } from '../ingredients/DeleteIngredient';
import {
  NO_DATA,
  NUTRIENTS,
  NUTRITION_STATUS_LABELS,
  ORIGIN_LABELS,
  formatDateTime,
  formatDecimal,
} from '../ingredients/format';
import { LoadedIngredient } from '../ingredients/LoadedIngredient';
import { readRouteState } from '../ingredients/routeState';
import { useScrollToTop } from '../ingredients/useScrollToTop';
import type { AdminIngredientDetail } from '../types/api';

const LOCALE_LABELS = { pl: 'polski', en: 'angielski' } as const;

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

export function AdminIngredientDetailView() {
  useScrollToTop();
  const location = useLocation();
  const navigate = useNavigate();
  const { listSearch, notice } = readRouteState(location.state);
  const list = `/admin/ingredients${listSearch}`;

  return (
    <div className="catalog-view">
      <p className="catalog-back">
        <Link to={list}>Wróć do listy</Link>
      </p>
      {notice && <Alert variant="success">{notice}</Alert>}
      <LoadedIngredient>
        {(data, replace) => (
          <>
            <Details data={data} />
            <div className="catalog-actions">
              <Link
                to={`/admin/ingredients/${data.id}/edit`}
                state={{ listSearch }}
                className="ui-button ui-button--primary ui-button--md"
              >
                Edytuj produkt
              </Link>
            </div>
            <DeleteIngredient
              key={data.id}
              ingredient={data}
              onDeleted={() =>
                void navigate(list, {
                  replace: true,
                  state: { notice: `Usunięto produkt „${data.name}”.` },
                })
              }
              onDeactivated={replace}
            />
          </>
        )}
      </LoadedIngredient>
    </div>
  );
}
