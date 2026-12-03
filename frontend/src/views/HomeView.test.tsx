import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { HomeView } from './HomeView';
import * as apiClient from '../services/apiClient';

vi.mock('../services/apiClient', () => ({
  getStatus: vi.fn(),
}));

afterEach(() => {
  vi.clearAllMocks();
});

describe('HomeView connection check', () => {
  it('shows a success message after a successful check', async () => {
    vi.mocked(apiClient.getStatus).mockResolvedValue({ ok: true, data: { status: 'ok' } });

    render(<HomeView />);

    fireEvent.click(screen.getByRole('button', { name: 'Sprawdź połączenie z backendem' }));

    await waitFor(() => {
      expect(screen.getByText('Połączenie działa (status: ok).')).toBeInTheDocument();
    });
  });

  it('shows an error message when the check fails', async () => {
    vi.mocked(apiClient.getStatus).mockResolvedValue({
      ok: false,
      error: { kind: 'network_error', message: 'Failed to fetch' },
    });

    render(<HomeView />);

    fireEvent.click(screen.getByRole('button', { name: 'Sprawdź połączenie z backendem' }));

    await waitFor(() => {
      expect(screen.getByText('Błąd połączenia: Failed to fetch')).toBeInTheDocument();
    });
  });

  it('keeps the existing heading and subtitle unchanged', () => {
    render(<HomeView />);

    expect(screen.getByRole('heading', { level: 1, name: 'MealMind' })).toBeInTheDocument();
    expect(
      screen.getByText('Inteligentna książka kucharska i planer posiłków.'),
    ).toBeInTheDocument();
  });
});
