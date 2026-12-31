import { Link } from 'react-router';
import { Alert, Button, LoadingState } from '../components/ui';
import type { RecipeImportState } from '../hooks/useRecipeImport';

export interface RecipeImportStatusProps {
  state: RecipeImportState;
  onResume: (externalId: string, taskId: string) => void;
}

export function RecipeImportStatus({ state, onResume }: RecipeImportStatusProps) {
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

  if (state.phase === 'timed_out') {
    return (
      <Alert
        variant="info"
        actions={
          <Button
            type="button"
            variant="secondary"
            size="sm"
            onClick={() => onResume(state.externalId, state.taskId)}
          >
            Sprawdź ponownie
          </Button>
        }
      >
        Import trwa dłużej niż zwykle. Może jeszcze działać w tle.
      </Alert>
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
