import { Link } from 'react-router';
import { Card } from '../components/ui';

export function NotFoundView() {
  return (
    <div className="not-found-view">
      <Card padding="lg">
        <div className="not-found-view__content">
          <span className="not-found-view__badge">Błąd nawigacji</span>
          <h1 className="not-found-view__code">404</h1>
          <p className="not-found-view__message">Nie znaleziono żądanej strony.</p>
          <p className="not-found-view__description">
            Sprawdź poprawność adresu albo wróć na stronę startową aplikacji.
          </p>
          <div className="not-found-view__actions">
            <Link to="/" className="ui-button ui-button--primary ui-button--md">
              Wróć na stronę główną
            </Link>
          </div>
        </div>
      </Card>
    </div>
  );
}
