import { useCallback, useEffect, useRef, useState } from 'react';
import { getApiErrorMessage } from '../auth/errorMessages';
import { getRecipeImportTask, startRecipeImport } from '../services/recipeImportApi';

const POLL_INTERVAL_MS = 2_000;

/** Covers the job's three attempts with their backoff and a short queue wait. */
const POLL_TIMEOUT_MS = 120_000;

const TASK_ERROR_MESSAGES: Record<string, string> = {
  not_found: 'TheMealDB nie ma już przepisu o tym identyfikatorze.',
  invalid_source_data: 'TheMealDB zwróciło niekompletne dane tego przepisu.',
  upstream_timeout: 'TheMealDB nie odpowiedziało na czas. Spróbuj ponownie.',
  upstream_unavailable: 'TheMealDB jest niedostępne. Spróbuj ponownie później.',
  upstream_error: 'TheMealDB zwróciło błąd. Spróbuj ponownie później.',
};

export type RecipeImportState =
  | { phase: 'idle' }
  | { phase: 'running'; externalId: string }
  | { phase: 'timed_out'; externalId: string; taskId: string }
  | { phase: 'succeeded'; externalId: string; recipeId: number; alreadyExists: boolean }
  | { phase: 'failed'; externalId: string; message: string };

/**
 * Start -> poll -> result of one recipe import. A new start or unmounting
 * aborts the previous one, so a late response cannot change the state. The time
 * limit is a single absolute timer (see `useTaskPolling`); when it passes, the
 * task id is kept and `resume` watches the same task again.
 */
export function useRecipeImport() {
  const [state, setState] = useState<RecipeImportState>({ phase: 'idle' });
  const cancelRef = useRef<() => void>(() => {});

  useEffect(() => () => cancelRef.current(), []);

  const run = useCallback((externalId: string, resumedTaskId: string | null) => {
    cancelRef.current();

    const controller = new AbortController();
    const signal = controller.signal;
    let pollTimer: ReturnType<typeof setTimeout> | undefined;
    let watchedTaskId = resumedTaskId;

    const cancel = () => {
      controller.abort();
      clearTimeout(pollTimer);
      clearTimeout(deadline);
    };

    const finish = (next: RecipeImportState) => {
      cancel();
      setState(next);
    };

    const fail = (message: string) => finish({ phase: 'failed', externalId, message });

    const succeed = (result: { recipe_id: number; already_exists: boolean }) =>
      finish({
        phase: 'succeeded',
        externalId,
        recipeId: result.recipe_id,
        alreadyExists: result.already_exists,
      });

    const deadline = setTimeout(() => {
      if (watchedTaskId === null) {
        fail('Serwer nie odpowiedział. Sprawdź za chwilę listę „Moje przepisy”.');
      } else {
        finish({ phase: 'timed_out', externalId, taskId: watchedTaskId });
      }
    }, POLL_TIMEOUT_MS);

    const poll = async (taskId: string) => {
      const response = await getRecipeImportTask(taskId, { signal });

      if (signal.aborted) {
        return;
      }

      if (!response.ok) {
        fail(getApiErrorMessage(response.error));
        return;
      }

      const task = response.data;

      if (task.status === 'succeeded') {
        succeed(task.result);
      } else if (task.status === 'failed') {
        fail(TASK_ERROR_MESSAGES[task.error.code] ?? 'Import nie powiódł się.');
      } else {
        pollTimer = setTimeout(() => void poll(taskId), POLL_INTERVAL_MS);
      }
    };

    cancelRef.current = cancel;
    setState({ phase: 'running', externalId });

    if (resumedTaskId !== null) {
      void poll(resumedTaskId);
      return;
    }

    void (async () => {
      const response = await startRecipeImport(externalId, { signal });

      if (signal.aborted) {
        return;
      }

      if (!response.ok) {
        fail(getApiErrorMessage(response.error));
      } else if ('recipe_id' in response.data) {
        succeed(response.data);
      } else {
        watchedTaskId = response.data.id;
        void poll(watchedTaskId);
      }
    })();
  }, []);

  const start = useCallback((externalId: string) => run(externalId, null), [run]);
  const resume = useCallback(
    (externalId: string, taskId: string) => run(externalId, taskId),
    [run],
  );

  return { state, start, resume };
}
