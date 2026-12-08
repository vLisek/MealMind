import { fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router';
import { describe, expect, it } from 'vitest';
import { ThemeProvider } from '../theme/ThemeProvider';
import { ProtectedLayout, PublicLayout } from './index';

describe('PublicLayout and ProtectedLayout', () => {
  it('renders PublicLayout with Outlet content, skip link, navigation and theme switcher', () => {
    render(
      <ThemeProvider>
        <MemoryRouter initialEntries={['/']}>
          <Routes>
            <Route element={<PublicLayout />}>
              <Route index element={<h1>Strona publiczna</h1>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </ThemeProvider>,
    );

    expect(screen.getByRole('heading', { level: 1, name: 'Strona publiczna' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Przejdź do głównej treści' })).toHaveAttribute(
      'href',
      '#main-content',
    );
    expect(screen.getByRole('navigation', { name: 'Główna nawigacja' })).toBeInTheDocument();
    expect(screen.getByRole('group', { name: 'Wybór motywu' })).toBeInTheDocument();
    expect(document.querySelector('[data-layout="public"]')).toBeInTheDocument();
  });

  it('supports narrow container mode in PublicLayout for future auth views', () => {
    render(
      <ThemeProvider>
        <MemoryRouter initialEntries={['/']}>
          <Routes>
            <Route element={<PublicLayout contentWidth="narrow" />}>
              <Route index element={<h1>Formularz</h1>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </ThemeProvider>,
    );

    const main = screen.getByRole('main');
    expect(main).toHaveClass('app-main--narrow');
    expect(screen.getByRole('heading', { level: 1, name: 'Formularz' })).toBeInTheDocument();
  });

  it('renders ProtectedLayout structural shell with Outlet and custom navigation items', () => {
    render(
      <ThemeProvider>
        <MemoryRouter initialEntries={['/panel']}>
          <Routes>
            <Route
              element={<ProtectedLayout navItems={[{ label: 'Panel', to: '/panel', end: true }]} />}
            >
              <Route path="/panel" element={<h1>Widok chroniony</h1>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </ThemeProvider>,
    );

    expect(document.querySelector('[data-layout="protected"]')).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Widok chroniony' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Panel' })).toHaveAttribute('aria-current', 'page');
  });

  it('opens and closes mobile navigation with button, Escape key and focus restoration', () => {
    render(
      <ThemeProvider>
        <MemoryRouter initialEntries={['/']}>
          <Routes>
            <Route element={<PublicLayout />}>
              <Route index element={<h1>Start</h1>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </ThemeProvider>,
    );

    const toggleButton = screen.getByRole('button', { name: 'Otwórz menu nawigacji' });
    const controlledId = toggleButton.getAttribute('aria-controls');

    expect(toggleButton).toHaveAttribute('aria-expanded', 'false');
    expect(controlledId).toBeTruthy();

    fireEvent.click(toggleButton);

    expect(toggleButton).toHaveAttribute('aria-expanded', 'true');
    expect(toggleButton).toHaveAccessibleName('Zamknij menu nawigacji');

    const mobileNav = screen.getByRole('navigation', { name: 'Nawigacja mobilna' });
    expect(mobileNav).toBeVisible();
    expect(mobileNav).toHaveAttribute('id', controlledId);
    expect(within(mobileNav).getByRole('link', { name: 'Start' })).toHaveAttribute(
      'aria-current',
      'page',
    );

    fireEvent.keyDown(document, { key: 'Escape' });

    expect(toggleButton).toHaveAttribute('aria-expanded', 'false');
    expect(toggleButton).toHaveFocus();
    expect(screen.queryByRole('navigation', { name: 'Nawigacja mobilna' })).not.toBeInTheDocument();
  });

  it('closes mobile navigation when a link inside the mobile panel is clicked', () => {
    render(
      <ThemeProvider>
        <MemoryRouter initialEntries={['/']}>
          <Routes>
            <Route element={<PublicLayout />}>
              <Route index element={<h1>Start</h1>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </ThemeProvider>,
    );

    const toggleButton = screen.getByRole('button', { name: 'Otwórz menu nawigacji' });
    fireEvent.click(toggleButton);

    const mobileNav = screen.getByRole('navigation', { name: 'Nawigacja mobilna' });
    fireEvent.click(within(mobileNav).getByRole('link', { name: 'Start' }));

    expect(toggleButton).toHaveAttribute('aria-expanded', 'false');
  });
});
