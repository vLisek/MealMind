import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { getApiErrorMessage, useOptionalAuth } from '../auth';
import { Alert, Button, Card, FormField, Input, LoadingState } from '../components/ui';
import { useTaskPolling } from '../hooks/useTaskPolling';
import { getStatus } from '../services/apiClient';
import type { ApiClientError } from '../types/api';

type ConnectionCheckState =
  | { phase: 'idle' }
  | { phase: 'loading' }
  | { phase: 'success'; status: string }
  | { phase: 'error'; error: ApiClientError };

export function HomeView() {
  const auth = useOptionalAuth();
  const [check, setCheck] = useState<ConnectionCheckState>({ phase: 'idle' });
  const [message, setMessage] = useState('');
  const task = useTaskPolling();

  const isAuthInitializing = auth?.isInitializing ?? false;
  const canRunTasks = auth ? auth.isAuthenticated : true;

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
    if (!canRunTasks) {
      return;
    }
    void task.start(message);
  }

  const isTaskBusy = task.state.phase === 'submitting' || task.state.phase === 'polling';

  return (
    <div className="home-view">
      {auth?.sessionNotice && (
        <Alert
          variant={auth.sessionNotice.kind}
          actions={
            <Button variant="ghost" size="sm" onClick={auth.clearSessionNotice}>
              Zamknij
            </Button>
          }
        >
          {auth.sessionNotice.message}
        </Alert>
      )}

      <Card title="MealMind" headingLevel={1} padding="lg">
        <p className="home-view__lead">Inteligentna książka kucharska i planer posiłków.</p>
        <p className="home-view__note">
          {auth?.isAuthenticated && auth.user
            ? `Zalogowano jako ${auth.user.name} (${auth.user.email}).`
            : 'Środowisko startowe aplikacji frontendowej (React + TypeScript + Vite) działa poprawnie.'}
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
          description="Demonstracja uwierzytelnionej komunikacji z kolejką Laravel i usługą Python (POST /api/tasks oraz GET /api/tasks/{id})."
        >
          {isAuthInitializing ? (
            <LoadingState size="sm" title="Sprawdzanie stanu sesji…" />
          ) : !canRunTasks ? (
            <>
              <Alert variant="info" title="Wymagane logowanie">
                Uruchamianie zadań asynchronicznych wymaga zalogowanego konta (Bearer JWT).
              </Alert>
              <div className="home-view__actions">
                <Link to="/login" className="ui-button ui-button--primary ui-button--md">
                  Zaloguj się
                </Link>
                <Link to="/register" className="ui-button ui-button--secondary ui-button--md">
                  Załóż konto
                </Link>
              </div>
            </>
          ) : (
            <>
              <form className="home-view__form" noValidate onSubmit={handleSubmitTask}>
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

              {task.state.phase === 'submitting' && (
                <Alert variant="info">Wysyłanie zadania…</Alert>
              )}
              {task.state.phase === 'polling' && (
                <Alert variant="info">Zadanie w toku (status: {task.state.task.status})…</Alert>
              )}
              {task.state.phase === 'succeeded' && (
                <Alert variant="success">
                  Zadanie zakończone: {task.state.task.result?.message}
                </Alert>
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
                <Alert variant="error">Błąd zadania: {getApiErrorMessage(task.state.error)}</Alert>
              )}
            </>
          )}
        </Card>
      </div>
    </div>
  );
}
