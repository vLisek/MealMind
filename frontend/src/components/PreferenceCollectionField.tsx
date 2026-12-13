import { useId, useState, type KeyboardEvent } from 'react';
import {
  MAX_COLLECTION_ITEM_LENGTH,
  MAX_COLLECTION_ITEMS,
  getPresetLabel,
  validateNewCollectionItem,
  type SelectOption,
} from '../profile/profilePreferences';
import { Button, FormField, Input } from './ui';

export interface PreferenceCollectionFieldProps {
  label: string;
  description: string;
  presets: readonly SelectOption<string>[];
  values: readonly string[];
  disabled?: boolean;
  error?: string;
  inputPlaceholder: string;
  emptyLabel: string;
  onChange: (nextValues: string[]) => void;
}

export function PreferenceCollectionField({
  label,
  description,
  presets,
  values,
  disabled = false,
  error,
  inputPlaceholder,
  emptyLabel,
  onChange,
}: PreferenceCollectionFieldProps) {
  const inputId = useId();
  const [customValue, setCustomValue] = useState('');
  const [localError, setLocalError] = useState<string | undefined>(undefined);

  const displayedError = localError ?? error;

  function handleTogglePreset(presetValue: string) {
    if (disabled) {
      return;
    }

    setLocalError(undefined);

    if (values.includes(presetValue)) {
      onChange(values.filter((item) => item !== presetValue));
      return;
    }

    if (values.length >= MAX_COLLECTION_ITEMS) {
      setLocalError(`Możesz dodać maksymalnie ${MAX_COLLECTION_ITEMS} pozycji na jednej liście.`);
      return;
    }

    onChange([...values, presetValue]);
  }

  function handleAddCustom() {
    if (disabled) {
      return;
    }

    const validation = validateNewCollectionItem(customValue, values, presets);
    if (!validation.ok) {
      setLocalError(validation.error);
      return;
    }

    setLocalError(undefined);
    setCustomValue('');
    onChange([...values, validation.value]);
  }

  function handleCustomKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === 'Enter') {
      event.preventDefault();
      handleAddCustom();
    }
  }

  function handleRemoveItem(target: string) {
    if (disabled) {
      return;
    }

    setLocalError(undefined);
    onChange(values.filter((item) => item !== target));
  }

  function handleClearAll() {
    if (disabled) {
      return;
    }

    setLocalError(undefined);
    onChange([]);
  }

  return (
    <div className="preference-collection">
      <div className="preference-collection__header">
        <div>
          <h3 className="preference-collection__title">{label}</h3>
          <p className="preference-collection__description">{description}</p>
        </div>
        <span className="preference-collection__counter" aria-live="polite">
          {values.length} / {MAX_COLLECTION_ITEMS}
        </span>
      </div>

      <div className="preference-presets" role="group" aria-label={`Sugerowane: ${label}`}>
        {presets.map((preset) => {
          const isSelected = values.includes(preset.value);
          return (
            <button
              key={preset.value}
              type="button"
              className={['preference-chip', isSelected ? 'preference-chip--selected' : ''].join(
                ' ',
              )}
              aria-pressed={isSelected}
              disabled={disabled}
              onClick={() => handleTogglePreset(preset.value)}
            >
              {preset.label}
            </button>
          );
        })}
      </div>

      <FormField
        label={`Dodaj własną pozycję (${label.toLowerCase()})`}
        htmlFor={inputId}
        error={displayedError}
      >
        {({ id, describedBy, invalid }) => (
          <div className="preference-collection__add-row">
            <Input
              id={id}
              type="text"
              value={customValue}
              disabled={disabled}
              invalid={invalid}
              maxLength={MAX_COLLECTION_ITEM_LENGTH}
              aria-describedby={describedBy}
              placeholder={inputPlaceholder}
              onChange={(event) => {
                setCustomValue(event.target.value);
                if (localError) {
                  setLocalError(undefined);
                }
              }}
              onKeyDown={handleCustomKeyDown}
            />
            <Button type="button" variant="secondary" disabled={disabled} onClick={handleAddCustom}>
              Dodaj
            </Button>
          </div>
        )}
      </FormField>

      <div className="preference-collection__selected">
        <div className="preference-collection__selected-header">
          <span className="preference-collection__selected-label">Wybrane pozycje:</span>
          {values.length > 0 && (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={disabled}
              onClick={handleClearAll}
            >
              Wyczyść listę
            </Button>
          )}
        </div>

        {values.length === 0 ? (
          <p className="preference-collection__empty">{emptyLabel}</p>
        ) : (
          <ul className="preference-tag-list" aria-label={`Wybrane: ${label}`}>
            {values.map((item) => {
              const displayLabel = getPresetLabel(item, presets);
              return (
                <li key={item} className="preference-tag">
                  <span>{displayLabel}</span>
                  <button
                    type="button"
                    className="preference-tag__remove"
                    disabled={disabled}
                    aria-label={`Usuń ${displayLabel}`}
                    onClick={() => handleRemoveItem(item)}
                  >
                    ×
                  </button>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </div>
  );
}
