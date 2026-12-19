import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { getApiErrorMessage } from '../auth/errorMessages';
import { Button, Card, ErrorState, LoadingState } from '../components/ui';
import {
  buildCreateRecipePayload,
  buildUpdateRecipePayload,
  createDraftFromRecipe,
  createEmptyRecipeDraft,
} from '../recipes/form';
import { RecipeForm } from '../recipes/RecipeForm';
import {
  createRecipe,
  getRecipe,
  listRecipeCategories,
  listUnits,
  updateRecipe,
} from '../services/recipesApi';
import type { RecipeCategoryItem, RecipeDetail, UnitItem } from '../types/api';

function useRecipeDictionaries() {
  const [reloadNonce, setReloadNonce] = useState(0);
  const [state, setState] = useState<{
    nonce: number;
    categories: RecipeCategoryItem[];
    units: UnitItem[];
    error: string | null;
  } | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    let active = true;

    void (async () => {
      const [categoriesRes, unitsRes] = await Promise.all([
        listRecipeCategories({ signal: controller.signal }),
        listUnits(undefined, { signal: controller.signal }),
      ]);

      if (!active) {
        return;
      }

      if (!categoriesRes.ok) {
        if (categoriesRes.error.kind !== 'request_aborted') {
          setState({
            nonce: reloadNonce,
            categories: [],
            units: [],
            error: getApiErrorMessage(categoriesRes.error),
          });
        }
        return;
      }

      if (!unitsRes.ok) {
        if (unitsRes.error.kind !== 'request_aborted') {
          setState({
            nonce: reloadNonce,
            categories: [],
            units: [],
            error: getApiErrorMessage(unitsRes.error),
          });
        }
        return;
      }

      setState({
        nonce: reloadNonce,
        categories: categoriesRes.data.items,
        units: unitsRes.data.items,
        error: null,
      });
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [reloadNonce]);

  return {
    isLoading: !state || state.nonce !== reloadNonce,
    categories: state?.nonce === reloadNonce ? state.categories : [],
    units: state?.nonce === reloadNonce ? state.units : [],
    error: state?.nonce === reloadNonce ? state.error : null,
    retry: () => setReloadNonce((n) => n + 1),
  };
}

export function RecipeCreateView() {
  const navigate = useNavigate();
  const dictionaries = useRecipeDictionaries();

  if (dictionaries.isLoading) {
    return (
      <LoadingState
        title="Przygotowywanie formularza…"
        description="Pobieranie słowników kategorii i jednostek."
      />
    );
  }

  if (dictionaries.error) {
    return (
      <ErrorState
        title="Nie udało się wczytać słowników"
        description={dictionaries.error}
        actionLabel="Spróbuj ponownie"
        onAction={dictionaries.retry}
      />
    );
  }

  return (
    <div className="recipes-view">
      <p className="catalog-back">
        <Link to="/recipes">← Wróć do listy Moje przepisy</Link>
      </p>

      <Card
        title="Nowy przepis"
        description="Uzupełnij dane przepisu, dodaj składniki z katalogu oraz kroki przygotowania."
        headingLevel={1}
      />

      <RecipeForm
        mode="create"
        initialDraft={createEmptyRecipeDraft()}
        categories={dictionaries.categories}
        units={dictionaries.units}
        cancelTo="/recipes"
        onSubmitDraft={(draft) => createRecipe(buildCreateRecipePayload(draft))}
        onSuccess={(recipe, notice) =>
          navigate(`/recipes/${recipe.id}`, {
            replace: true,
            state: { notice },
          })
        }
      />
    </div>
  );
}

export function RecipeEditView() {
  const { recipeId: rawId } = useParams();
  const navigate = useNavigate();
  const dictionaries = useRecipeDictionaries();

  const parsedId = rawId && /^[1-9]\d{0,17}$/.test(rawId) ? Number.parseInt(rawId, 10) : null;
  const [reloadNonce, setReloadNonce] = useState(0);
  const [recipeState, setRecipeState] = useState<{
    key: string;
    recipe: RecipeDetail | null;
    error: string | null;
    notFound: boolean;
  } | null>(null);

  const requestKey = `${parsedId ?? 'invalid'}|${reloadNonce}`;

  useEffect(() => {
    if (parsedId === null) {
      return;
    }

    const controller = new AbortController();
    let active = true;

    void (async () => {
      const result = await getRecipe(parsedId, { signal: controller.signal });

      if (!active) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind !== 'request_aborted') {
          setRecipeState({
            key: requestKey,
            recipe: null,
            error: getApiErrorMessage(result.error),
            notFound: result.error.status === 404,
          });
        }
        return;
      }

      setRecipeState({
        key: requestKey,
        recipe: result.data,
        error: null,
        notFound: false,
      });
    })();

    return () => {
      active = false;
      controller.abort();
    };
  }, [parsedId, requestKey]);

  if (parsedId === null) {
    return (
      <ErrorState
        title="Nie znaleziono przepisu"
        description="Podany identyfikator przepisu jest nieprawidłowy."
        action={
          <Link to="/recipes" className="ui-button ui-button--secondary ui-button--md">
            Wróć do listy przepisów
          </Link>
        }
      />
    );
  }

  const isLoadingRecipe = !recipeState || recipeState.key !== requestKey;

  if (dictionaries.isLoading || isLoadingRecipe) {
    return (
      <LoadingState
        title="Ładowanie edycji przepisu…"
        description="Pobieranie danych przepisu oraz słowników."
      />
    );
  }

  if (dictionaries.error) {
    return (
      <ErrorState
        title="Nie udało się wczytać słowników"
        description={dictionaries.error}
        actionLabel="Spróbuj ponownie"
        onAction={dictionaries.retry}
      />
    );
  }

  const recipe = recipeState.recipe;

  if (!recipe) {
    return (
      <ErrorState
        title={recipeState.notFound ? 'Nie znaleziono przepisu' : 'Nie udało się wczytać przepisu'}
        description={
          recipeState.notFound
            ? 'Ten przepis nie istnieje albo nie masz do niego dostępu.'
            : (recipeState.error ?? 'Wystąpił błąd podczas pobierania przepisu.')
        }
        action={
          <div className="catalog-actions">
            {!recipeState.notFound && (
              <Button variant="primary" onClick={() => setReloadNonce((n) => n + 1)}>
                Spróbuj ponownie
              </Button>
            )}
            <Link to="/recipes" className="ui-button ui-button--secondary ui-button--md">
              Wróć do listy przepisów
            </Link>
          </div>
        }
      />
    );
  }

  return (
    <div className="recipes-view">
      <p className="catalog-back">
        <Link to={`/recipes/${recipe.id}`}>← Wróć do szczegółów przepisu</Link>
      </p>

      <Card
        title={`Edycja: ${recipe.title}`}
        description="Zaktualizuj dane przepisu, składniki, kroki przygotowania lub zdjęcie."
        headingLevel={1}
      />

      <RecipeForm
        key={recipe.id}
        mode="edit"
        recipeId={recipe.id}
        initialImage={recipe.image}
        initialDraft={createDraftFromRecipe(recipe)}
        categories={dictionaries.categories}
        units={dictionaries.units}
        cancelTo={`/recipes/${recipe.id}`}
        onSubmitDraft={(draft) => updateRecipe(recipe.id, buildUpdateRecipePayload(draft))}
        onSuccess={(updated, notice) =>
          navigate(`/recipes/${updated.id}`, {
            replace: true,
            state: { notice },
          })
        }
      />
    </div>
  );
}
