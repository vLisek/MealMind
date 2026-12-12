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
          <code>access-admin</code> oraz Policies). Pełny panel administracyjny znajduje się poza
          zakresem bieżącego etapu.
        </p>
      </Card>
    </div>
  );
}
