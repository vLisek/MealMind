import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useOptionalAuth } from '../auth';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Alert, Button, Card, FormField, Input, LoadingState } from '../components/ui';
import { useRecipeImport } from '../hooks/useRecipeImport';
import { RecipeImportStatus } from '../recipes/RecipeImportStatus';
import { searchThemealdb } from '../services/recipeImportApi';
import type { ThemealdbSearchItem } from '../types/api';

type SearchState =
  | { phase: 'idle' }
  | { phase: 'loading' }
  | { phase: 'done'; items: ThemealdbSearchItem[] }
  | { phase: 'error'; message: string };

function RecipeImportScreen() {
  const [query, setQuery] = useState('');
  const [queryError, setQueryError] = useState<string | undefined>();
  const [search, setSearch] = useState<SearchState>({ phase: 'idle' });
  const searchRef = useRef<AbortController | null>(null);
  const { state: importState, start, resume } = useRecipeImport();
  const [importTitle, setImportTitle] = useState('');
  const [imported, setImported] = useState<Record<string, number>>({});

  // Keep earlier imports when the next one starts.
  if (
    importState.phase === 'succeeded' &&
    imported[importState.externalId] !== importState.recipeId
  ) {
    setImported({ ...imported, [importState.externalId]: importState.recipeId });
  }

  useEffect(() => () => searchRef.current?.abort(), []);

  const handleSearch = async (event: FormEvent) => {
    event.preventDefault();
    const term = query.trim();

    if (term.length < 2) {
      setQueryError('Wpisz co najmniej 2 znaki.');
      return;
    }

    searchRef.current?.abort();
    const controller = new AbortController();
    searchRef.current = controller;

    setQueryError(undefined);
    setSearch({ phase: 'loading' });

    const response = await searchThemealdb(term, { signal: controller.signal });

    if (controller.signal.aborted) {
      return;
    }

    setSearch(
      response.ok
        ? { phase: 'done', items: response.data.items }
        : { phase: 'error', message: getApiErrorMessage(response.error) },
    );
  };

  return (
    <div className="recipes-view">
      <p className="catalog-back">
        <Link to="/recipes">← Wróć do listy Moje przepisy</Link>
      </p>

      <Card
        title="Import z TheMealDB"
        description="Wyszukaj przepis po angielskiej nazwie i dodaj go do swojej książki kucharskiej. Źródło nie podaje liczby porcji ani czasu przygotowania, a część ilości i produktów trzeba uzupełnić ręcznie."
        headingLevel={1}
      >
        <form className="recipe-import__search" onSubmit={handleSearch} noValidate>
          <FormField label="Nazwa przepisu (po angielsku)" error={queryError}>
            {({ id, describedBy, invalid }) => (
              <Input
                id={id}
                type="search"
                placeholder="np. chicken"
                maxLength={100}
                value={query}
                invalid={invalid}
                aria-describedby={describedBy}
                onChange={(event) => setQuery(event.target.value)}
              />
            )}
          </FormField>
          <Button type="submit" variant="primary" disabled={search.phase === 'loading'}>
            Szukaj
          </Button>
        </form>

        <p className="catalog-summary">
          Dane i zdjęcia przepisów:{' '}
          <a href="https://www.themealdb.com/" target="_blank" rel="noreferrer">
            TheMealDB
          </a>
          .
        </p>
      </Card>

      {/* Outside the results, so that a new search does not hide the import. */}
      {importState.phase !== 'idle' && (
        <section className="recipe-import__result" aria-label="Status importu">
          <h2 className="recipe-section-heading">Import: {importTitle}</h2>
          <RecipeImportStatus state={importState} onResume={resume} />
        </section>
      )}

      {search.phase === 'loading' && (
        <LoadingState title="Wyszukiwanie…" description="Pytamy TheMealDB o pasujące przepisy." />
      )}

      {search.phase === 'error' && <Alert variant="error">{search.message}</Alert>}

      {search.phase === 'done' && search.items.length === 0 && (
        <Alert variant="info">Nie znaleziono przepisów o takiej nazwie.</Alert>
      )}

      {search.phase === 'done' && search.items.length > 0 && (
        <ul className="recipe-import__results" aria-label="Wyniki wyszukiwania">
          {search.items.map((item) => {
            // After the time limit the task may still run, and its id is the only
            // thing that lets the user check it, so no other import may replace it.
            const importBlocked =
              importState.phase === 'running' || importState.phase === 'timed_out';
            const copyId = imported[item.external_id] ?? item.my_recipe_id;

            return (
              <li key={item.external_id} className="recipe-import__result">
                <div className="recipe-import__result-main">
                  <div>
                    <h2 className="recipe-section-heading">{item.title}</h2>
                    <p className="catalog-summary">
                      {[item.category, item.area].filter(Boolean).join(' · ')}
                    </p>
                  </div>

                  <div className="catalog-actions">
                    {item.catalog_recipe_id !== null && (
                      <Link
                        to={`/catalog/${item.catalog_recipe_id}`}
                        className="ui-button ui-button--ghost ui-button--sm"
                      >
                        Zobacz w katalogu
                      </Link>
                    )}
                    {copyId !== null ? (
                      <Link
                        to={`/recipes/${copyId}`}
                        className="ui-button ui-button--secondary ui-button--sm"
                        aria-label={`Otwórz mój przepis: ${item.title}`}
                      >
                        Masz w przepisach
                      </Link>
                    ) : (
                      <Button
                        type="button"
                        variant="primary"
                        size="sm"
                        aria-label={`Importuj: ${item.title}`}
                        disabled={importBlocked}
                        onClick={() => {
                          setImportTitle(item.title);
                          start(item.external_id);
                        }}
                      >
                        Importuj
                      </Button>
                    )}
                  </div>
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}

export function RecipeImportView() {
  const auth = useOptionalAuth();

  // A new session starts with an empty screen and no pending requests.
  return <RecipeImportScreen key={`${auth?.sessionEpoch ?? 0}:${auth?.user?.id ?? 'guest'}`} />;
}
