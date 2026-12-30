import { useEffect, useState } from 'react';
import { useOptionalAuth } from '../auth';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Alert, Button, Card, LoadingState } from '../components/ui';
import { getRecipeDietaryClassification } from '../services/recipesApi';
import type {
  DietaryPropertyClassification,
  DietaryPropertyStatus,
  DietaryPropertyType,
  RecipeDietaryClassificationPayload,
} from '../types/api';
import { formatDietaryCodeLabel, formatDietaryStatusLabel } from './format';

export interface RecipeDietaryPanelProps {
  recipeId: number;
  ingredientNamesById: ReadonlyMap<number, string>;
}

const BINARY_DIET_CODES: ReadonlySet<string> = new Set(['vegan', 'vegetarian', 'pescatarian']);

function propertyBadgeClass(type: DietaryPropertyType, status: DietaryPropertyStatus): string {
  if (type === 'diet') {
    switch (status) {
      case 'present':
        return 'catalog-badge catalog-badge--active';
      case 'absent':
        return 'catalog-badge recipe-badge--danger';
      default:
        return 'catalog-badge catalog-badge--inactive';
    }
  }

  switch (status) {
    case 'present':
      return 'catalog-badge recipe-badge--danger';
    case 'may_contain':
      return 'catalog-badge recipe-badge--warning';
    case 'absent':
      return 'catalog-badge catalog-badge--active';
    case 'unknown':
      return 'catalog-badge catalog-badge--inactive';
  }
}

function resolveIngredientNames(
  ids: number[],
  ingredientNamesById: ReadonlyMap<number, string>,
): string[] {
  const uniqueNames = new Set<string>();
  for (const id of ids) {
    const name = ingredientNamesById.get(id);
    if (name) {
      uniqueNames.add(name);
    }
  }
  return Array.from(uniqueNames);
}

function PropertyRow({
  property,
  ingredientNamesById,
}: {
  property: DietaryPropertyClassification;
  ingredientNamesById: ReadonlyMap<number, string>;
}) {
  const decisiveNames = resolveIngredientNames(
    property.decisive_recipe_ingredient_ids,
    ingredientNamesById,
  );

  const showDecisiveNames =
    decisiveNames.length > 0 &&
    ((property.type === 'diet' && property.status === 'absent') ||
      (property.type !== 'diet' &&
        (property.status === 'present' || property.status === 'may_contain')));

  return (
    <li className="recipe-dietary__item">
      <div className="recipe-dietary__item-main">
        <span className="recipe-dietary__item-name">{formatDietaryCodeLabel(property.code)}</span>
        <div className="recipe-dietary__item-badges">
          <span className={propertyBadgeClass(property.type, property.status)}>
            {formatDietaryStatusLabel(property.type, property.status)}
          </span>
          {property.incomplete && (
            <span className="catalog-badge recipe-badge--warning">Niepełne dane</span>
          )}
          {property.has_conflict && (
            <span className="catalog-badge recipe-badge--danger">Sprzeczne dane</span>
          )}
        </div>
      </div>
      {showDecisiveNames && (
        <p className="recipe-dietary__item-detail">
          Dotyczy składników: {decisiveNames.join(', ')}.
        </p>
      )}
    </li>
  );
}

export function RecipeDietaryPanel({ recipeId, ingredientNamesById }: RecipeDietaryPanelProps) {
  const auth = useOptionalAuth();
  const [reloadNonce, setReloadNonce] = useState(0);
  const [showAllUnknownAllergens, setShowAllUnknownAllergens] = useState(false);
  const [state, setState] = useState<{
    key: string;
    payload: RecipeDietaryClassificationPayload | null;
    error: string | null;
  } | null>(null);

  const isAuthInitializing = auth?.isInitializing ?? false;
  const authScopeKey = auth ? `${auth.sessionEpoch}:${auth.user?.id ?? 'guest'}` : 'standalone';
  const requestKey = `${recipeId}|${authScopeKey}|${reloadNonce}`;

  useEffect(() => {
    if (isAuthInitializing) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await getRecipeDietaryClassification(recipeId, {
        signal: controller.signal,
      });

      if (!active) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind !== 'request_aborted') {
          setState({
            key: requestKey,
            payload: null,
            error: getApiErrorMessage(result.error),
          });
        }
        return;
      }

      setState({
        key: requestKey,
        payload: result.data,
        error: null,
      });
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [isAuthInitializing, recipeId, requestKey]);

  const isLoading = isAuthInitializing || !state || state.key !== requestKey;
  const payload = state?.key === requestKey ? state.payload : null;
  const error = state?.key === requestKey ? state.error : null;

  const diets = payload
    ? payload.properties.filter((item) => item.type === 'diet' && BINARY_DIET_CODES.has(item.code))
    : [];

  const allergensAndIntolerances = payload
    ? payload.properties.filter((item) => item.type === 'allergen' || item.type === 'intolerance')
    : [];

  const knownAllergens = allergensAndIntolerances.filter((item) => item.status !== 'unknown');
  const unknownAllergens = allergensAndIntolerances.filter((item) => item.status === 'unknown');

  const restrictions = payload
    ? payload.properties.filter((item) => item.type === 'restriction' && item.status !== 'unknown')
    : [];

  const hasAnyIncomplete = payload ? payload.properties.some((item) => item.incomplete) : false;

  return (
    <Card
      title="Klasyfikacja dietetyczna i alergeny"
      description="Ogólna ocena przepisu niezależna od liczby porcji i konta użytkownika."
      headingLevel={2}
    >
      {isLoading ? (
        <LoadingState size="sm" title="Wczytywanie klasyfikacji dietetycznej…" />
      ) : error ? (
        <Alert
          variant="error"
          actions={
            <Button variant="secondary" size="sm" onClick={() => setReloadNonce((n) => n + 1)}>
              Spróbuj ponownie
            </Button>
          }
        >
          {error}
        </Alert>
      ) : !payload ? null : (
        <div className="recipe-dietary">
          {hasAnyIncomplete && (
            <Alert variant="info" title="Część właściwości ma niepełne dane">
              Brak oceny składnika w katalogu oznacza nieznany status — nigdy nie jest traktowany
              jako potwierdzony brak alergenu ani spełnienie diety.
            </Alert>
          )}

          {diets.length > 0 && (
            <section className="recipe-dietary__section">
              <h3 className="recipe-section-heading">Zgodność z dietami</h3>
              <ul className="recipe-dietary__list">
                {diets.map((property) => (
                  <PropertyRow
                    key={`${property.type}:${property.code}`}
                    property={property}
                    ingredientNamesById={ingredientNamesById}
                  />
                ))}
              </ul>
            </section>
          )}

          <section className="recipe-dietary__section">
            <h3 className="recipe-section-heading">Alergeny i nietolerancje</h3>

            {knownAllergens.length > 0 ? (
              <ul className="recipe-dietary__list">
                {knownAllergens.map((property) => (
                  <PropertyRow
                    key={`${property.type}:${property.code}`}
                    property={property}
                    ingredientNamesById={ingredientNamesById}
                  />
                ))}
              </ul>
            ) : (
              <p className="catalog-summary">
                Brak potwierdzonych ocen alergenów i nietolerancji dla składników tego przepisu.
              </p>
            )}

            {unknownAllergens.length > 0 && (
              <div className="recipe-dietary__unknown-block">
                <div className="recipe-dietary__unknown-header">
                  <span className="catalog-summary">
                    Brak pełnych danych dla {unknownAllergens.length} alergenów/nietolerancji.
                  </span>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setShowAllUnknownAllergens((prev) => !prev)}
                  >
                    {showAllUnknownAllergens ? 'Ukryj nieznane' : 'Pokaż listę'}
                  </Button>
                </div>

                {showAllUnknownAllergens && (
                  <ul className="recipe-dietary__list">
                    {unknownAllergens.map((property) => (
                      <PropertyRow
                        key={`${property.type}:${property.code}`}
                        property={property}
                        ingredientNamesById={ingredientNamesById}
                      />
                    ))}
                  </ul>
                )}
              </div>
            )}
          </section>

          {restrictions.length > 0 && (
            <section className="recipe-dietary__section">
              <h3 className="recipe-section-heading">Dodatkowe ograniczenia pokarmowe</h3>
              <ul className="recipe-dietary__list">
                {restrictions.map((property) => (
                  <PropertyRow
                    key={`${property.type}:${property.code}`}
                    property={property}
                    ingredientNamesById={ingredientNamesById}
                  />
                ))}
              </ul>
            </section>
          )}

          <p className="recipe-dietary__disclaimer">
            Klasyfikacja opiera się wyłącznie na dostępnych danych katalogowych składników i nie
            stanowi gwarancji bezpieczeństwa zdrowotnego ani porady medycznej.
          </p>
        </div>
      )}
    </Card>
  );
}
