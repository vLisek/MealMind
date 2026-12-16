import { Link, useLocation, useNavigate } from 'react-router';
import { Alert, Card } from '../components/ui';
import { emptyFormValues, formValuesFrom } from '../ingredients/form';
import { IngredientForm } from '../ingredients/IngredientForm';
import { LoadedIngredient } from '../ingredients/LoadedIngredient';
import { readRouteState } from '../ingredients/routeState';
import { useScrollToTop } from '../ingredients/useScrollToTop';
import { createIngredient, updateIngredient } from '../services/ingredientsApi';

export function AdminIngredientCreateView() {
  useScrollToTop();
  const navigate = useNavigate();
  const { listSearch } = readRouteState(useLocation().state);

  return (
    <div className="catalog-view">
      <Card
        title="Nowy produkt"
        headingLevel={1}
        description="Produkt dodany ręcznie, bez zewnętrznego źródła."
      />
      <IngredientForm
        mode="create"
        initialValues={emptyFormValues()}
        save={(payload) => createIngredient(payload)}
        onSaved={(data) =>
          void navigate(`/admin/ingredients/${data.id}`, {
            replace: true,
            state: { listSearch, notice: 'Dodano produkt.' },
          })
        }
        cancel={
          <Link
            to={`/admin/ingredients${listSearch}`}
            className="ui-button ui-button--secondary ui-button--md"
          >
            Anuluj
          </Link>
        }
      />
    </div>
  );
}

export function AdminIngredientEditView() {
  useScrollToTop();
  const navigate = useNavigate();
  const { listSearch } = readRouteState(useLocation().state);

  return (
    <div className="catalog-view">
      <LoadedIngredient>
        {(data) => {
          const details = `/admin/ingredients/${data.id}`;

          return (
            <>
              <Card title={`Edycja: ${data.name}`} headingLevel={1}>
                {data.sources.length > 0 && (
                  <p className="catalog-summary">
                    Źródło (tylko do odczytu):{' '}
                    {data.sources
                      .map((source) => `${source.source}, identyfikator ${source.external_id}`)
                      .join('; ')}
                  </p>
                )}
                {data.nutrition_source === 'usda_fdc' && (
                  <Alert variant="info">
                    Zmiana dowolnej wartości odżywczej przenosi cały zestaw pod ręczne zarządzanie.
                    Kolejne importy USDA nie będą go już aktualizować.
                  </Alert>
                )}
              </Card>
              <IngredientForm
                key={data.id}
                mode="edit"
                initialValues={formValuesFrom(data)}
                save={(payload) => updateIngredient(data.id, payload)}
                onSaved={() =>
                  void navigate(details, {
                    replace: true,
                    state: { listSearch, notice: 'Zapisano zmiany.' },
                  })
                }
                cancel={
                  <Link
                    to={details}
                    state={{ listSearch }}
                    className="ui-button ui-button--secondary ui-button--md"
                  >
                    Anuluj
                  </Link>
                }
              />
            </>
          );
        }}
      </LoadedIngredient>
    </div>
  );
}
