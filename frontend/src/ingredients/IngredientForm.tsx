import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { getApiErrorMessage } from '../auth';
import { Alert, Button, Card, Checkbox, FormField, Input, Textarea } from '../components/ui';
import type { AdminIngredientDetail, ApiResult, IngredientPayload } from '../types/api';
import {
  MAX_ALIASES,
  createPayload,
  serverFieldErrors,
  updatePayload,
  validateForm,
  type AliasValues,
  type FormErrors,
  type IngredientFormValues,
} from './form';
import { NUTRIENTS } from './format';

export interface IngredientFormProps {
  mode: 'create' | 'edit';
  initialValues: IngredientFormValues;
  save: (payload: IngredientPayload) => Promise<ApiResult<AdminIngredientDetail>>;
  onSaved: (data: AdminIngredientDetail) => void;
  cancel: ReactNode;
}

/** Fields that have a place of their own for a message. */
const SHOWN_KEY = /^(name|description|density_g_per_ml|aliases(\.\d+\.name)?|nutrition\.\w+)$/;

export function IngredientForm({
  mode,
  initialValues,
  save,
  onSaved,
  cancel,
}: IngredientFormProps) {
  // The baseline does not follow later renders of the parent.
  const [initial] = useState(initialValues);
  const [values, setValues] = useState(initialValues);
  const [errors, setErrors] = useState<FormErrors>({});
  const [feedback, setFeedback] = useState<{ variant: 'info' | 'error'; message: string } | null>(
    null,
  );
  const [isSaving, setIsSaving] = useState(false);
  const [errorRound, setErrorRound] = useState(0);
  const [nextAliasKey, setNextAliasKey] = useState(initialValues.aliases.length);

  const formRef = useRef<HTMLFormElement>(null);
  // State updates are not immediate; the ref stops a second submit at once.
  const savingRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;

    return () => {
      mountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    if (errorRound > 0) {
      formRef.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }
  }, [errorRound]);

  function change(changes: Partial<IngredientFormValues>) {
    setValues((current) => ({ ...current, ...changes }));
    setFeedback(null);
  }

  function changeAlias(index: number, changes: Partial<AliasValues>) {
    change({
      aliases: values.aliases.map((alias, position) =>
        position === index ? { ...alias, ...changes } : alias,
      ),
    });
  }

  function addAlias() {
    change({ aliases: [...values.aliases, { key: nextAliasKey, name: '', locale: '' }] });
    setNextAliasKey(nextAliasKey + 1);
  }

  function removeAlias(index: number) {
    change({ aliases: values.aliases.filter((_, position) => position !== index) });
    // Alias messages are bound to row numbers, which have just shifted.
    setErrors((current) =>
      Object.fromEntries(Object.entries(current).filter(([key]) => !key.startsWith('aliases'))),
    );
  }

  function showErrors(next: FormErrors, message: string) {
    setErrors(next);
    setFeedback({ variant: 'error', message });
    setErrorRound((round) => round + 1);
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();

    if (savingRef.current) {
      return;
    }

    const clientErrors = validateForm(values);

    if (Object.keys(clientErrors).length > 0) {
      showErrors(clientErrors, 'Popraw błędy w zaznaczonych polach formularza.');
      return;
    }

    const payload = mode === 'create' ? createPayload(values) : updatePayload(initial, values);

    setErrors({});

    if (Object.keys(payload).length === 0) {
      setFeedback({ variant: 'info', message: 'Nie ma zmian do zapisania.' });
      return;
    }

    savingRef.current = true;
    setIsSaving(true);
    setFeedback(null);

    const result = await save(payload);

    if (!mountedRef.current) {
      return;
    }

    savingRef.current = false;
    setIsSaving(false);

    if (result.ok) {
      onSaved(result.data);
      return;
    }

    if (result.error.kind === 'request_aborted') {
      return;
    }

    let message = getApiErrorMessage(result.error);

    // Without an answer a new product may already exist.
    if (
      mode === 'create' &&
      (result.error.kind === 'request_timeout' || result.error.kind === 'network_error')
    ) {
      message += ' Zanim zapiszesz ponownie, sprawdź na liście, czy produkt już nie powstał.';
    }

    const fieldErrors = serverFieldErrors(result.error);
    const hidden = Object.keys(fieldErrors).filter((key) => !SHOWN_KEY.test(key));

    if (hidden.length > 0) {
      message += ` Odrzucone pola: ${hidden.join(', ')}.`;
    }

    showErrors(fieldErrors, message);
  }

  return (
    <form ref={formRef} className="catalog-form" noValidate onSubmit={handleSubmit}>
      <fieldset className="catalog-form__fields" disabled={isSaving}>
        <Card title="Dane produktu">
          <FormField label="Nazwa" error={errors.name} required>
            {({ id, describedBy, invalid, required }) => (
              <Input
                id={id}
                value={values.name}
                aria-describedby={describedBy}
                invalid={invalid}
                required={required}
                autoComplete="off"
                onChange={(event) => change({ name: event.target.value })}
              />
            )}
          </FormField>
          <FormField label="Opis" error={errors.description}>
            {({ id, describedBy, invalid }) => (
              <Textarea
                id={id}
                value={values.description}
                aria-describedby={describedBy}
                invalid={invalid}
                onChange={(event) => change({ description: event.target.value })}
              />
            )}
          </FormField>
          <FormField label="Gęstość (g/ml)" hint="Opcjonalnie." error={errors.density_g_per_ml}>
            {({ id, describedBy, invalid }) => (
              <Input
                id={id}
                value={values.density}
                inputMode="decimal"
                aria-describedby={describedBy}
                invalid={invalid}
                autoComplete="off"
                onChange={(event) => change({ density: event.target.value })}
              />
            )}
          </FormField>
          <Checkbox
            label="Produkt aktywny"
            description="Nieaktywny produkt nie jest proponowany do nowych przepisów."
            checked={values.isActive}
            onChange={(event) => change({ isActive: event.target.checked })}
          />
        </Card>

        <Card title="Inne nazwy">
          {errors.aliases && <Alert variant="error">{errors.aliases}</Alert>}
          {values.aliases.map((alias, index) => (
            <div key={alias.key} className="catalog-alias">
              <FormField
                label={`Inna nazwa ${index + 1}`}
                error={errors[`aliases.${index}.name`]}
                required
              >
                {({ id, describedBy, invalid, required }) => (
                  <Input
                    id={id}
                    value={alias.name}
                    aria-describedby={describedBy}
                    invalid={invalid}
                    required={required}
                    autoComplete="off"
                    onChange={(event) => changeAlias(index, { name: event.target.value })}
                  />
                )}
              </FormField>
              <FormField label={`Język nazwy ${index + 1}`}>
                {({ id }) => (
                  <select
                    id={id}
                    className="catalog-select"
                    value={alias.locale}
                    onChange={(event) => changeAlias(index, { locale: event.target.value })}
                  >
                    <option value="">Dowolny</option>
                    <option value="pl">Polski</option>
                    <option value="en">Angielski</option>
                    {!['', 'pl', 'en'].includes(alias.locale) && (
                      <option value={alias.locale}>{alias.locale}</option>
                    )}
                  </select>
                )}
              </FormField>
              <Button
                variant="ghost"
                aria-label={`Usuń inną nazwę ${index + 1}`}
                onClick={() => removeAlias(index)}
              >
                Usuń
              </Button>
            </div>
          ))}
          <div>
            <Button
              variant="secondary"
              disabled={values.aliases.length >= MAX_ALIASES}
              onClick={addAlias}
            >
              Dodaj nazwę
            </Button>
          </div>
        </Card>

        <Card title="Wartości odżywcze na 100 g" description="Puste pole oznacza brak danych.">
          <div className="catalog-form__grid">
            {NUTRIENTS.map(({ key, label, unit }) => (
              <FormField key={key} label={`${label} (${unit})`} error={errors[`nutrition.${key}`]}>
                {({ id, describedBy, invalid }) => (
                  <Input
                    id={id}
                    value={values.nutrition[key]}
                    inputMode="decimal"
                    aria-describedby={describedBy}
                    invalid={invalid}
                    autoComplete="off"
                    onChange={(event) =>
                      change({ nutrition: { ...values.nutrition, [key]: event.target.value } })
                    }
                  />
                )}
              </FormField>
            ))}
          </div>
        </Card>
      </fieldset>

      {feedback && <Alert variant={feedback.variant}>{feedback.message}</Alert>}

      <div className="catalog-actions">
        <Button type="submit" loading={isSaving}>
          {mode === 'create' ? 'Dodaj produkt' : 'Zapisz zmiany'}
        </Button>
        {cancel}
      </div>
    </form>
  );
}
