import type { ReactNode } from 'react';
import { Link } from 'react-router';
import type { RecipeSummary } from '../types/api';
import {
  formatPreparationTime,
  formatRecipeOriginLabel,
  formatServings,
  formatVisibilityLabel,
} from './format';
import { RecipeImage } from './RecipeImage';

export interface RecipeCardProps {
  recipe: RecipeSummary;
  detailTo: string;
  detailState?: unknown;
  showVisibilityBadge?: boolean;
  showOriginBadge?: boolean;
  onTagClick?: (slug: string) => void;
  actions?: ReactNode;
}

/**
 * Shared recipe card used by both the authenticated cookbook (`MyRecipesView`)
 * and the public recipe catalog (`PublicCatalogView`).
 */
export function RecipeCard({
  recipe,
  detailTo,
  detailState,
  showVisibilityBadge = false,
  showOriginBadge = false,
  onTagClick,
  actions,
}: RecipeCardProps) {
  return (
    <li className="recipe-card">
      <Link to={detailTo} state={detailState} className="recipe-card__media-link">
        <RecipeImage
          recipeId={recipe.id}
          title={recipe.title}
          image={recipe.image}
          variant="card"
        />
      </Link>

      <div className="recipe-card__body">
        <div className="recipe-card__badges">
          {showVisibilityBadge && (
            <span
              className={`catalog-badge ${
                recipe.visibility === 'public' ? 'catalog-badge--active' : 'recipes-badge--private'
              }`}
            >
              {formatVisibilityLabel(recipe.visibility)}
            </span>
          )}
          {showOriginBadge && (
            <span className="catalog-badge recipes-badge--origin">
              {formatRecipeOriginLabel(recipe.source, recipe.owner_type)}
            </span>
          )}
          {recipe.category && <span className="catalog-badge">{recipe.category.name}</span>}
        </div>

        <h2 className="recipe-card__title">
          <Link to={detailTo} state={detailState} className="recipe-card__title-link">
            {recipe.title}
          </Link>
        </h2>

        {recipe.description && <p className="recipe-card__description">{recipe.description}</p>}

        <dl className="recipe-card__meta">
          <div>
            <dt>Czas</dt>
            <dd>{formatPreparationTime(recipe.preparation_time_minutes)}</dd>
          </div>
          <div>
            <dt>Porcje</dt>
            <dd>{formatServings(recipe.servings)}</dd>
          </div>
          <div>
            <dt>Składniki</dt>
            <dd>{recipe.ingredients_count}</dd>
          </div>
          <div>
            <dt>Kroki</dt>
            <dd>{recipe.steps_count}</dd>
          </div>
        </dl>

        {recipe.tags.length > 0 && (
          <ul className="recipe-tag-list" aria-label="Tagi przepisu">
            {recipe.tags.map((tag) => (
              <li key={tag.id}>
                {onTagClick ? (
                  <button
                    type="button"
                    className="recipe-tag-chip"
                    onClick={() => onTagClick(tag.slug)}
                  >
                    #{tag.name}
                  </button>
                ) : (
                  <span className="recipe-tag-chip">#{tag.name}</span>
                )}
              </li>
            ))}
          </ul>
        )}

        {actions && <div className="recipe-card__actions">{actions}</div>}
      </div>
    </li>
  );
}
