import { useEffect, useState } from 'react';
import { Link } from 'react-router';
import { useOptionalAuth } from '../auth';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Alert, Button, Card, LoadingState } from '../components/ui';
import { getRecipeCompatibility } from '../services/recipesApi';
import type { RecipeCompatibilityPayload, RecipeCompatibilityStatus } from '../types/api';
import {
  formatCompatibilityFieldLabel,
  formatCompatibilityReasonLabel,
  formatCompatibilityStatusLabel,
  formatDietaryCodeLabel,
} from './format';

export interface RecipeCompatibilityPanelProps {
  recipeId: number;
  ingredientNamesById: ReadonlyMap<number, string>;
}

function compatibilityVariant(status: RecipeCompatibilityStatus): 'success' | 'error' | 'warning' {
  switch (status) {
    case 'compatible':
      return 'success';
    case 'incompatible':
      return 'error';
    case 'unknown':
      return 'warning';
  }
}

function compatibilityBadgeClass(status: RecipeCompatibilityStatus): string {
  switch (status) {
    case 'compatible':
      return 'catalog-badge catalog-badge--active';
    case 'incompatible':
      return 'catalog-badge recipe-badge--danger';
    case 'unknown':
      return 'catalog-badge recipe-badge--warning';
  }
}

function requirementShortStatus(status: RecipeCompatibilityStatus): string {
  switch (status) {
    case 'compatible':
      return 'Zgodny';
    case 'incompatible':
      return 'Niezgodny';
    case 'unknown':
      return 'Nieznany';
  }
}

export function RecipeCompatibilityPanel({
  recipeId,
  ingredientNamesById,
}: RecipeCompatibilityPanelProps) {
  const auth = useOptionalAuth();
  const [reloadNonce, setReloadNonce] = useState(0);
  const [state, setState] = useState<{
    key: string;
    payload: RecipeCompatibilityPayload | null;
    error: string | null;
  } | null>(null);

  const isInitializing = auth?.isInitializing ?? false;
  const userId = auth?.isAuthenticated && auth.user ? auth.user.id : null;
  const sessionEpoch = auth?.sessionEpoch ?? 0;

  // Key binds cached response strictly to (recipe, user, sessionEpoch) so logout
  // or switching accounts immediately invalidates any prior personal assessment.
  const requestKey =
    userId !== null ? `${recipeId}|${userId}|${sessionEpoch}|${reloadNonce}` : null;

  useEffect(() => {
    if (requestKey === null) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await getRecipeCompatibility(recipeId, {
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
  }, [recipeId, requestKey]);

  if (isInitializing) {
    return (
      <Card title="Zgodność z Twoim profilem" headingLevel={2}>
        <LoadingState size="sm" title="Sprawdzanie sesji użytkownika…" />
      </Card>
    );
  }

  if (userId === null || requestKey === null) {
    return (
      <Card
        title="Zgodność z Twoim profilem"
        description="Indywidualna ocena uwzględnia Twoją dietę, alergie, nietolerancje oraz ograniczenia z profilu."
        headingLevel={2}
      >
        <Alert
          variant="info"
          title="Dostępne po zalogowaniu"
          actions={
            <Link to="/login" className="ui-button ui-button--primary ui-button--sm">
              Zaloguj się
            </Link>
          }
        >
          Zaloguj się na swoje konto, aby sprawdzić indywidualną zgodność tego przepisu z Twoim
          profilem żywieniowym.
        </Alert>
      </Card>
    );
  }

  const isLoading = !state || state.key !== requestKey;
  const payload = state?.key === requestKey ? state.payload : null;
  const error = state?.key === requestKey ? state.error : null;

  return (
    <Card
      title="Zgodność z Twoim profilem"
      description="Indywidualna ocena obliczona wyłącznie na podstawie Twojego aktualnego profilu żywieniowego."
      headingLevel={2}
      headerActions={
        payload ? (
          <span className={compatibilityBadgeClass(payload.status)}>
            {formatCompatibilityStatusLabel(payload.status)}
          </span>
        ) : undefined
      }
    >
      {isLoading ? (
        <LoadingState size="sm" title="Ocenianie zgodności z profilem…" />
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
        <div className="recipe-compatibility">
          <Alert
            variant={compatibilityVariant(payload.status)}
            title={formatCompatibilityStatusLabel(payload.status)}
          >
            {payload.requirements.length === 0
              ? 'Nie masz ustawionych twardych wymagań dietetycznych, alergii ani ograniczeń w swoim profilu.'
              : payload.status === 'compatible'
                ? 'Wszystkie wymagania z Twojego profilu zostały spełnione na podstawie dostępnych danych.'
                : payload.status === 'incompatible'
                  ? 'Wykryto co najmniej jedną niezgodność z wymaganiami zapisanymi w Twoim profilu.'
                  : 'Dla co najmniej jednego wymagania z Twojego profilu brakuje pełnych danych klasyfikacyjnych.'}
          </Alert>

          {payload.requirements.length > 0 && (
            <section className="recipe-dietary__section">
              <h3 className="recipe-section-heading">Wymagania z Twojego profilu</h3>
              <ul className="recipe-dietary__list">
                {payload.requirements.map((req, index) => {
                  const affectedNames = Array.from(
                    new Set(
                      req.recipe_ingredient_ids
                        .map((id) => ingredientNamesById.get(id))
                        .filter((name): name is string => Boolean(name)),
                    ),
                  );

                  return (
                    <li key={`${req.field}:${req.value}:${index}`} className="recipe-dietary__item">
                      <div className="recipe-dietary__item-main">
                        <span className="recipe-dietary__item-name">
                          {formatCompatibilityFieldLabel(req.field)}:{' '}
                          <strong>{formatDietaryCodeLabel(req.value)}</strong>
                        </span>
                        <span className={compatibilityBadgeClass(req.status)}>
                          {requirementShortStatus(req.status)}
                        </span>
                      </div>
                      <p className="recipe-dietary__item-detail">
                        {formatCompatibilityReasonLabel(req.reason)}
                        {affectedNames.length > 0 ? ` Składniki: ${affectedNames.join(', ')}.` : ''}
                      </p>
                    </li>
                  );
                })}
              </ul>
            </section>
          )}

          {payload.preferences.length > 0 && (
            <section className="recipe-dietary__section">
              <h3 className="recipe-section-heading">Preferencje miękkie</h3>
              <ul className="recipe-dietary__list">
                {payload.preferences.map((pref, index) => (
                  <li key={`${pref.field}:${pref.value}:${index}`} className="recipe-dietary__item">
                    <div className="recipe-dietary__item-main">
                      <span className="recipe-dietary__item-name">
                        {formatCompatibilityFieldLabel(pref.field)}:{' '}
                        <strong>{formatDietaryCodeLabel(pref.value)}</strong>
                      </span>
                      <span
                        className={
                          pref.fulfilled === true
                            ? 'catalog-badge catalog-badge--active'
                            : pref.fulfilled === false
                              ? 'catalog-badge recipe-badge--warning'
                              : 'catalog-badge catalog-badge--inactive'
                        }
                      >
                        {pref.fulfilled === true
                          ? 'Spełniona'
                          : pref.fulfilled === false
                            ? 'Niespełniona'
                            : 'Brak danych'}
                      </span>
                    </div>
                  </li>
                ))}
              </ul>
            </section>
          )}

          <div className="recipe-compatibility__footer">
            <p className="recipe-dietary__disclaimer">
              Indywidualna ocena zgodności nie stanowi gwarancji bezpieczeństwa zdrowotnego — w
              przypadku silnych alergii zawsze weryfikuj etykiety użytych produktów.
            </p>
            <Link to="/profile" className="ui-button ui-button--ghost ui-button--sm">
              Edytuj profil żywieniowy
            </Link>
          </div>
        </div>
      )}
    </Card>
  );
}
