import { useCallback, useEffect, useRef, useState } from 'react';
import { createTask, getTask } from '../services/apiClient';
import type { ApiClientError, TaskPayload } from '../types/api';

/** How often to poll `GET /api/tasks/{id}` while a task is still running. */
const POLL_INTERVAL_MS = 1_000;

/** Give up polling a task that has not reached a terminal state within this
 *  long - matches the queue job's own retry/backoff budget (3 tries, 5s then
 *  15s backoff, 30s per-attempt timeout) with generous headroom. */
const POLL_TIMEOUT_MS = 120_000;

export type TaskPollingState =
  | { phase: 'idle' }
  | { phase: 'submitting' }
  | { phase: 'polling'; task: TaskPayload }
  | { phase: 'succeeded'; task: TaskPayload }
  | { phase: 'failed'; task: TaskPayload }
  | { phase: 'timed_out' }
  | { phase: 'error'; error: ApiClientError };

/**
 * Drives the create -> poll -> terminal-state lifecycle of a demo echo task
 * (#9): submits a task, then polls its status roughly once a second until it
 * reaches `succeeded`/`failed`, the {@link POLL_TIMEOUT_MS} budget is spent,
 * or the caller cancels. Polling always stops on unmount.
 */
export function useTaskPolling() {
  const [state, setState] = useState<TaskPollingState>({ phase: 'idle' });

  const abortRef = useRef<AbortController | null>(null);
  const timeoutIdRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const deadlineRef = useRef<number | null>(null);

  const stop = useCallback(() => {
    abortRef.current?.abort();
    abortRef.current = null;

    if (timeoutIdRef.current !== null) {
      clearTimeout(timeoutIdRef.current);
      timeoutIdRef.current = null;
    }

    deadlineRef.current = null;
  }, []);

  // Cancel any in-flight request/timer when the component unmounts.
  useEffect(() => stop, [stop]);

  const poll = useCallback(
    (taskId: string) => {
      const controller = new AbortController();
      abortRef.current = controller;
      deadlineRef.current = Date.now() + POLL_TIMEOUT_MS;

      const tick = async () => {
        if (controller.signal.aborted) {
          return;
        }

        if (deadlineRef.current !== null && Date.now() >= deadlineRef.current) {
          stop();
          setState({ phase: 'timed_out' });
          return;
        }

        const result = await getTask(taskId, { signal: controller.signal });

        if (controller.signal.aborted) {
          // Unmounted, cancelled, or superseded by a newer poll - either way
          // this response is stale and must not update state.
          return;
        }

        if (!result.ok) {
          stop();
          setState({ phase: 'error', error: result.error });
          return;
        }

        const task = result.data;

        if (task.status === 'succeeded' || task.status === 'failed') {
          stop();
          setState({ phase: task.status, task });
          return;
        }

        setState({ phase: 'polling', task });
        timeoutIdRef.current = setTimeout(() => void tick(), POLL_INTERVAL_MS);
      };

      void tick();
    },
    [stop],
  );

  const start = useCallback(
    async (message: string) => {
      stop();
      setState({ phase: 'submitting' });

      const controller = new AbortController();
      abortRef.current = controller;

      const result = await createTask(message, { signal: controller.signal });

      if (controller.signal.aborted) {
        return;
      }

      if (!result.ok) {
        setState({ phase: 'error', error: result.error });
        return;
      }

      poll(result.data.id);
    },
    [poll, stop],
  );

  const cancel = useCallback(() => {
    stop();
    setState({ phase: 'idle' });
  }, [stop]);

  return { state, start, cancel };
}
