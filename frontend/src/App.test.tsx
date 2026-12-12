import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resetApiAuth } from './services/apiClient';
import App from './App';

beforeEach(() => {
  vi.spyOn(globalThis, 'fetch').mockResolvedValue(
    new Response(
      JSON.stringify({ error: { code: 'invalid_refresh_token', message: 'No active session.' } }),
      { status: 401, headers: { 'Content-Type': 'application/json' } },
    ),
  );
});

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
  window.localStorage.clear();
  document.documentElement.removeAttribute('data-theme');
  document.documentElement.style.colorScheme = '';
});

describe('App routing and start view', () => {
  it('renders the home view on the root route', async () => {
    render(
      <MemoryRouter initialEntries={['/']}>
        <App />
      </MemoryRouter>,
    );

    expect(screen.getByRole('heading', { level: 1, name: 'MealMind' })).toBeInTheDocument();
    expect(
      screen.getByText('Inteligentna książka kucharska i planer posiłków.'),
    ).toBeInTheDocument();

    await waitFor(() => {
      expect(screen.getByText('Wymagane logowanie')).toBeInTheDocument();
    });
  });

  it('renders the not found view for unknown routes within the shared shell', async () => {
    render(
      <MemoryRouter initialEntries={['/unknown-route']}>
        <App />
      </MemoryRouter>,
    );

    expect(screen.getByRole('heading', { level: 1, name: '404' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Wróć na stronę główną' })).toHaveAttribute(
      'href',
      '/',
    );
    expect(screen.getByRole('navigation', { name: 'Główna nawigacja' })).toBeInTheDocument();
    expect(screen.getByRole('group', { name: 'Wybór motywu' })).toBeInTheDocument();

    await waitFor(() => {
      expect(globalThis.fetch).toHaveBeenCalledTimes(1);
    });
  });

  it('allows switching themes from the application header', async () => {
    render(
      <MemoryRouter initialEntries={['/']}>
        <App />
      </MemoryRouter>,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Ciemny' }));

    expect(document.documentElement.dataset.theme).toBe('dark');
    expect(document.documentElement.style.colorScheme).toBe('dark');

    await waitFor(() => {
      expect(globalThis.fetch).toHaveBeenCalledTimes(1);
    });
  });

  it('navigates back to the home view from the 404 page', async () => {
    render(
      <MemoryRouter initialEntries={['/non-existent']}>
        <App />
      </MemoryRouter>,
    );

    fireEvent.click(screen.getByRole('link', { name: 'Wróć na stronę główną' }));

    expect(screen.getByRole('heading', { level: 1, name: 'MealMind' })).toBeInTheDocument();

    await waitFor(() => {
      expect(globalThis.fetch).toHaveBeenCalledTimes(1);
    });
  });
});
