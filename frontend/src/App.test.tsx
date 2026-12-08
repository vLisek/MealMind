import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from './App';

afterEach(() => {
  window.localStorage.clear();
  document.documentElement.removeAttribute('data-theme');
  document.documentElement.style.colorScheme = '';
});

describe('App routing and start view', () => {
  it('renders the home view on the root route', () => {
    render(
      <MemoryRouter initialEntries={['/']}>
        <App />
      </MemoryRouter>,
    );

    expect(screen.getByRole('heading', { level: 1, name: 'MealMind' })).toBeInTheDocument();
    expect(
      screen.getByText('Inteligentna książka kucharska i planer posiłków.'),
    ).toBeInTheDocument();
  });

  it('renders the not found view for unknown routes within the shared shell', () => {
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
  });

  it('allows switching themes from the application header', () => {
    render(
      <MemoryRouter initialEntries={['/']}>
        <App />
      </MemoryRouter>,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Ciemny' }));

    expect(document.documentElement.dataset.theme).toBe('dark');
    expect(document.documentElement.style.colorScheme).toBe('dark');
  });

  it('navigates back to the home view from the 404 page', () => {
    render(
      <MemoryRouter initialEntries={['/non-existent']}>
        <App />
      </MemoryRouter>,
    );

    fireEvent.click(screen.getByRole('link', { name: 'Wróć na stronę główną' }));

    expect(screen.getByRole('heading', { level: 1, name: 'MealMind' })).toBeInTheDocument();
  });
});
