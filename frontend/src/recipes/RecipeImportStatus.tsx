import { Link } from 'react-router';
import { Alert, LoadingState } from '../components/ui';
import type { RecipeImportState } from '../hooks/useRecipeImport';

export function RecipeImportStatus({ state }: { state: RecipeImportState }) {
  if (state.phase === 'idle') {
    return null;
  }

  if (state.phase === 'running') {
    return (
      <LoadingState
        size="sm"
        title="Importowanie przepisu…"
        description="Pobieramy dane i tworzymy Twoją prywatną kopię."
      />
    );
  }

  if (state.phase === 'failed') {
    return <Alert variant="error">{state.message}</Alert>;
  }

  return (
    <Alert
      variant="success"
      actions={
        <>
          <Link
            to={`/recipes/${state.recipeId}`}
            className="ui-button ui-button--primary ui-button--sm"
          >
            Otwórz mój przepis
          </Link>
          <Link
            to={`/recipes/${state.recipeId}/edit`}
            className="ui-button ui-button--secondary ui-button--sm"
          >
            Uzupełnij dane
          </Link>
        </>
      }
    >
      {state.alreadyExists
        ? 'Ten przepis jest już w Twojej książce kucharskiej. Niczego nie nadpisaliśmy.'
        : 'Przepis został dodany do Twojej książki kucharskiej jako prywatny.'}
    </Alert>
  );
}
