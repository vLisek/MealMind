import { useState } from 'react';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Alert, Button } from '../components/ui';
import { deleteRecipe } from '../services/recipesApi';

export interface DeleteRecipeActionProps {
  recipeId: number;
  recipeTitle: string;
  onDeleted: () => void;
}

export function DeleteRecipeAction({ recipeId, recipeTitle, onDeleted }: DeleteRecipeActionProps) {
  const [confirming, setConfirming] = useState(false);
  const [isDeleting, setIsDeleting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleConfirm = async () => {
    if (isDeleting) {
      return;
    }

    setIsDeleting(true);
    setError(null);

    try {
      const result = await deleteRecipe(recipeId);

      if (!result.ok) {
        setError(getApiErrorMessage(result.error));
        return;
      }

      onDeleted();
    } finally {
      setIsDeleting(false);
    }
  };

  if (!confirming) {
    return (
      <Button
        variant="danger"
        size="sm"
        onClick={() => {
          setConfirming(true);
          setError(null);
        }}
      >
        Usuń przepis
      </Button>
    );
  }

  return (
    <Alert variant="warning" title="Potwierdź usunięcie przepisu">
      <div className="catalog-confirm">
        <p>
          Czy na pewno chcesz trwale usunąć przepis <strong>{recipeTitle}</strong> wraz ze
          składnikami, krokami i zdjęciem? Tej operacji nie można cofnąć.
        </p>
        {error && <Alert variant="error">{error}</Alert>}
        <div className="catalog-actions">
          <Button
            variant="danger"
            size="sm"
            loading={isDeleting}
            onClick={() => void handleConfirm()}
          >
            Tak, usuń przepis
          </Button>
          <Button
            variant="secondary"
            size="sm"
            disabled={isDeleting}
            onClick={() => {
              setConfirming(false);
              setError(null);
            }}
          >
            Anuluj
          </Button>
        </div>
      </div>
    </Alert>
  );
}
