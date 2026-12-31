import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { getApiErrorMessage, mapFieldValidationErrors } from '../auth/errorMessages';
import { Alert, Button, Card, FormField, Input, Textarea } from '../components/ui';
import { deleteRecipeImage, listRecipeTags, uploadRecipeImage } from '../services/recipesApi';
import type {
  ApiResult,
  RecipeCategoryItem,
  RecipeDetail,
  RecipeImageMeta,
  RecipeTagItem,
  RecipeVisibility,
  UnitDimension,
  UnitItem,
} from '../types/api';
import {
  ALLOWED_IMAGE_MIME_TYPES,
  createEmptyIngredientRow,
  createEmptyStepRow,
  normalizeTagKey,
  validateImageFileClient,
  validateRecipeDraft,
  type IngredientRowDraft,
  type RecipeFormDraft,
} from './form';
import { formatFileSize, formatUnitDimensionLabel } from './format';
import { IngredientPicker } from './IngredientPicker';
import { RecipeImage } from './RecipeImage';

export interface RecipeFormProps {
  mode: 'create' | 'edit';
  initialDraft: RecipeFormDraft;
  recipeId?: number;
  initialImage?: RecipeImageMeta | null;
  categories: RecipeCategoryItem[];
  units: UnitItem[];
  onSubmitDraft: (
    draft: RecipeFormDraft,
    pendingImageFile: File | null,
  ) => Promise<ApiResult<RecipeDetail>>;
  onSuccess: (recipe: RecipeDetail, notice: string) => void;
  cancelTo: string;
}

const DIMENSION_ORDER: readonly UnitDimension[] = ['mass', 'volume', 'count'];

export function RecipeForm({
  mode,
  initialDraft,
  recipeId,
  initialImage = null,
  categories,
  units,
  onSubmitDraft,
  onSuccess,
  cancelTo,
}: RecipeFormProps) {
  const [draft, setDraft] = useState<RecipeFormDraft>(initialDraft);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  // Tags input & suggestions
  const [tagInput, setTagInput] = useState('');
  const [tagInputError, setTagInputError] = useState<string | null>(null);
  const [suggestedTags, setSuggestedTags] = useState<RecipeTagItem[]>([]);

  // Image state (pending file on create, immediate upload/delete on edit)
  const [currentImage, setCurrentImage] = useState<RecipeImageMeta | null>(initialImage);
  const [pendingFile, setPendingFile] = useState<File | null>(null);
  const [imageError, setImageError] = useState<string | null>(null);
  const [imageNotice, setImageNotice] = useState<string | null>(null);
  const [isImageBusy, setIsImageBusy] = useState(false);
  const [confirmDeleteImage, setConfirmDeleteImage] = useState(false);
  const fileInputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    const controller = new AbortController();
    let active = true;

    const timer = setTimeout(() => {
      void (async () => {
        const result = await listRecipeTags(tagInput.trim() || undefined, 12, {
          signal: controller.signal,
        });
        if (active && result.ok) {
          setSuggestedTags(result.data.items);
        }
      })();
    }, 200);

    return () => {
      active = false;
      clearTimeout(timer);
      controller.abort();
    };
  }, [tagInput]);

  const pendingPreviewUrl = useMemo(() => {
    if (!pendingFile || typeof URL.createObjectURL !== 'function') {
      return null;
    }

    return URL.createObjectURL(pendingFile);
  }, [pendingFile]);

  useEffect(() => {
    if (!pendingPreviewUrl) {
      return;
    }

    return () => {
      if (typeof URL.revokeObjectURL === 'function') {
        URL.revokeObjectURL(pendingPreviewUrl);
      }
    };
  }, [pendingPreviewUrl]);

  const activeUnitIds = useMemo(() => new Set(units.map((unit) => unit.id)), [units]);

  const groupedUnits = useMemo(() => {
    return DIMENSION_ORDER.map((dimension) => ({
      dimension,
      label: formatUnitDimensionLabel(dimension),
      items: units.filter((unit) => unit.dimension === dimension),
    })).filter((group) => group.items.length > 0);
  }, [units]);

  const clearFieldError = (key: string) => {
    setFieldErrors((prev) => {
      if (!(key in prev)) {
        return prev;
      }
      const next = { ...prev };
      delete next[key];
      return next;
    });
  };

  const handleAddTag = (rawName: string) => {
    setTagInputError(null);
    const trimmed = rawName.trim();

    if (trimmed === '') {
      setTagInputError('Wpisz nazwę tagu.');
      return;
    }

    if (trimmed.length > 50) {
      setTagInputError('Tag może mieć maksymalnie 50 znaków.');
      return;
    }

    const slug = normalizeTagKey(trimmed);
    if (slug === '') {
      setTagInputError('Tag musi zawierać co najmniej jedną literę lub cyfrę.');
      return;
    }

    if (draft.tags.length >= 10) {
      setTagInputError('Możesz dodać maksymalnie 10 tagów do przepisu.');
      return;
    }

    if (draft.tags.some((existing) => normalizeTagKey(existing) === slug)) {
      setTagInputError('Ten tag został już dodany.');
      return;
    }

    setDraft((prev) => ({ ...prev, tags: [...prev.tags, trimmed] }));
    setTagInput('');
    clearFieldError('tags');
  };

  const handleRemoveTag = (index: number) => {
    setDraft((prev) => ({
      ...prev,
      tags: prev.tags.filter((_, i) => i !== index),
    }));
  };

  const updateIngredient = (index: number, patch: Partial<IngredientRowDraft>) => {
    setDraft((prev) => ({
      ...prev,
      ingredients: prev.ingredients.map((row, i) => (i === index ? { ...row, ...patch } : row)),
    }));
  };

  const moveIngredient = (index: number, direction: -1 | 1) => {
    const target = index + direction;
    if (target < 0 || target >= draft.ingredients.length) {
      return;
    }

    setDraft((prev) => {
      const next = [...prev.ingredients];
      [next[index], next[target]] = [next[target], next[index]];
      return { ...prev, ingredients: next };
    });
  };

  const removeIngredient = (index: number) => {
    if (draft.ingredients.length <= 1) {
      return;
    }

    setDraft((prev) => ({
      ...prev,
      ingredients: prev.ingredients.filter((_, i) => i !== index),
    }));
  };

  const updateStep = (index: number, instruction: string) => {
    setDraft((prev) => ({
      ...prev,
      steps: prev.steps.map((step, i) => (i === index ? { ...step, instruction } : step)),
    }));
    clearFieldError(`steps.${index}.instruction`);
  };

  const moveStep = (index: number, direction: -1 | 1) => {
    const target = index + direction;
    if (target < 0 || target >= draft.steps.length) {
      return;
    }

    setDraft((prev) => {
      const next = [...prev.steps];
      [next[index], next[target]] = [next[target], next[index]];
      return { ...prev, steps: next };
    });
  };

  const removeStep = (index: number) => {
    if (draft.steps.length <= 1) {
      return;
    }

    setDraft((prev) => ({
      ...prev,
      steps: prev.steps.filter((_, i) => i !== index),
    }));
  };

  const handleFileChange = (file: File | null) => {
    setImageError(null);
    setImageNotice(null);

    if (!file) {
      setPendingFile(null);
      return;
    }

    const validationError = validateImageFileClient(file);
    if (validationError) {
      setImageError(validationError);
      setPendingFile(null);
      if (fileInputRef.current) {
        fileInputRef.current.value = '';
      }
      return;
    }

    setPendingFile(file);
  };

  const handleImmediateImageUpload = async () => {
    if (mode !== 'edit' || !recipeId || !pendingFile || isImageBusy) {
      return;
    }

    setIsImageBusy(true);
    setImageError(null);
    setImageNotice(null);

    try {
      const result = await uploadRecipeImage(recipeId, pendingFile);

      if (!result.ok) {
        const mapped = mapFieldValidationErrors(result.error);
        setImageError(mapped.image ?? getApiErrorMessage(result.error));
        return;
      }

      setCurrentImage(result.data);
      setPendingFile(null);
      if (fileInputRef.current) {
        fileInputRef.current.value = '';
      }
      setImageNotice('Zdjęcie przepisu zostało zapisane.');
    } finally {
      setIsImageBusy(false);
    }
  };

  const handleDeleteCurrentImage = async () => {
    if (mode !== 'edit' || !recipeId || isImageBusy) {
      return;
    }

    setIsImageBusy(true);
    setImageError(null);
    setImageNotice(null);

    try {
      const result = await deleteRecipeImage(recipeId);

      if (!result.ok) {
        setImageError(getApiErrorMessage(result.error));
        return;
      }

      setCurrentImage(null);
      setConfirmDeleteImage(false);
      setImageNotice('Zdjęcie przepisu zostało usunięte.');
    } finally {
      setIsImageBusy(false);
    }
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();

    if (isSubmitting) {
      return;
    }

    setFormError(null);
    const localErrors = validateRecipeDraft(draft);

    if (Object.keys(localErrors).length > 0) {
      setFieldErrors(localErrors);
      setFormError('Popraw zaznaczone pola przed zapisaniem przepisu.');
      return;
    }

    setFieldErrors({});
    setIsSubmitting(true);

    try {
      const result = await onSubmitDraft(draft, mode === 'create' ? pendingFile : null);

      if (!result.ok) {
        const mapped = mapFieldValidationErrors(result.error);
        setFieldErrors(mapped);
        setFormError(getApiErrorMessage(result.error));
        return;
      }

      const saved = result.data;
      let notice =
        mode === 'create'
          ? `Przepis „${saved.title}” został utworzony.`
          : `Zmiany w przepisie „${saved.title}” zostały zapisane.`;

      if (mode === 'create' && pendingFile) {
        const uploadResult = await uploadRecipeImage(saved.id, pendingFile);
        if (!uploadResult.ok) {
          const mapped = mapFieldValidationErrors(uploadResult.error);
          notice = `Przepis „${saved.title}” został zapisany, ale nie udało się przesłać zdjęcia (${mapped.image ?? getApiErrorMessage(uploadResult.error)}). Możesz dodać zdjęcie w edycji.`;
        }
      }

      onSuccess(saved, notice);
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <form className="recipe-form" onSubmit={(event) => void handleSubmit(event)} noValidate>
      {formError && (
        <Alert variant="error" title="Nie udało się zapisać przepisu">
          {formError}
        </Alert>
      )}

      <Card title="Podstawowe informacje" headingLevel={2}>
        <div className="recipe-form__grid">
          <div style={{ gridColumn: '1 / -1' }}>
            <FormField label="Nazwa przepisu" error={fieldErrors.title} required>
              {({ id, describedBy, invalid, required }) => (
                <Input
                  id={id}
                  type="text"
                  maxLength={255}
                  placeholder="Np. Naleśniki z serem i owocami"
                  value={draft.title}
                  disabled={isSubmitting}
                  invalid={invalid}
                  required={required}
                  aria-describedby={describedBy}
                  onChange={(event) => {
                    setDraft((prev) => ({ ...prev, title: event.target.value }));
                    clearFieldError('title');
                  }}
                />
              )}
            </FormField>
          </div>

          <div style={{ gridColumn: '1 / -1' }}>
            <FormField
              label="Opis"
              hint="Opcjonalny opis, wskazówki podania lub inspiracja (maks. 5000 znaków)."
              error={fieldErrors.description}
            >
              {({ id, describedBy, invalid }) => (
                <Textarea
                  id={id}
                  rows={3}
                  maxLength={5000}
                  value={draft.description}
                  disabled={isSubmitting}
                  invalid={invalid}
                  aria-describedby={describedBy}
                  onChange={(event) => {
                    setDraft((prev) => ({ ...prev, description: event.target.value }));
                    clearFieldError('description');
                  }}
                />
              )}
            </FormField>
          </div>

          <FormField
            label="Liczba porcji"
            hint={
              draft.servingsWasMissing
                ? 'Źródło nie podaje liczby porcji. Uzupełnij ją, aby włączyć skalowanie.'
                : 'Zakres od 1 do 100 porcji.'
            }
            error={fieldErrors.servings}
            required={!draft.servingsWasMissing}
          >
            {({ id, describedBy, invalid, required }) => (
              <Input
                id={id}
                type="text"
                inputMode="numeric"
                value={draft.servings}
                disabled={isSubmitting}
                invalid={invalid}
                required={required}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setDraft((prev) => ({ ...prev, servings: event.target.value }));
                  clearFieldError('servings');
                }}
              />
            )}
          </FormField>

          <FormField
            label="Czas przygotowania (minuty)"
            hint="Opcjonalnie (np. 25)."
            error={fieldErrors.preparation_time_minutes}
          >
            {({ id, describedBy, invalid }) => (
              <Input
                id={id}
                type="text"
                inputMode="numeric"
                placeholder="np. 30"
                value={draft.preparationTimeMinutes}
                disabled={isSubmitting}
                invalid={invalid}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setDraft((prev) => ({ ...prev, preparationTimeMinutes: event.target.value }));
                  clearFieldError('preparation_time_minutes');
                }}
              />
            )}
          </FormField>

          <FormField label="Kategoria" error={fieldErrors.category_id}>
            {({ id, describedBy }) => (
              <select
                id={id}
                className="catalog-select"
                value={draft.categoryId}
                disabled={isSubmitting}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setDraft((prev) => ({ ...prev, categoryId: event.target.value }));
                  clearFieldError('category_id');
                }}
              >
                <option value="">Bez kategorii</option>
                {categories.map((category) => (
                  <option key={category.id} value={String(category.id)}>
                    {category.name}
                  </option>
                ))}
              </select>
            )}
          </FormField>

          <FormField
            label="Widoczność"
            hint="Prywatne przepisy i ich zdjęcia są widoczne wyłącznie dla Ciebie."
            error={fieldErrors.visibility}
          >
            {({ id, describedBy }) => (
              <select
                id={id}
                className="catalog-select"
                value={draft.visibility}
                disabled={isSubmitting}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setDraft((prev) => ({
                    ...prev,
                    visibility: event.target.value as RecipeVisibility,
                  }));
                  clearFieldError('visibility');
                }}
              >
                <option value="private">Prywatny</option>
                <option value="public">Publiczny</option>
              </select>
            )}
          </FormField>
        </div>
      </Card>

      <Card
        title="Tagi"
        description="Wybierz istniejące tagi lub dodaj własne (maks. 10 tagów)."
        headingLevel={2}
      >
        <FormField label="Dodaj tag" error={tagInputError ?? fieldErrors.tags}>
          {({ id, describedBy, invalid }) => (
            <div className="recipe-tag-add-row">
              <Input
                id={id}
                type="text"
                maxLength={50}
                placeholder="Np. szybkie, bez laktozy…"
                value={tagInput}
                disabled={isSubmitting || draft.tags.length >= 10}
                invalid={invalid}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setTagInput(event.target.value);
                  setTagInputError(null);
                }}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') {
                    event.preventDefault();
                    handleAddTag(tagInput);
                  }
                }}
              />
              <Button
                type="button"
                variant="secondary"
                disabled={isSubmitting || draft.tags.length >= 10}
                onClick={() => handleAddTag(tagInput)}
              >
                Dodaj tag
              </Button>
            </div>
          )}
        </FormField>

        {suggestedTags.length > 0 && (
          <div className="preference-presets" aria-label="Podpowiedzi tagów">
            {suggestedTags
              .filter(
                (tag) =>
                  !draft.tags.some(
                    (selected) => normalizeTagKey(selected) === normalizeTagKey(tag.name),
                  ),
              )
              .slice(0, 8)
              .map((tag) => (
                <button
                  key={tag.id}
                  type="button"
                  className="preference-chip"
                  disabled={isSubmitting || draft.tags.length >= 10}
                  onClick={() => handleAddTag(tag.name)}
                >
                  + {tag.name}
                </button>
              ))}
          </div>
        )}

        {draft.tags.length > 0 ? (
          <ul className="preference-tag-list" aria-label="Wybrane tagi">
            {draft.tags.map((tag, index) => (
              <li key={`${tag}-${index}`} className="preference-tag">
                <span>#{tag}</span>
                <button
                  type="button"
                  className="preference-tag__remove"
                  aria-label={`Usuń tag ${tag}`}
                  disabled={isSubmitting}
                  onClick={() => handleRemoveTag(index)}
                >
                  ×
                </button>
              </li>
            ))}
          </ul>
        ) : (
          <p className="catalog-summary">Nie dodano jeszcze żadnych tagów.</p>
        )}
      </Card>

      <Card
        title="Składniki"
        description="Wybierz produkty z centralnego katalogu, określ ilość (całkowitą lub ułamkową) oraz jednostkę ze wspólnego słownika."
        headingLevel={2}
        headerActions={
          <Button
            type="button"
            variant="secondary"
            size="sm"
            disabled={isSubmitting || draft.ingredients.length >= 100}
            onClick={() =>
              setDraft((prev) => ({
                ...prev,
                ingredients: [...prev.ingredients, createEmptyIngredientRow()],
              }))
            }
          >
            Dodaj składnik
          </Button>
        }
      >
        {fieldErrors.ingredients && <Alert variant="error">{fieldErrors.ingredients}</Alert>}

        <div className="recipe-form__row-list">
          {draft.ingredients.map((row, index) => {
            const preservedInactiveUnit =
              row.preservedInactiveUnit !== null && !activeUnitIds.has(row.preservedInactiveUnit.id)
                ? row.preservedInactiveUnit
                : null;
            const isUsingInactiveUnit =
              preservedInactiveUnit !== null && row.unitId === String(preservedInactiveUnit.id);

            return (
              <div key={row.key} className="recipe-form__item-box">
                <div className="recipe-form__item-header">
                  <h3 className="recipe-form__item-title">Składnik {index + 1}</h3>
                  <div className="recipe-form__item-controls">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      disabled={isSubmitting || index === 0}
                      onClick={() => moveIngredient(index, -1)}
                    >
                      W górę
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      disabled={isSubmitting || index === draft.ingredients.length - 1}
                      onClick={() => moveIngredient(index, 1)}
                    >
                      W dół
                    </Button>
                    <Button
                      type="button"
                      variant="danger"
                      size="sm"
                      disabled={isSubmitting || draft.ingredients.length <= 1}
                      onClick={() => removeIngredient(index)}
                    >
                      Usuń
                    </Button>
                  </div>
                </div>

                {row.isLegacyDescriptive && (
                  <Alert variant="info">
                    Składnik opisowy spoza katalogu: <strong>{row.sourceIngredientName}</strong>
                    {row.sourceQuantityText ? ` (${row.sourceQuantityText})` : ''}. Możesz go
                    zachować, przypisać mu produkt z katalogu albo usunąć z przepisu.
                  </Alert>
                )}
                {!row.isLegacyDescriptive && row.sourceQuantityText && (
                  <p className="catalog-summary">
                    W źródle: {row.sourceIngredientName} ({row.sourceQuantityText})
                  </p>
                )}
                <div className="recipe-form__grid">
                  <div style={{ gridColumn: '1 / -1' }}>
                    <IngredientPicker
                      selectedId={row.ingredientId}
                      selectedName={row.ingredientName}
                      selectedIsActive={row.ingredientIsActive}
                      error={fieldErrors[`ingredients.${index}.ingredient_id`]}
                      disabled={isSubmitting}
                      required={!row.isLegacyDescriptive}
                      onSelect={(selected) => {
                        updateIngredient(index, {
                          ingredientId: selected.id,
                          ingredientName: selected.name,
                          ingredientIsActive: selected.is_active,
                        });
                        clearFieldError(`ingredients.${index}.ingredient_id`);
                      }}
                      onClear={() => {
                        updateIngredient(index, {
                          ingredientId: null,
                          ingredientName: '',
                          ingredientIsActive: true,
                        });
                      }}
                    />
                  </div>

                  <FormField
                    label="Ilość"
                    hint="Liczba całkowita lub ułamkowa (np. 250 lub 0.5)."
                    error={fieldErrors[`ingredients.${index}.quantity`]}
                    required={!row.quantityWasMissing}
                  >
                    {({ id, describedBy, invalid, required }) => (
                      <Input
                        id={id}
                        type="text"
                        inputMode="decimal"
                        placeholder="np. 150"
                        value={row.quantity}
                        disabled={isSubmitting}
                        invalid={invalid}
                        required={required}
                        aria-describedby={describedBy}
                        onChange={(event) => {
                          updateIngredient(index, { quantity: event.target.value });
                          clearFieldError(`ingredients.${index}.quantity`);
                        }}
                      />
                    )}
                  </FormField>

                  <FormField
                    label="Jednostka"
                    hint={
                      isUsingInactiveUnit
                        ? 'Ta jednostka została dezaktywowana. Możesz ją zachować dla tego składnika lub wybrać aktywną.'
                        : undefined
                    }
                    error={fieldErrors[`ingredients.${index}.unit_id`]}
                    required={!row.unitWasMissing}
                  >
                    {({ id, describedBy, required }) => (
                      <select
                        id={id}
                        className="catalog-select"
                        value={row.unitId}
                        disabled={isSubmitting}
                        required={required}
                        aria-describedby={describedBy}
                        onChange={(event) => {
                          updateIngredient(index, { unitId: event.target.value });
                          clearFieldError(`ingredients.${index}.unit_id`);
                        }}
                      >
                        <option value="">Wybierz jednostkę</option>
                        {preservedInactiveUnit && (
                          <optgroup label="Nieaktywna jednostka">
                            <option value={String(preservedInactiveUnit.id)}>
                              {preservedInactiveUnit.name} ({preservedInactiveUnit.symbol}) —
                              nieaktywna
                            </option>
                          </optgroup>
                        )}
                        {groupedUnits.map((group) => (
                          <optgroup key={group.dimension} label={group.label}>
                            {group.items.map((unit) => (
                              <option key={unit.id} value={String(unit.id)}>
                                {unit.name} ({unit.symbol})
                              </option>
                            ))}
                          </optgroup>
                        ))}
                      </select>
                    )}
                  </FormField>

                  <div style={{ gridColumn: '1 / -1' }}>
                    <FormField
                      label="Uwagi do składnika"
                      hint="Opcjonalnie (np. drobno posiekane, przesiana)."
                      error={fieldErrors[`ingredients.${index}.notes`]}
                    >
                      {({ id, describedBy, invalid }) => (
                        <Input
                          id={id}
                          type="text"
                          maxLength={500}
                          value={row.notes}
                          disabled={isSubmitting}
                          invalid={invalid}
                          aria-describedby={describedBy}
                          onChange={(event) => {
                            updateIngredient(index, { notes: event.target.value });
                            clearFieldError(`ingredients.${index}.notes`);
                          }}
                        />
                      )}
                    </FormField>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      </Card>

      <Card
        title="Kroki przygotowania"
        description="Opisz kolejne etapy przygotowania. Kolejność na liście zostanie zapisana w bazie danych."
        headingLevel={2}
        headerActions={
          <Button
            type="button"
            variant="secondary"
            size="sm"
            disabled={isSubmitting || draft.steps.length >= 100}
            onClick={() =>
              setDraft((prev) => ({
                ...prev,
                steps: [...prev.steps, createEmptyStepRow()],
              }))
            }
          >
            Dodaj krok
          </Button>
        }
      >
        {fieldErrors.steps && <Alert variant="error">{fieldErrors.steps}</Alert>}

        <div className="recipe-form__row-list">
          {draft.steps.map((step, index) => (
            <div key={step.key} className="recipe-form__item-box">
              <div className="recipe-form__item-header">
                <h3 className="recipe-form__item-title">Krok {index + 1}</h3>
                <div className="recipe-form__item-controls">
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    disabled={isSubmitting || index === 0}
                    onClick={() => moveStep(index, -1)}
                  >
                    W górę
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    disabled={isSubmitting || index === draft.steps.length - 1}
                    onClick={() => moveStep(index, 1)}
                  >
                    W dół
                  </Button>
                  <Button
                    type="button"
                    variant="danger"
                    size="sm"
                    disabled={isSubmitting || draft.steps.length <= 1}
                    onClick={() => removeStep(index)}
                  >
                    Usuń
                  </Button>
                </div>
              </div>

              <FormField
                label={`Instrukcja kroku ${index + 1}`}
                error={fieldErrors[`steps.${index}.instruction`]}
                required
              >
                {({ id, describedBy, invalid, required }) => (
                  <Textarea
                    id={id}
                    rows={3}
                    maxLength={2000}
                    placeholder="Opisz, co należy zrobić w tym kroku…"
                    value={step.instruction}
                    disabled={isSubmitting}
                    invalid={invalid}
                    required={required}
                    aria-describedby={describedBy}
                    onChange={(event) => updateStep(index, event.target.value)}
                  />
                )}
              </FormField>
            </div>
          ))}
        </div>
      </Card>

      <Card
        title="Zdjęcie przepisu"
        description="Obsługiwane formaty: JPEG, PNG, WebP (maks. 5 MB, wymiary 100×100–4096×4096 px)."
        headingLevel={2}
      >
        <div className="recipe-image-manager">
          {imageNotice && <Alert variant="success">{imageNotice}</Alert>}
          {imageError && <Alert variant="error">{imageError}</Alert>}

          {mode === 'edit' && recipeId && (
            <div className="recipe-image-manager__preview">
              <RecipeImage
                recipeId={recipeId}
                title={draft.title || 'Przepis'}
                image={currentImage}
                variant="detail"
              />
              {currentImage && (
                <p className="catalog-summary">
                  Zapisane zdjęcie: {currentImage.width}×{currentImage.height} px (
                  {formatFileSize(currentImage.size_bytes)}).
                </p>
              )}
            </div>
          )}

          {pendingPreviewUrl && pendingFile && (
            <div className="recipe-image-manager__preview">
              <p className="catalog-summary">
                Podgląd wybranego pliku: <strong>{pendingFile.name}</strong> (
                {formatFileSize(pendingFile.size)})
              </p>
              <div className="recipe-image-frame recipe-image-frame--detail">
                <img
                  src={pendingPreviewUrl}
                  alt="Podgląd wybranego zdjęcia przepisu"
                  className="recipe-image-frame__img"
                />
              </div>
            </div>
          )}

          <FormField
            label={currentImage ? 'Zastąp zdjęcie nowym plikiem' : 'Wybierz plik zdjęcia'}
            hint={
              mode === 'create'
                ? 'Zdjęcie zostanie przesłane automatycznie po zapisaniu przepisu.'
                : 'Wybierz plik, a następnie kliknij „Zapisz zdjęcie”, aby je przesłać lub zastąpić.'
            }
          >
            {({ id }) => (
              <input
                ref={fileInputRef}
                id={id}
                type="file"
                accept={ALLOWED_IMAGE_MIME_TYPES.join(',')}
                disabled={isSubmitting || isImageBusy}
                onChange={(event) => handleFileChange(event.target.files?.[0] ?? null)}
              />
            )}
          </FormField>

          <div className="catalog-actions">
            {mode === 'edit' && pendingFile && (
              <Button
                type="button"
                variant="primary"
                size="sm"
                loading={isImageBusy}
                onClick={() => void handleImmediateImageUpload()}
              >
                {currentImage ? 'Zastąp zdjęcie' : 'Zapisz zdjęcie'}
              </Button>
            )}

            {pendingFile && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                disabled={isSubmitting || isImageBusy}
                onClick={() => {
                  setPendingFile(null);
                  setImageError(null);
                  if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                  }
                }}
              >
                Wyczyść wybór
              </Button>
            )}

            {mode === 'edit' && currentImage && !confirmDeleteImage && (
              <Button
                type="button"
                variant="danger"
                size="sm"
                disabled={isSubmitting || isImageBusy}
                onClick={() => setConfirmDeleteImage(true)}
              >
                Usuń zdjęcie
              </Button>
            )}
          </div>

          {confirmDeleteImage && (
            <Alert variant="warning" title="Potwierdź usunięcie zdjęcia">
              <div className="catalog-confirm">
                <p>Czy na pewno chcesz usunąć aktualne zdjęcie tego przepisu?</p>
                <div className="catalog-actions">
                  <Button
                    type="button"
                    variant="danger"
                    size="sm"
                    loading={isImageBusy}
                    onClick={() => void handleDeleteCurrentImage()}
                  >
                    Tak, usuń zdjęcie
                  </Button>
                  <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    disabled={isImageBusy}
                    onClick={() => setConfirmDeleteImage(false)}
                  >
                    Anuluj
                  </Button>
                </div>
              </div>
            </Alert>
          )}
        </div>
      </Card>

      <div className="profile-actions-bar">
        <Button type="submit" variant="primary" loading={isSubmitting}>
          {mode === 'create' ? 'Utwórz przepis' : 'Zapisz zmiany'}
        </Button>
        <Link to={cancelTo} className="ui-button ui-button--secondary ui-button--md">
          Anuluj
        </Link>
      </div>
    </form>
  );
}
