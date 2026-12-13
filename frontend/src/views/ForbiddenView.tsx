import { Link } from 'react-router';
import { Card } from '../components/ui';

export function ForbiddenView() {
  return (
    <div className="not-found-view">
      <Card padding="lg" className="not-found-view__card">
        <span className="not-found-view__badge">Brak dostępu</span>
        <h1 className="not-found-view__code">403</h1>
        <p className="not-found-view__title">Nie masz uprawnień do wyświetlenia tej strony.</p>
        <p className="not-found-view__description">
          Ten obszar wymaga uprawnień administratora. Właściwa kontrola dostępu jest również
          egzekwowana po stronie serwera.
        </p>
        <div className="not-found-view__actions">
          <Link to="/" className="ui-button ui-button--primary ui-button--md">
            Wróć na stronę główną
          </Link>
        </div>
      </Card>
    </div>
  );
}
