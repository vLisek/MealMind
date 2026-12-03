import { useState, type FormEvent } from 'react';
import { getStatus } from '../services/apiClient';
import { useTaskPolling } from '../hooks/useTaskPolling';
import type { ApiClientError } from '../types/api';

type ConnectionCheckState =
  | { phase: 'idle' }
  | { phase: 'loading' }
  | { phase: 'success'; status: string }
  | { phase: 'error'; error: ApiClientError };

export function HomeView() {
  const [check, setCheck] = useState<ConnectionCheckState>({ phase: 'idle' });
  const [message, setMessage] = useState('');
  const task = useTaskPolling();

  async function handleCheckConnection() {
    setCheck({ phase: 'loading' });

    const result = await getStatus();

    setCheck(
      result.ok
        ? { phase: 'success', status: result.data.status }
        : { phase: 'error', error: result.error },
    );
  }

  function handleSubmitTask(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void task.start(message);
  }

  const isTaskBusy = task.state.phase === 'submitting' || task.state.phase === 'polling';

  return (
    <section className="page-card">
      <h1>MealMind</h1>
      <p>Inteligentna książka kucharska i planer posiłków.</p>
      <p className="status-note">
        Środowisko startowe aplikacji frontendowej (React + TypeScript + Vite) działa poprawnie.
      </p>

      <div className="connection-check">
        <button type="button" onClick={handleCheckConnection} disabled={check.phase === 'loading'}>
          Sprawdź połączenie z backendem
        </button>

        {check.phase === 'loading' && <p role="status">Sprawdzanie połączenia…</p>}
        {check.phase === 'success' && (
          <p role="status">Połączenie działa (status: {check.status}).</p>
        )}
        {check.phase === 'error' && <p role="alert">Błąd połączenia: {check.error.message}</p>}
      </div>

      <div className="task-demo">
        <h2>Zadanie asynchroniczne (demo)</h2>
        <form onSubmit={handleSubmitTask}>
          <label htmlFor="task-message">Wiadomość do echo</label>
          <input
            id="task-message"
            type="text"
            value={message}
            onChange={(event) => setMessage(event.target.value)}
            disabled={isTaskBusy}
            maxLength={1000}
          />
          <button type="submit" disabled={isTaskBusy || message.trim().length === 0}>
            Uruchom zadanie
          </button>
          {isTaskBusy && (
            <button type="button" onClick={task.cancel}>
              Przerwij oczekiwanie
            </button>
          )}
        </form>

        {task.state.phase === 'submitting' && <p role="status">Wysyłanie zadania…</p>}
        {task.state.phase === 'polling' && (
          <p role="status">Zadanie w toku (status: {task.state.task.status})…</p>
        )}
        {task.state.phase === 'succeeded' && (
          <p role="status">Zadanie zakończone: {task.state.task.result?.message}</p>
        )}
        {task.state.phase === 'failed' && (
          <p role="alert">
            Zadanie nieudane ({task.state.task.error?.code}): {task.state.task.error?.message}
          </p>
        )}
        {task.state.phase === 'timed_out' && (
          <p role="alert">Przekroczono czas oczekiwania na wynik zadania.</p>
        )}
        {task.state.phase === 'error' && (
          <p role="alert">Błąd zadania: {task.state.error.message}</p>
        )}
      </div>
    </section>
  );
}
