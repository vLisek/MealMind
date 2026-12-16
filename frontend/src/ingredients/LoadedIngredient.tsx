import { useEffect, useState, type ReactNode } from 'react';
import { useParams } from 'react-router';
import { getApiErrorMessage } from '../auth';
import { EmptyState, ErrorState, LoadingState } from '../components/ui';
import { getAdminIngredient } from '../services/ingredientsApi';
import type { AdminIngredientDetail } from '../types/api';

type State =
  | { status: 'loading' }
  | { status: 'ready'; data: AdminIngredientDetail }
  | { status: 'missing' }
  | { status: 'error'; message: string };

type Render = (
  data: AdminIngredientDetail,
  replace: (data: AdminIngredientDetail) => void,
) => ReactNode;

function Loader({ id, children }: { id: number; children: Render }) {
  const [state, setState] = useState<State>({ status: 'loading' });
  const [retry, setRetry] = useState(0);

  useEffect(() => {
    const controller = new AbortController();

    void (async () => {
      const result = await getAdminIngredient(id, { signal: controller.signal });

      if (controller.signal.aborted) {
        return;
      }

      if (result.ok) {
        setState({ status: 'ready', data: result.data });
      } else if (result.error.status === 404) {
        setState({ status: 'missing' });
      } else if (result.error.kind !== 'request_aborted') {
        setState({ status: 'error', message: getApiErrorMessage(result.error) });
      }
    })();

    return () => controller.abort();
  }, [id, retry]);

  if (state.status === 'loading') {
    return <LoadingState title="Ładowanie produktu…" />;
  }

  if (state.status === 'missing') {
    return <EmptyState title="Nie znaleziono produktu" />;
  }

  if (state.status === 'error') {
    return (
      <ErrorState
        title="Nie udało się pobrać produktu"
        description={state.message}
        onAction={() => {
          setState({ status: 'loading' });
          setRetry((count) => count + 1);
        }}
      />
    );
  }

  return children(state.data, (data) => setState({ status: 'ready', data }));
}

/** Loads the product named in the address; used by the details and the edit form. */
export function LoadedIngredient({ children }: { children: Render }) {
  const { ingredientId = '' } = useParams();

  if (!/^[1-9]\d{0,14}$/.test(ingredientId)) {
    return <EmptyState title="Nie znaleziono produktu" />;
  }

  return (
    <Loader key={ingredientId} id={Number(ingredientId)}>
      {children}
    </Loader>
  );
}
