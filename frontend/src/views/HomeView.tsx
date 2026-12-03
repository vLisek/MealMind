import { useState } from 'react';
import { getStatus } from '../services/apiClient';
import type { ApiClientError } from '../types/api';

type ConnectionCheckState =
  | { phase: 'idle' }
  | { phase: 'loading' }
  | { phase: 'success'; status: string }
  | { phase: 'error'; error: ApiClientError };

export function HomeView() {
  const [check, setCheck] = useState<ConnectionCheckState>({ phase: 'idle' });

  async function handleCheckConnection() {
    setCheck({ phase: 'loading' });

    const result = await getStatus();

    setCheck(
      result.ok
        ? { phase: 'success', status: result.data.status }
        : { phase: 'error', error: result.error },
    );
  }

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
    </section>
  );
}
