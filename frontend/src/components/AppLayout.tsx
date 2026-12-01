import { Link, Outlet } from 'react-router';

const APP_NAME = import.meta.env.VITE_APP_NAME || 'MealMind';

export function AppLayout() {
  return (
    <div className="app-shell">
      <header className="app-header">
        <nav aria-label="Primary navigation" className="app-nav">
          <Link to="/" className="app-brand">
            {APP_NAME}
          </Link>
        </nav>
      </header>
      <main className="app-main">
        <Outlet />
      </main>
    </div>
  );
}
