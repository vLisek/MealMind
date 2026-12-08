import { useState, type FormEvent } from 'react';
import { Alert, Button, Card, FormField, Input } from '../components/ui';
import { useTaskPolling } from '../hooks/useTaskPolling';
import { getStatus } from '../services/apiClient';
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
    <div className="home-view">
      <Card title="MealMind" headingLevel={1} padding="lg">
        <p className="home-view__lead">Inteligentna książka kucharska i planer posiłków.</p>
        <p className="home-view__note">
          Środowisko startowe aplikacji frontendowej (React + TypeScript + Vite) działa poprawnie.
        </p>
      </Card>

      <div className="home-view__grid">
        <Card
          title="Połączenie z backendem"
          description="Weryfikacja komunikacji z API Laravel przez endpoint GET /api/status."
        >
          <div className="home-view__actions">
            <Button
              variant="primary"
              onClick={handleCheckConnection}
              loading={check.phase === 'loading'}
            >
              Sprawdź połączenie z backendem
            </Button>
          </div>

          {check.phase === 'loading' && <Alert variant="info">Sprawdzanie połączenia…</Alert>}
          {check.phase === 'success' && (
            <Alert variant="success">Połączenie działa (status: {check.status}).</Alert>
          )}
          {check.phase === 'error' && (
            <Alert variant="error">Błąd połączenia: {check.error.message}</Alert>
          )}
        </Card>

        <Card
          title="Zadanie asynchroniczne (demo)"
          description="Demonstracja kolejki Laravel i usługi Python. Endpointy zadań wymagają zalogowania — pełna integracja z uwierzytelnianiem nastąpi w kolejnym etapie."
        >
          <form className="home-view__form" onSubmit={handleSubmitTask}>
            <FormField
              label="Wiadomość do echo"
              htmlFor="task-message"
              hint="Maksymalnie 1000 znaków."
            >
              {({ id, describedBy }) => (
                <Input
                  id={id}
                  type="text"
                  value={message}
                  onChange={(event) => setMessage(event.target.value)}
                  disabled={isTaskBusy}
                  maxLength={1000}
                  aria-describedby={describedBy}
                  placeholder="Wpisz przykładową wiadomość…"
                />
              )}
            </FormField>

            <div className="home-view__actions">
              <Button
                type="submit"
                variant="primary"
                loading={isTaskBusy}
                disabled={message.trim().length === 0}
              >
                Uruchom zadanie
              </Button>
              {isTaskBusy && (
                <Button type="button" variant="secondary" onClick={task.cancel}>
                  Przerwij oczekiwanie
                </Button>
              )}
            </div>
          </form>

          {task.state.phase === 'submitting' && <Alert variant="info">Wysyłanie zadania…</Alert>}
          {task.state.phase === 'polling' && (
            <Alert variant="info">Zadanie w toku (status: {task.state.task.status})…</Alert>
          )}
          {task.state.phase === 'succeeded' && (
            <Alert variant="success">Zadanie zakończone: {task.state.task.result?.message}</Alert>
          )}
          {task.state.phase === 'failed' && (
            <Alert variant="error">
              Zadanie nieudane ({task.state.task.error?.code}): {task.state.task.error?.message}
            </Alert>
          )}
          {task.state.phase === 'timed_out' && (
            <Alert variant="warning">Przekroczono czas oczekiwania na wynik zadania.</Alert>
          )}
          {task.state.phase === 'error' && (
            <Alert variant="error">Błąd zadania: {task.state.error.message}</Alert>
          )}
        </Card>
      </div>
    </div>
  );
}
