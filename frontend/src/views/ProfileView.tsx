import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { getApiErrorMessage, mapFieldValidationErrors, useAuth } from '../auth';
import { PreferenceCollectionField } from '../components/PreferenceCollectionField';
import { Alert, Button, Card, FormField, Input, LoadingState } from '../components/ui';
import {
  ALLERGY_PRESETS,
  DIET_TYPE_OPTIONS,
  FOOD_PREFERENCE_PRESETS,
  FOOD_RESTRICTION_PRESETS,
  INTOLERANCE_PRESETS,
  NUTRITION_GOAL_OPTIONS,
  buildProfilePatch,
  hasFormChanges,
  profilePayloadToFormValues,
  validateProfileForm,
  type ProfileFieldErrors,
  type ProfileFieldName,
  type ProfileFormValues,
} from '../profile/profilePreferences';
import { getProfile, updateProfile } from '../services/apiClient';
import type { DietType, NutritionGoal, UserProfilePayload } from '../types/api';

const PROFILE_FIELDS: readonly ProfileFieldName[] = [
  'name',
  'diet_type',
  'allergies',
  'intolerances',
  'food_preferences',
  'food_restrictions',
  'nutrition_goal',
  'daily_calorie_target',
  'protein_target_g',
  'carbohydrate_target_g',
  'fat_target_g',
];

function extractProfileFieldErrors(mapped: Record<string, string>): ProfileFieldErrors {
  const next: ProfileFieldErrors = {};

  for (const field of PROFILE_FIELDS) {
    if (mapped[field]) {
      next[field] = mapped[field];
      continue;
    }

    const nestedKey = Object.keys(mapped).find((key) => key.startsWith(`${field}.`));
    if (nestedKey) {
      next[field] = mapped[nestedKey];
    }
  }

  return next;
}

function ProfileViewContent() {
  const auth = useAuth();

  const [loadStatus, setLoadStatus] = useState<'loading' | 'ready' | 'error'>('loading');
  const [loadError, setLoadError] = useState<string | null>(null);
  const [loadTrigger, setLoadTrigger] = useState(0);
  const [savedPayload, setSavedPayload] = useState<UserProfilePayload | null>(null);
  const [values, setValues] = useState<ProfileFormValues | null>(null);

  const [fieldErrors, setFieldErrors] = useState<ProfileFieldErrors>({});
  const [formFeedback, setFormFeedback] = useState<{
    variant: 'success' | 'info' | 'error';
    message: string;
  } | null>(null);
  const [isSaving, setIsSaving] = useState(false);

  const isMountedRef = useRef(true);
  const sessionEpochRef = useRef(auth.sessionEpoch);

  useEffect(() => {
    sessionEpochRef.current = auth.sessionEpoch;
  }, [auth.sessionEpoch]);

  useEffect(() => {
    isMountedRef.current = true;
    const controller = new AbortController();
    const startEpoch = sessionEpochRef.current;

    void (async () => {
      const result = await getProfile({ signal: controller.signal });

      if (
        controller.signal.aborted ||
        !isMountedRef.current ||
        sessionEpochRef.current !== startEpoch
      ) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind === 'request_aborted') {
          return;
        }

        setLoadError(getApiErrorMessage(result.error));
        setLoadStatus('error');
        return;
      }

      setSavedPayload(result.data);
      setValues(profilePayloadToFormValues(result.data));
      setFieldErrors({});
      setFormFeedback(null);
      setLoadStatus('ready');
    })();

    return () => {
      isMountedRef.current = false;
      controller.abort();
    };
  }, [loadTrigger]);

  function handleRetryLoad() {
    setLoadStatus('loading');
    setLoadError(null);
    setLoadTrigger((count) => count + 1);
  }

  const baselineValues = useMemo(
    () => (savedPayload ? profilePayloadToFormValues(savedPayload) : null),
    [savedPayload],
  );

  const isDirty = useMemo(
    () => (values && baselineValues ? hasFormChanges(values, baselineValues) : false),
    [values, baselineValues],
  );

  function updateField<K extends ProfileFieldName>(field: K, nextValue: ProfileFormValues[K]) {
    setValues((current) => (current ? { ...current, [field]: nextValue } : current));
    setFieldErrors((current) => {
      if (!current[field]) {
        return current;
      }
      const next = { ...current };
      delete next[field];
      return next;
    });
    if (formFeedback?.variant === 'success' || formFeedback?.variant === 'info') {
      setFormFeedback(null);
    }
  }

  function handleResetChanges() {
    if (!baselineValues || isSaving) {
      return;
    }

    setValues(baselineValues);
    setFieldErrors({});
    setFormFeedback(null);
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isSaving || !savedPayload || !values) {
      return;
    }

    const validation = validateProfileForm(values);
    if (!validation.ok) {
      setFieldErrors(validation.errors);
      setFormFeedback({
        variant: 'error',
        message: 'Popraw błędy w zaznaczonych polach formularza.',
      });
      return;
    }

    const patch = buildProfilePatch(savedPayload, validation.data);
    if (Object.keys(patch).length === 0) {
      setFieldErrors({});
      setFormFeedback({
        variant: 'info',
        message: 'Nie wprowadzono żadnych zmian do zapisania.',
      });
      return;
    }

    const startEpoch = sessionEpochRef.current;

    setFieldErrors({});
    setFormFeedback(null);
    setIsSaving(true);

    try {
      const result = await updateProfile(patch);

      if (!isMountedRef.current || sessionEpochRef.current !== startEpoch) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind === 'request_aborted') {
          return;
        }

        const mappedErrors = mapFieldValidationErrors(result.error);
        const profileErrors = extractProfileFieldErrors(mappedErrors);
        if (Object.keys(profileErrors).length > 0) {
          setFieldErrors(profileErrors);
        }

        setFormFeedback({
          variant: 'error',
          message: getApiErrorMessage(result.error),
        });
        return;
      }

      const nameChanged = result.data.user.name !== auth.user?.name;

      setSavedPayload(result.data);
      setValues(profilePayloadToFormValues(result.data));
      setFieldErrors({});
      setFormFeedback({
        variant: 'success',
        message: 'Zapisano zmiany w profilu i preferencjach żywieniowych.',
      });

      if (nameChanged) {
        void auth.refreshUser();
      }
    } finally {
      if (isMountedRef.current && sessionEpochRef.current === startEpoch) {
        setIsSaving(false);
      }
    }
  }

  if (loadStatus === 'loading') {
    return (
      <div className="profile-view">
        <Card title="Profil i preferencje żywieniowe" headingLevel={1} padding="lg">
          <LoadingState title="Ładowanie danych profilu…" />
        </Card>
      </div>
    );
  }

  if (loadStatus === 'error' || !savedPayload || !values) {
    return (
      <div className="profile-view">
        <Card title="Profil i preferencje żywieniowe" headingLevel={1} padding="lg">
          <Alert
            variant="error"
            title="Nie udało się pobrać profilu"
            actions={
              <Button type="button" variant="secondary" size="sm" onClick={handleRetryLoad}>
                Spróbuj ponownie
              </Button>
            }
          >
            {loadError ?? 'Wystąpił błąd podczas ładowania profilu użytkownika.'}
          </Alert>
        </Card>
      </div>
    );
  }

  return (
    <div className="profile-view">
      <Card
        title="Profil i preferencje żywieniowe"
        headingLevel={1}
        padding="lg"
        description="Zarządzaj podstawowymi danymi konta, preferencjami żywieniowymi oraz własnymi celami kalorycznymi i makroskładników."
      >
        <p className="auth-meta">
          Preferencje i cele są określane samodzielnie — na tym etapie aplikacja nie oblicza
          automatycznie zapotrzebowania kalorycznego ani nie stanowi porady medycznej.
        </p>
      </Card>

      {formFeedback && <Alert variant={formFeedback.variant}>{formFeedback.message}</Alert>}

      <form className="profile-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
        <Card
          title="Dane konta"
          description="Podstawowe informacje o Twoim koncie w aplikacji MealMind."
          headingLevel={2}
        >
          <div className="profile-form__grid">
            <FormField
              label="Imię lub nazwa użytkownika"
              hint="Maksymalnie 255 znaków."
              error={fieldErrors.name}
              required
            >
              {({ id, describedBy, invalid, required }) => (
                <Input
                  id={id}
                  type="text"
                  autoComplete="name"
                  maxLength={255}
                  value={values.name}
                  disabled={isSaving}
                  invalid={invalid}
                  required={required}
                  aria-describedby={describedBy}
                  onChange={(event) => updateField('name', event.target.value)}
                />
              )}
            </FormField>

            <FormField
              label="Adres e-mail"
              hint="Adres e-mail służy do logowania i nie można go zmienić w tym formularzu."
            >
              {({ id, describedBy }) => (
                <Input
                  id={id}
                  type="email"
                  value={savedPayload.user.email}
                  readOnly
                  disabled
                  aria-describedby={describedBy}
                />
              )}
            </FormField>
          </div>

          <div className="profile-account-links">
            <span className="auth-meta">Ustawienia zabezpieczeń konta i TOTP:</span>
            <Link to="/security/2fa" className="auth-links__item">
              Przejdź do bezpieczeństwa konta
            </Link>
          </div>
        </Card>

        <Card
          title="Preferowany rodzaj diety"
          description="Określ ogólny model żywienia lub pozostaw brak preferencji."
          headingLevel={2}
        >
          <FormField
            label="Rodzaj diety"
            hint="Możesz w dowolnym momencie wrócić do opcji „Brak preferencji”."
            error={fieldErrors.diet_type}
          >
            {({ id, describedBy, invalid }) => (
              <select
                id={id}
                className={[
                  'ui-control',
                  'profile-select',
                  invalid ? 'ui-control--invalid' : '',
                ].join(' ')}
                value={values.diet_type}
                disabled={isSaving}
                aria-invalid={invalid || undefined}
                aria-describedby={describedBy}
                onChange={(event) => updateField('diet_type', event.target.value as DietType | '')}
              >
                <option value="">Brak preferencji</option>
                {DIET_TYPE_OPTIONS.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
            )}
          </FormField>
        </Card>

        <Card
          title="Alergie i nietolerancje pokarmowe"
          description="Wybierz pozycje z listy pomocniczej lub dodaj własne. Informacje mają charakter porządkowy i nie stanowią diagnozy medycznej."
          headingLevel={2}
        >
          <div className="profile-collections-grid">
            <PreferenceCollectionField
              label="Alergie pokarmowe"
              description="Składniki wywołujące reakcje alergiczne."
              presets={ALLERGY_PRESETS}
              values={values.allergies}
              disabled={isSaving}
              error={fieldErrors.allergies}
              inputPlaceholder="np. truskawki"
              emptyLabel="Nie wybrano żadnych alergii."
              onChange={(next) => updateField('allergies', next)}
            />

            <PreferenceCollectionField
              label="Nietolerancje pokarmowe"
              description="Składniki źle tolerowane przez organizm."
              presets={INTOLERANCE_PRESETS}
              values={values.intolerances}
              disabled={isSaving}
              error={fieldErrors.intolerances}
              inputPlaceholder="np. histamina"
              emptyLabel="Nie wybrano żadnych nietolerancji."
              onChange={(next) => updateField('intolerances', next)}
            />
          </div>
        </Card>

        <Card
          title="Preferencje i ograniczenia żywieniowe"
          description="Oddziel cechy potraw, które lubisz, od składników, których chcesz unikać."
          headingLevel={2}
        >
          <div className="profile-collections-grid">
            <PreferenceCollectionField
              label="Preferencje żywieniowe"
              description="Cechy potraw lub produktów, które preferujesz."
              presets={FOOD_PREFERENCE_PRESETS}
              values={values.food_preferences}
              disabled={isSaving}
              error={fieldErrors.food_preferences}
              inputPlaceholder="np. kuchnia śródziemnomorska"
              emptyLabel="Nie wybrano żadnych preferencji."
              onChange={(next) => updateField('food_preferences', next)}
            />

            <PreferenceCollectionField
              label="Ograniczenia żywieniowe"
              description="Produkty lub składniki, których chcesz unikać."
              presets={FOOD_RESTRICTION_PRESETS}
              values={values.food_restrictions}
              disabled={isSaving}
              error={fieldErrors.food_restrictions}
              inputPlaceholder="np. kofeina"
              emptyLabel="Nie wybrano żadnych ograniczeń."
              onChange={(next) => updateField('food_restrictions', next)}
            />
          </div>
        </Card>

        <Card
          title="Cele żywieniowe"
          description="Wszystkie cele są opcjonalne. Pozostaw pole puste, aby usunąć cel — wartość 0 g oznacza jawnie ustawiony cel makroskładnika."
          headingLevel={2}
        >
          <div className="profile-goals-grid">
            <FormField
              label="Cel żywieniowy"
              hint="Ogólny kierunek Twoich planów posiłków."
              error={fieldErrors.nutrition_goal}
            >
              {({ id, describedBy, invalid }) => (
                <select
                  id={id}
                  className={[
                    'ui-control',
                    'profile-select',
                    invalid ? 'ui-control--invalid' : '',
                  ].join(' ')}
                  value={values.nutrition_goal}
                  disabled={isSaving}
                  aria-invalid={invalid || undefined}
                  aria-describedby={describedBy}
                  onChange={(event) =>
                    updateField('nutrition_goal', event.target.value as NutritionGoal | '')
                  }
                >
                  <option value="">Brak określonego celu</option>
                  {NUTRITION_GOAL_OPTIONS.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
              )}
            </FormField>

            <FormField
              label="Dzienny cel kaloryczny (kcal/dzień)"
              hint="Liczba całkowita od 1 do 10 000 kcal."
              error={fieldErrors.daily_calorie_target}
            >
              {({ id, describedBy, invalid }) => (
                <Input
                  id={id}
                  type="text"
                  inputMode="numeric"
                  value={values.daily_calorie_target}
                  disabled={isSaving}
                  invalid={invalid}
                  aria-describedby={describedBy}
                  placeholder="np. 2200"
                  onChange={(event) => updateField('daily_calorie_target', event.target.value)}
                />
              )}
            </FormField>

            <FormField
              label="Dzienny cel białka (g/dzień)"
              hint="Od 0 do 1000 g (maks. 2 miejsca po przecinku)."
              error={fieldErrors.protein_target_g}
            >
              {({ id, describedBy, invalid }) => (
                <Input
                  id={id}
                  type="text"
                  inputMode="decimal"
                  value={values.protein_target_g}
                  disabled={isSaving}
                  invalid={invalid}
                  aria-describedby={describedBy}
                  placeholder="np. 120"
                  onChange={(event) => updateField('protein_target_g', event.target.value)}
                />
              )}
            </FormField>

            <FormField
              label="Dzienny cel węglowodanów (g/dzień)"
              hint="Od 0 do 1000 g (maks. 2 miejsca po przecinku)."
              error={fieldErrors.carbohydrate_target_g}
            >
              {({ id, describedBy, invalid }) => (
                <Input
                  id={id}
                  type="text"
                  inputMode="decimal"
                  value={values.carbohydrate_target_g}
                  disabled={isSaving}
                  invalid={invalid}
                  aria-describedby={describedBy}
                  placeholder="np. 250,5"
                  onChange={(event) => updateField('carbohydrate_target_g', event.target.value)}
                />
              )}
            </FormField>

            <FormField
              label="Dzienny cel tłuszczu (g/dzień)"
              hint="Od 0 do 1000 g (maks. 2 miejsca po przecinku)."
              error={fieldErrors.fat_target_g}
            >
              {({ id, describedBy, invalid }) => (
                <Input
                  id={id}
                  type="text"
                  inputMode="decimal"
                  value={values.fat_target_g}
                  disabled={isSaving}
                  invalid={invalid}
                  aria-describedby={describedBy}
                  placeholder="np. 75"
                  onChange={(event) => updateField('fat_target_g', event.target.value)}
                />
              )}
            </FormField>
          </div>
        </Card>

        <div className="profile-actions-bar">
          <Button type="submit" variant="primary" loading={isSaving} disabled={isSaving}>
            Zapisz zmiany
          </Button>
          <Button
            type="button"
            variant="secondary"
            disabled={isSaving || !isDirty}
            onClick={handleResetChanges}
          >
            Anuluj zmiany
          </Button>
        </div>
      </form>
    </div>
  );
}

export function ProfileView() {
  const auth = useAuth();

  return <ProfileViewContent key={`profile-session-${auth.sessionEpoch}`} />;
}
