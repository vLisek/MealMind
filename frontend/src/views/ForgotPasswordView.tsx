import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import {
  getApiErrorMessage,
  mapFieldValidationErrors,
  normalizeEmailInput,
  validateEmail,
} from '../auth';
import { Alert, Button, Card, FormField, Input } from '../components/ui';
import { requestPasswordReset } from '../services/apiClient';

export function ForgotPasswordView() {
  const [email, setEmail] = useState('');
  const [emailError, setEmailError] = useState<string | undefined>(undefined);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitted, setIsSubmitted] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isSubmitting) {
      return;
    }

    const validationError = validateEmail(email);
    if (validationError) {
      setEmailError(validationError);
      setFormError('Popraw błąd w polu adresu e-mail.');
      return;
    }

    setEmailError(undefined);
    setFormError(null);
    setIsSubmitting(true);

    try {
      const result = await requestPasswordReset({
        email: normalizeEmailInput(email),
      });

      if (!result.ok) {
        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (backendFieldErrors.email) {
          setEmailError(backendFieldErrors.email);
        }
        setFormError(getApiErrorMessage(result.error));
        return;
      }

      setIsSubmitted(true);
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="auth-view">
      <Card
        title="Odzyskiwanie hasła"
        headingLevel={1}
        padding="lg"
        description="Podaj adres e-mail powiązany z kontem. Jeśli konto istnieje, wyślemy instrukcję ustawienia nowego hasła."
      >
        {isSubmitted ? (
          <>
            <Alert variant="success" title="Żądanie zostało przyjęte">
              Jeżeli podany adres e-mail jest powiązany z kontem MealMind, wkrótce wyślemy wiadomość
              z jednorazowym odnośnikiem do ustawienia nowego hasła (ważnym przez 30 minut). Sprawdź
              skrzynkę odbiorczą oraz folder spam.
            </Alert>
            <div className="auth-form__actions">
              <Link
                to="/login"
                className="ui-button ui-button--primary ui-button--md ui-button--full"
              >
                Wróć do logowania
              </Link>
              <Button
                type="button"
                variant="ghost"
                fullWidth
                onClick={() => {
                  setIsSubmitted(false);
                  setFormError(null);
                }}
              >
                Wyślij ponownie na inny adres
              </Button>
            </div>
          </>
        ) : (
          <>
            {formError && <Alert variant="error">{formError}</Alert>}

            <form className="auth-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
              <FormField label="Adres e-mail" error={emailError} required>
                {({ id, describedBy, invalid, required }) => (
                  <Input
                    id={id}
                    type="email"
                    autoComplete="email"
                    value={email}
                    disabled={isSubmitting}
                    invalid={invalid}
                    required={required}
                    aria-describedby={describedBy}
                    onChange={(event) => {
                      setEmail(event.target.value);
                      setEmailError(undefined);
                    }}
                  />
                )}
              </FormField>

              <div className="auth-form__actions">
                <Button type="submit" variant="primary" fullWidth loading={isSubmitting}>
                  Wyślij instrukcję resetowania
                </Button>
              </div>
            </form>

            <div className="auth-links">
              <span>Pamiętasz swoje hasło?</span>
              <Link to="/login" className="auth-links__item">
                Wróć do logowania
              </Link>
            </div>
          </>
        )}
      </Card>
    </div>
  );
}
