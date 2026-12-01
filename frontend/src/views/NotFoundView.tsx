import { Link } from 'react-router';

export function NotFoundView() {
  return (
    <section className="page-card">
      <h1>404</h1>
      <p>Nie znaleziono żądanej strony.</p>
      <Link to="/" className="back-link">
        Wróć na stronę główną
      </Link>
    </section>
  );
}
