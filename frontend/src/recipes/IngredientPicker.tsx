import { useEffect, useState } from 'react';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Button, FormField, Input } from '../components/ui';
import { searchCatalogIngredients } from '../services/recipesApi';
import type { Ingredient } from '../types/api';

export interface IngredientPickerProps {
  selectedId: number | null;
  selectedName: string;
  selectedIsActive: boolean;
  error?: string;
  disabled?: boolean;
  required?: boolean;
  onSelect: (ingredient: { id: number; name: string; is_active: boolean }) => void;
  onClear: () => void;
}

/**
 * Searches the central active ingredient catalog (`GET /api/ingredients`) and
 * lets the user pick a product for a recipe ingredient row.
 */
export function IngredientPicker({
  selectedId,
  selectedName,
  selectedIsActive,
  error,
  disabled = false,
  required = true,
  onSelect,
  onClear,
}: IngredientPickerProps) {
  const [query, setQuery] = useState('');
  const [searchState, setSearchState] = useState<{
    query: string;
    items: Ingredient[];
    error: string | null;
  } | null>(null);

  const trimmedQuery = query.trim();

  useEffect(() => {
    if (selectedId !== null || trimmedQuery.length < 1) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    const timer = setTimeout(() => {
      void (async () => {
        const result = await searchCatalogIngredients(trimmedQuery, 10, {
          signal: controller.signal,
        });

        if (!active) {
          return;
        }

        if (!result.ok) {
          if (result.error.kind !== 'request_aborted') {
            setSearchState({
              query: trimmedQuery,
              items: [],
              error: getApiErrorMessage(result.error),
            });
          }
          return;
        }

        setSearchState({
          query: trimmedQuery,
          items: result.data.items,
          error: null,
        });
      })();
    }, 220);

    return () => {
      active = false;
      clearTimeout(timer);
      controller.abort();
    };
  }, [selectedId, trimmedQuery]);

  if (selectedId !== null) {
    return (
      <FormField label="Produkt z katalogu" error={error} required={required}>
        {() => (
          <div className="recipe-picker__selected">
            <div>
              <strong>{selectedName}</strong>
              {!selectedIsActive && (
                <span className="catalog-badge catalog-badge--inactive">Nieaktywny</span>
              )}
            </div>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={disabled}
              onClick={() => {
                setQuery('');
                setSearchState(null);
                onClear();
              }}
            >
              Zmień
            </Button>
          </div>
        )}
      </FormField>
    );
  }

  const isSearching =
    trimmedQuery.length >= 1 && (!searchState || searchState.query !== trimmedQuery);
  const results = searchState?.query === trimmedQuery ? searchState.items : [];
  const searchError = searchState?.query === trimmedQuery ? searchState.error : null;

  return (
    <FormField
      label="Produkt z katalogu"
      hint="Wpisz nazwę lub alias produktu (np. mąka, butter) i wybierz z listy."
      error={error ?? searchError ?? undefined}
      required={required}
    >
      {({ id, describedBy, invalid }) => (
        <div>
          <Input
            id={id}
            type="search"
            placeholder="Wyszukaj produkt…"
            value={query}
            disabled={disabled}
            invalid={invalid}
            aria-describedby={describedBy}
            onChange={(event) => setQuery(event.target.value)}
          />

          {isSearching && <p className="catalog-summary">Wyszukiwanie produktów…</p>}

          {!isSearching && trimmedQuery.length >= 1 && !searchError && results.length === 0 && (
            <p className="catalog-summary">Brak pasujących produktów w katalogu.</p>
          )}

          {!isSearching && results.length > 0 && (
            <ul className="recipe-picker__results" aria-label="Wyniki wyszukiwania produktów">
              {results.map((item) => (
                <li key={item.id}>
                  <button
                    type="button"
                    className="recipe-picker__option"
                    onClick={() => {
                      onSelect({ id: item.id, name: item.name, is_active: item.is_active });
                      setQuery('');
                      setSearchState(null);
                    }}
                  >
                    <span>{item.name}</span>
                    {item.aliases.length > 0 && (
                      <span className="recipe-picker__aliases">
                        Aliasy: {item.aliases.map((a) => a.name).join(', ')}
                      </span>
                    )}
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </FormField>
  );
}
