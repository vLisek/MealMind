import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { Link, NavLink, Outlet } from 'react-router';
import { PUBLIC_NAV_ITEMS, type NavigationItem } from '../layouts/navigation';
import { ThemeSwitcher } from './ThemeSwitcher';

const APP_NAME = import.meta.env.VITE_APP_NAME || 'MealMind';
const DESKTOP_BREAKPOINT_QUERY = '(min-width: 48rem)';

export type AppLayoutVariant = 'public' | 'protected';
export type AppLayoutContentWidth = 'default' | 'narrow';

export interface AppLayoutProps {
  navItems?: readonly NavigationItem[];
  layoutVariant?: AppLayoutVariant;
  contentWidth?: AppLayoutContentWidth;
  headerActions?: ReactNode;
  mobileFooter?: ReactNode | ((closeMenu: () => void) => ReactNode);
  children?: ReactNode;
}

export function AppLayout({
  navItems = PUBLIC_NAV_ITEMS,
  layoutVariant = 'public',
  contentWidth = 'default',
  headerActions,
  mobileFooter,
  children,
}: AppLayoutProps) {
  const [isMobileMenuOpen, setIsMobileMenuOpen] = useState(false);
  const mobileNavId = useId();
  const menuButtonRef = useRef<HTMLButtonElement>(null);
  const mobileNavRef = useRef<HTMLElement>(null);

  useEffect(() => {
    if (!isMobileMenuOpen) {
      return;
    }

    const getNavFocusable = (): HTMLElement[] => {
      if (!mobileNavRef.current) {
        return [];
      }

      return Array.from(
        mobileNavRef.current.querySelectorAll<HTMLElement>(
          'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
      );
    };

    const navFocusable = getNavFocusable();
    navFocusable[0]?.focus();

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        setIsMobileMenuOpen(false);
        menuButtonRef.current?.focus();
        return;
      }

      if (event.key !== 'Tab') {
        return;
      }

      const focusable: HTMLElement[] = [];
      if (menuButtonRef.current) {
        focusable.push(menuButtonRef.current);
      }
      focusable.push(...getNavFocusable());

      if (focusable.length === 0) {
        return;
      }

      const currentIndex = focusable.indexOf(document.activeElement as HTMLElement);

      if (event.shiftKey) {
        if (currentIndex <= 0) {
          event.preventDefault();
          focusable[focusable.length - 1]?.focus();
        }
      } else if (currentIndex === -1 || currentIndex === focusable.length - 1) {
        event.preventDefault();
        focusable[0]?.focus();
      }
    };

    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [isMobileMenuOpen]);

  useEffect(() => {
    if (
      !isMobileMenuOpen ||
      typeof window === 'undefined' ||
      typeof window.matchMedia !== 'function'
    ) {
      return;
    }

    const mediaQuery = window.matchMedia(DESKTOP_BREAKPOINT_QUERY);
    const handleChange = (event: MediaQueryListEvent) => {
      if (event.matches) {
        setIsMobileMenuOpen(false);
      }
    };

    if (typeof mediaQuery.addEventListener === 'function') {
      mediaQuery.addEventListener('change', handleChange);
      return () => {
        mediaQuery.removeEventListener('change', handleChange);
      };
    }

    if (typeof mediaQuery.addListener === 'function') {
      mediaQuery.addListener(handleChange);
      return () => {
        mediaQuery.removeListener(handleChange);
      };
    }

    return undefined;
  }, [isMobileMenuOpen]);

  const closeMobileMenu = () => {
    setIsMobileMenuOpen(false);
  };

  const mainClasses = ['app-main', contentWidth === 'narrow' ? 'app-main--narrow' : '']
    .filter(Boolean)
    .join(' ');

  return (
    <div className="app-shell" data-layout={layoutVariant}>
      <a href="#main-content" className="skip-link">
        Przejdź do głównej treści
      </a>

      <header className="app-header">
        <div className="app-header__inner">
          <div className="app-header__start">
            <Link to="/" className="app-brand" onClick={closeMobileMenu}>
              <span className="app-brand__mark" aria-hidden="true">
                <svg className="app-brand__icon" viewBox="0 0 20 20" fill="none">
                  <path
                    d="M4.5 11.5C4.5 7 8 4 15.5 4.5c-.5 7.5-3.5 11-8 11a3 3 0 0 1-3-3Z"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    strokeLinejoin="round"
                  />
                  <path
                    d="M4.5 15.5 11 9"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    strokeLinecap="round"
                  />
                </svg>
              </span>
              <span>{APP_NAME}</span>
            </Link>

            {navItems.length > 0 && (
              <nav aria-label="Główna nawigacja" className="app-nav-desktop">
                <ul className="app-nav__list">
                  {navItems.map((item) => (
                    <li key={item.to}>
                      <NavLink
                        to={item.to}
                        end={item.end}
                        className={({ isActive }) =>
                          ['app-nav__link', isActive ? 'app-nav__link--active' : '']
                            .filter(Boolean)
                            .join(' ')
                        }
                      >
                        {item.label}
                      </NavLink>
                    </li>
                  ))}
                </ul>
              </nav>
            )}
          </div>

          <div className="app-header__actions">
            {headerActions}
            <ThemeSwitcher />

            {navItems.length > 0 && (
              <button
                ref={menuButtonRef}
                type="button"
                className="app-menu-toggle"
                aria-expanded={isMobileMenuOpen}
                aria-controls={mobileNavId}
                aria-label={isMobileMenuOpen ? 'Zamknij menu nawigacji' : 'Otwórz menu nawigacji'}
                onClick={() => setIsMobileMenuOpen((open) => !open)}
              >
                {isMobileMenuOpen ? (
                  <svg
                    className="app-menu-toggle__icon"
                    viewBox="0 0 20 20"
                    fill="none"
                    aria-hidden="true"
                  >
                    <path
                      d="M5 5l10 10M15 5 5 15"
                      stroke="currentColor"
                      strokeWidth="1.75"
                      strokeLinecap="round"
                    />
                  </svg>
                ) : (
                  <svg
                    className="app-menu-toggle__icon"
                    viewBox="0 0 20 20"
                    fill="none"
                    aria-hidden="true"
                  >
                    <path
                      d="M3.5 5.5h13M3.5 10h13M3.5 14.5h13"
                      stroke="currentColor"
                      strokeWidth="1.75"
                      strokeLinecap="round"
                    />
                  </svg>
                )}
              </button>
            )}
          </div>
        </div>

        {navItems.length > 0 && (
          <nav
            ref={mobileNavRef}
            id={mobileNavId}
            aria-label="Nawigacja mobilna"
            className="app-nav-mobile"
            hidden={!isMobileMenuOpen}
          >
            <ul className="app-nav-mobile__list">
              {navItems.map((item) => (
                <li key={item.to}>
                  <NavLink
                    to={item.to}
                    end={item.end}
                    onClick={closeMobileMenu}
                    className={({ isActive }) =>
                      ['app-nav__link', isActive ? 'app-nav__link--active' : '']
                        .filter(Boolean)
                        .join(' ')
                    }
                  >
                    {item.label}
                  </NavLink>
                </li>
              ))}
            </ul>
            {mobileFooter && (
              <div className="app-nav-mobile__footer">
                {typeof mobileFooter === 'function' ? mobileFooter(closeMobileMenu) : mobileFooter}
              </div>
            )}
          </nav>
        )}
      </header>

      {isMobileMenuOpen && (
        <div className="app-mobile-backdrop" aria-hidden="true" onClick={closeMobileMenu} />
      )}

      <main id="main-content" tabIndex={-1} className={mainClasses} inert={isMobileMenuOpen}>
        {children ?? <Outlet />}
      </main>

      <footer className="app-footer" inert={isMobileMenuOpen}>
        <div className="app-footer__inner">
          <p className="app-footer__text">{APP_NAME}</p>
          <p className="app-footer__text">
            Organizacja przepisów, planowanie posiłków i domowa spiżarnia.
          </p>
        </div>
      </footer>
    </div>
  );
}
