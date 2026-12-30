import { useEffect, useState } from 'react';
import { useOptionalAuth } from '../auth';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Alert, Button, Card, LoadingState } from '../components/ui';
import { getRecipeNutrition } from '../services/recipesApi';
import type {
  RecipeNutritionBreakdown,
  RecipeNutritionPayload,
  RecipeNutritionStatus,
  RecipeNutritionValue,
} from '../types/api';
import {
  formatNutrientValue,
  formatNutritionIssueLabel,
  formatNutritionStatusLabel,
  formatServings,
} from './format';

export interface RecipeNutritionPanelProps {
  recipeId: number;
  baseServings: number | null;
  targetServings: number | null;
  /** When true, holds display in loading state while ingredient scaling resolves. */
  waitingForScaling?: boolean;
}

function statusBadgeClass(status: RecipeNutritionStatus): string {
  switch (status) {
    case 'complete':
      return 'catalog-badge catalog-badge--active';
    case 'partial':
      return 'catalog-badge recipe-badge--warning';
    case 'unavailable':
      return 'catalog-badge catalog-badge--inactive';
  }
}

function formatCell(nutrient: RecipeNutritionValue, unit: string): string {
  if (nutrient.status === 'unavailable' || nutrient.value === null) {
    return 'Brak danych';
  }

  const formatted = formatNutrientValue(nutrient.value);
  if (formatted === null) {
    return 'Brak danych';
  }

  return nutrient.status === 'partial'
    ? `~ ${formatted} ${unit} (częściowe)`
    : `${formatted} ${unit}`;
}

interface BreakdownColumn {
  key: string;
  label: string;
  breakdown: RecipeNutritionBreakdown;
}

export function RecipeNutritionPanel({
  recipeId,
  baseServings,
  targetServings,
  waitingForScaling = false,
}: RecipeNutritionPanelProps) {
  const auth = useOptionalAuth();
  const [reloadNonce, setReloadNonce] = useState(0);
  const [state, setState] = useState<{
    key: string;
    payload: RecipeNutritionPayload | null;
    error: string | null;
  } | null>(null);

  const isAuthInitializing = auth?.isInitializing ?? false;
  const authScopeKey = auth ? `${auth.sessionEpoch}:${auth.user?.id ?? 'guest'}` : 'standalone';
  const effectiveServings = baseServings !== null ? (targetServings ?? baseServings) : undefined;
  const requestKey = `${recipeId}|${effectiveServings ?? 'base'}|${authScopeKey}|${reloadNonce}`;

  useEffect(() => {
    if (isAuthInitializing || waitingForScaling) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await getRecipeNutrition(recipeId, effectiveServings, {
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
  }, [effectiveServings, isAuthInitializing, recipeId, requestKey, waitingForScaling]);

  const isLoading = isAuthInitializing || waitingForScaling || !state || state.key !== requestKey;
  const payload = !waitingForScaling && state?.key === requestKey ? state.payload : null;
  const error = !waitingForScaling && state?.key === requestKey ? state.error : null;

  const columns: BreakdownColumn[] = payload
    ? [
        { key: 'total', label: 'Cały przepis', breakdown: payload.total },
        { key: 'per_serving', label: '1 porcja', breakdown: payload.per_serving },
        ...(payload.target_servings !== null &&
        payload.base_servings !== null &&
        payload.target_servings !== payload.base_servings
          ? [
              {
                key: 'for_target_servings',
                label: `Wybrane (${formatServings(payload.target_servings)})`,
                breakdown: payload.for_target_servings,
              },
            ]
          : []),
      ]
    : [];

  const uniqueIssueMessages = payload
    ? Array.from(new Set(payload.issues.map((issue) => formatNutritionIssueLabel(issue.code))))
    : [];

  return (
    <Card
      title="Wartości odżywcze"
      description="Szacunkowe wartości obliczone przez backend na podstawie składników i ich przeliczników."
      headingLevel={2}
      headerActions={
        payload ? (
          <span className={statusBadgeClass(payload.status)}>
            {formatNutritionStatusLabel(payload.status)}
          </span>
        ) : undefined
      }
    >
      {isLoading ? (
        <LoadingState size="sm" title="Obliczanie wartości odżywczych…" />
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
        <div className="recipe-nutrition">
          {payload.status === 'unavailable' && (
            <Alert variant="info" title="Brak dostępnych wartości odżywczych">
              Nie można wyznaczyć wartości odżywczych dla tego przepisu na podstawie obecnych danych
              składników. Brakujące wartości nie są zastępowane zerem.
            </Alert>
          )}

          {payload.status === 'partial' && (
            <Alert variant="warning" title="Niekompletne dane żywieniowe">
              Przedstawione wartości są częściowe i obejmują wyłącznie składniki z dostępnymi danymi
              katalogowymi oraz przelicznikiem na gramy.
            </Alert>
          )}

          <div className="recipe-nutrition__grid">
            {columns.map((column) => (
              <section key={column.key} className="recipe-nutrition__column">
                <div className="recipe-nutrition__column-header">
                  <h3 className="recipe-nutrition__column-title">{column.label}</h3>
                  <span className={statusBadgeClass(column.breakdown.status)}>
                    {formatNutritionStatusLabel(column.breakdown.status)}
                  </span>
                </div>

                <dl className="recipe-nutrition__list">
                  <div className="recipe-nutrition__row">
                    <dt>Energia</dt>
                    <dd>{formatCell(column.breakdown.energy_kcal, 'kcal')}</dd>
                  </div>
                  <div className="recipe-nutrition__row">
                    <dt>Białko</dt>
                    <dd>{formatCell(column.breakdown.protein_g, 'g')}</dd>
                  </div>
                  <div className="recipe-nutrition__row">
                    <dt>Węglowodany</dt>
                    <dd>{formatCell(column.breakdown.carbohydrates_g, 'g')}</dd>
                  </div>
                  <div className="recipe-nutrition__row">
                    <dt>Tłuszcz</dt>
                    <dd>{formatCell(column.breakdown.fat_g, 'g')}</dd>
                  </div>
                </dl>
              </section>
            ))}
          </div>

          {uniqueIssueMessages.length > 0 && (
            <div className="recipe-nutrition__issues">
              <p className="recipe-nutrition__issues-title">Przyczyny niekompletności danych:</p>
              <ul className="recipe-nutrition__issues-list">
                {uniqueIssueMessages.map((message) => (
                  <li key={message}>{message}</li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}
    </Card>
  );
}
