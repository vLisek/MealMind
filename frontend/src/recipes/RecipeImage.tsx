import { useEffect, useState } from 'react';
import { fetchRecipeImageBlob } from '../services/recipesApi';
import type { RecipeImageMeta } from '../types/api';

export interface RecipeImageProps {
  recipeId: number;
  title: string;
  image: RecipeImageMeta | null;
  variant?: 'card' | 'detail';
}

interface LoadedImageState {
  key: string;
  objectUrl: string | null;
  failed: boolean;
}

/**
 * Fetches recipe images through the authenticated API client (Bearer JWT) and
 * renders them via an object URL while preserving their original aspect ratio.
 */
export function RecipeImage({ recipeId, title, image, variant = 'card' }: RecipeImageProps) {
  const imageKey = image ? `${recipeId}:${image.updated_at ?? ''}:${image.size_bytes}` : null;
  const [loaded, setLoaded] = useState<LoadedImageState | null>(null);

  useEffect(() => {
    if (!imageKey) {
      return;
    }

    const controller = new AbortController();
    let createdUrl: string | null = null;
    let active = true;

    void (async () => {
      const result = await fetchRecipeImageBlob(recipeId, { signal: controller.signal });

      if (!active) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind !== 'request_aborted') {
          setLoaded({ key: imageKey, objectUrl: null, failed: true });
        }
        return;
      }

      if (typeof URL.createObjectURL !== 'function') {
        setLoaded({ key: imageKey, objectUrl: null, failed: true });
        return;
      }

      createdUrl = URL.createObjectURL(result.data);
      setLoaded({ key: imageKey, objectUrl: createdUrl, failed: false });
    })();

    return () => {
      active = false;
      controller.abort();
      if (createdUrl && typeof URL.revokeObjectURL === 'function') {
        URL.revokeObjectURL(createdUrl);
      }
    };
  }, [imageKey, recipeId]);

  const frameClass =
    variant === 'detail'
      ? 'recipe-image-frame recipe-image-frame--detail'
      : 'recipe-image-frame recipe-image-frame--card';

  if (!image || !imageKey) {
    return (
      <div className={`${frameClass} recipe-image-frame--empty`} aria-label="Brak zdjęcia przepisu">
        <svg
          className="recipe-image-placeholder__icon"
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
        >
          <rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" strokeWidth="1.5" />
          <circle cx="8.5" cy="10" r="1.5" stroke="currentColor" strokeWidth="1.5" />
          <path
            d="m5 17 5-5 3.5 3.5 2.5-2.5L19 17"
            stroke="currentColor"
            strokeWidth="1.5"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
        </svg>
        <span className="recipe-image-placeholder__text">Brak zdjęcia</span>
      </div>
    );
  }

  const current = loaded && loaded.key === imageKey ? loaded : null;

  if (!current) {
    return (
      <div className={`${frameClass} recipe-image-frame--loading`} aria-busy="true">
        <span className="recipe-image-placeholder__text">Ładowanie zdjęcia…</span>
      </div>
    );
  }

  if (current.failed || !current.objectUrl) {
    return (
      <div className={`${frameClass} recipe-image-frame--empty`}>
        <span className="recipe-image-placeholder__text">Nie udało się wczytać zdjęcia</span>
      </div>
    );
  }

  return (
    <div className={frameClass}>
      <img
        src={current.objectUrl}
        alt={`Zdjęcie przepisu: ${title}`}
        width={image.width}
        height={image.height}
        className="recipe-image-frame__img"
      />
    </div>
  );
}
