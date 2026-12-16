import { Link } from 'react-router';
import { useAuth } from '../auth';
import { Alert, Card } from '../components/ui';

export function AdminView() {
  const { user } = useAuth();

  return (
    <div className="home-view">
      <Card
        title="Strefa administratora"
        headingLevel={1}
        padding="lg"
        description="Podstawowy widok potwierdzający obsługę uprawnień roli administratora w routingu aplikacji."
      >
        <Alert variant="info" title="Dostęp zweryfikowany">
          Zalogowano jako <strong>{user?.name}</strong> ({user?.email}) z rolą{' '}
          <strong>{user?.role}</strong>.
        </Alert>
        <p className="home-view__note">
          Kontrola dostępu po stronie frontendu służy wyłącznie organizacji interfejsu. Właściwą
          autoryzację wszystkich operacji administracyjnych egzekwuje backend Laravel (Gate{' '}
          <code>access-admin</code> oraz Policies).
        </p>
      </Card>

      <Card title="Katalog produktów" description="Produkty i ich wartości odżywcze na 100 g.">
        <p className="catalog-back">
          <Link to="/admin/ingredients">Przejdź do katalogu produktów</Link>
        </p>
      </Card>
    </div>
  );
}
