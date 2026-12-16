import { useEffect, useRef, useState } from 'react';
import { getApiErrorMessage } from '../auth';
import { Alert, Button, Card } from '../components/ui';
import { deleteIngredient, updateIngredient } from '../services/ingredientsApi';
import type { AdminIngredientDetail } from '../types/api';

export interface DeleteIngredientProps {
  ingredient: AdminIngredientDetail;
  onDeleted: () => void;
  onDeactivated: (data: AdminIngredientDetail) => void;
}

/** Deleting always takes a second, explicit step that names the product. */
export function DeleteIngredient({ ingredient, onDeleted, onDeactivated }: DeleteIngredientProps) {
  const [isConfirming, setIsConfirming] = useState(false);
  const [pending, setPending] = useState<'delete' | 'deactivate' | null>(null);
  const [isInUse, setIsInUse] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const pendingRef = useRef(false);
  const mountedRef = useRef(true);
  const cancelRef = useRef<HTMLButtonElement>(null);
  const openRef = useRef<HTMLButtonElement>(null);
  const restoreFocusRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;

    return () => {
      mountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    if (isConfirming) {
      cancelRef.current?.focus();
    } else if (restoreFocusRef.current) {
      restoreFocusRef.current = false;
      openRef.current?.focus();
    }
  }, [isConfirming]);

  function close() {
    restoreFocusRef.current = true;
    setIsConfirming(false);
    setError(null);
  }

  async function handleDelete() {
    if (pendingRef.current) {
      return;
    }

    pendingRef.current = true;
    setPending('delete');
    setError(null);

    const result = await deleteIngredient(ingredient.id);

    if (!mountedRef.current) {
      return;
    }

    pendingRef.current = false;
    setPending(null);

    if (result.ok) {
      onDeleted();
    } else if (result.error.code === 'ingredient_in_use') {
      setIsInUse(true);
      setIsConfirming(false);
    } else if (result.error.kind !== 'request_aborted') {
      setError(getApiErrorMessage(result.error));
    }
  }

  async function handleDeactivate() {
    if (pendingRef.current) {
      return;
    }

    pendingRef.current = true;
    setPending('deactivate');
    setError(null);

    const result = await updateIngredient(ingredient.id, { is_active: false });

    if (!mountedRef.current) {
      return;
    }

    pendingRef.current = false;
    setPending(null);

    if (result.ok) {
      onDeactivated(result.data);
    } else if (result.error.kind !== 'request_aborted') {
      setError(getApiErrorMessage(result.error));
    }
  }

  return (
    <Card title="Usuwanie produktu">
      {isInUse && (
        <Alert
          variant="warning"
          title="Nie można usunąć produktu"
          actions={
            ingredient.is_active && (
              <Button
                variant="secondary"
                loading={pending === 'deactivate'}
                onClick={handleDeactivate}
              >
                Dezaktywuj produkt
              </Button>
            )
          }
        >
          {ingredient.is_active
            ? 'Produkt jest używany w przepisach. Możesz go dezaktywować: zostanie w istniejących przepisach, ale nie będzie proponowany do nowych.'
            : 'Produkt jest używany w przepisach. Jest już nieaktywny, więc nie będzie proponowany do nowych.'}
        </Alert>
      )}

      {error && <Alert variant="error">{error}</Alert>}

      {isConfirming ? (
        <div
          role="alertdialog"
          aria-labelledby="delete-question"
          className="catalog-confirm"
          onKeyDown={(event) => {
            if (event.key === 'Escape' && pending === null) {
              close();
            }
          }}
        >
          <p id="delete-question">
            Czy na pewno usunąć produkt „{ingredient.name}”? Tej operacji nie można cofnąć.
          </p>
          {ingredient.origin === 'usda_fdc' && (
            <p className="catalog-summary">
              To produkt z importu USDA: kolejny import może utworzyć go od nowa z innym
              identyfikatorem. Jeśli ma nie być używany, lepiej go dezaktywować w edycji.
            </p>
          )}
          <div className="catalog-actions">
            <Button variant="danger" loading={pending === 'delete'} onClick={handleDelete}>
              Tak, usuń
            </Button>
            <Button ref={cancelRef} variant="secondary" disabled={pending !== null} onClick={close}>
              Anuluj
            </Button>
          </div>
        </div>
      ) : (
        <div>
          <Button
            ref={openRef}
            variant="danger"
            onClick={() => {
              setIsInUse(false);
              setError(null);
              setIsConfirming(true);
            }}
          >
            Usuń produkt
          </Button>
        </div>
      )}
    </Card>
  );
}
