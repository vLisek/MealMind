import { Link } from 'react-router';
import { Alert, Button, Card } from '../components/ui';
import { useRecipeImport } from '../hooks/useRecipeImport';
import type { RecipeDetail, RecipeProvenance } from '../types/api';
import { RecipeImportStatus } from './RecipeImportStatus';

/** Links from external data are followed only when they are plain web URLs. */
function webUrl(value: string | null): string | null {
  return value !== null && /^https?:\/\//i.test(value) ? value : null;
}

function missingDataLabels(recipe: RecipeDetail): string[] {
  const missing = recipe.missing;

  if (!missing) {
    return [];
  }

  const positions = (ids: number[]) =>
    recipe.ingredients
      .filter((item) => ids.includes(item.id))
      .map((item) => item.ingredient?.name ?? item.source_ingredient_name ?? 'Składnik')
      .join(', ');

  const amountIds = [...new Set([...missing.quantity_ids, ...missing.unit_ids])];

  return [
    missing.servings ? 'liczba porcji' : null,
    missing.preparation_time ? 'czas przygotowania' : null,
    missing.ingredient_ids.length > 0
      ? `produkt z katalogu: ${positions(missing.ingredient_ids)}`
      : null,
    amountIds.length > 0 ? `ilość lub jednostka: ${positions(amountIds)}` : null,
  ].filter((label): label is string => label !== null);
}

export interface RecipeSourcePanelProps {
  recipe: RecipeDetail;
  provenance: RecipeProvenance;
  canEdit: boolean;
  /** Offer a private copy to a signed-in user who does not own this recipe. */
  canImport: boolean;
}

/** Origin, attribution and gaps of an imported recipe (#52). */
export function RecipeSourcePanel({
  recipe,
  provenance,
  canEdit,
  canImport,
}: RecipeSourcePanelProps) {
  const { state, start, resume } = useRecipeImport();
  const sourceUrl = webUrl(provenance.source_url);
  const missing = missingDataLabels(recipe);

  return (
    <Card title="Źródło przepisu" headingLevel={2}>
      <p className="recipe-detail__text">
        Zaimportowano z{' '}
        <a href={provenance.url} target="_blank" rel="noreferrer">
          TheMealDB
        </a>
        {sourceUrl && (
          <>
            {' '}
            (
            <a href={sourceUrl} target="_blank" rel="noreferrer">
              strona autora przepisu
            </a>
            )
          </>
        )}
        .{provenance.category && ` Kategoria w źródle: ${provenance.category}.`}
        {provenance.area && ` Kuchnia: ${provenance.area}.`}
      </p>

      {provenance.image && (
        <p className="catalog-summary">
          Zdjęcie: {provenance.image.attribution}.{' '}
          {provenance.image.license ?? 'Źródło nie potwierdza licencji Creative Commons.'}
        </p>
      )}

      {canEdit && missing.length > 0 && (
        <Alert
          variant="info"
          actions={
            <Link
              to={`/recipes/${recipe.id}/edit`}
              className="ui-button ui-button--secondary ui-button--sm"
            >
              Uzupełnij dane
            </Link>
          }
        >
          <span>Do uzupełnienia:</span>
          <ul>
            {missing.map((label) => (
              <li key={label}>{label}</li>
            ))}
          </ul>
        </Alert>
      )}

      {canImport && (
        <div className="recipe-import__panel-actions">
          {state.phase !== 'succeeded' && (
            <Button
              type="button"
              variant="primary"
              disabled={state.phase === 'running' || state.phase === 'timed_out'}
              onClick={() => start(provenance.external_id)}
            >
              Dodaj do moich przepisów
            </Button>
          )}
          <RecipeImportStatus state={state} onResume={resume} />
        </div>
      )}
    </Card>
  );
}
