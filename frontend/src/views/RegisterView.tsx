import { useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import {
  getApiErrorMessage,
  mapFieldValidationErrors,
  normalizeEmailInput,
  sanitizeInternalRedirect,
  validateEmail,
  validateName,
  validateNewPassword,
  validatePasswordConfirmation,
} from '../auth';
import { Alert, Button, Card, FormField, Input } from '../components/ui';
import { registerAccount } from '../services/apiClient';

interface RegisterFieldErrors {
  name?: string;
  email?: string;
  password?: string;
  password_confirmation?: string;
}

function extractRedirectState(state: unknown): string | undefined {
  if (typeof state === 'object' && state !== null && 'from' in state) {
    const sanitized = sanitizeInternalRedirect((state as { from?: unknown }).from, '');
    return sanitized.length > 0 ? sanitized : undefined;
  }

  return undefined;
}

export function RegisterView() {
  const navigate = useNavigate();
  const location = useLocation();
  const redirectFrom = extractRedirectState(location.state);

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [fieldErrors, setFieldErrors] = useState<RegisterFieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const clearFieldError = (field: keyof RegisterFieldErrors) => {
    setFieldErrors((current) => {
      if (!current[field]) {
        return current;
      }

      const next = { ...current };
      delete next[field];
      return next;
    });
  };

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isSubmitting) {
      return;
    }

    const nextErrors: RegisterFieldErrors = {};
    const nameError = validateName(name);
    const emailError = validateEmail(email);
    const passwordError = validateNewPassword(password);
    const confirmationError = validatePasswordConfirmation(password, passwordConfirmation);

    if (nameError) {
      nextErrors.name = nameError;
    }
    if (emailError) {
      nextErrors.email = emailError;
    }
    if (passwordError) {
      nextErrors.password = passwordError;
    }
    if (confirmationError) {
      nextErrors.password_confirmation = confirmationError;
    }

    if (Object.keys(nextErrors).length > 0) {
      setFieldErrors(nextErrors);
      setFormError('Popraw błędy w zaznaczonych polach formularza.');
      return;
    }

    setFieldErrors({});
    setFormError(null);
    setIsSubmitting(true);

    try {
      const result = await registerAccount({
        name: name.trim(),
        email: normalizeEmailInput(email),
        password,
        password_confirmation: passwordConfirmation,
      });

      if (!result.ok) {
        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (Object.keys(backendFieldErrors).length > 0) {
          setFieldErrors({
            name: backendFieldErrors.name,
            email: backendFieldErrors.email,
            password: backendFieldErrors.password,
            password_confirmation: backendFieldErrors.password_confirmation,
          });
        }
        setFormError(getApiErrorMessage(result.error));
        return;
      }

      navigate('/login', {
        replace: true,
        state: {
          ...(redirectFrom ? { from: redirectFrom } : {}),
          email: result.data.user.email,
          notice: {
            kind: 'success' as const,
            message: 'Konto zostało utworzone. Zaloguj się, aby rozpocząć korzystanie z aplikacji.',
          },
        },
      });
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="auth-view">
      <Card
        title="Rejestracja konta"
        headingLevel={1}
        padding="lg"
        description="Utwórz nowe konto w aplikacji MealMind. Po rejestracji zostaniesz przekierowany do logowania."
      >
        {formError && <Alert variant="error">{formError}</Alert>}

        <form className="auth-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
          <FormField label="Imię lub nazwa" error={fieldErrors.name} required>
            {({ id, describedBy, invalid, required }) => (
              <Input
                id={id}
                type="text"
                autoComplete="name"
                value={name}
                disabled={isSubmitting}
                invalid={invalid}
                required={required}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setName(event.target.value);
                  clearFieldError('name');
                }}
              />
            )}
          </FormField>

          <FormField label="Adres e-mail" error={fieldErrors.email} required>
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
                  clearFieldError('email');
                }}
              />
            )}
          </FormField>

          <FormField
            label="Hasło"
            hint="Od 15 do 128 znaków. Nie może składać się wyłącznie ze spacji."
            error={fieldErrors.password}
            required
          >
            {({ id, describedBy, invalid, required }) => (
              <Input
                id={id}
                type="password"
                autoComplete="new-password"
                value={password}
                disabled={isSubmitting}
                invalid={invalid}
                required={required}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setPassword(event.target.value);
                  clearFieldError('password');
                }}
              />
            )}
          </FormField>

          <FormField label="Powtórz hasło" error={fieldErrors.password_confirmation} required>
            {({ id, describedBy, invalid, required }) => (
              <Input
                id={id}
                type="password"
                autoComplete="new-password"
                value={passwordConfirmation}
                disabled={isSubmitting}
                invalid={invalid}
                required={required}
                aria-describedby={describedBy}
                onChange={(event) => {
                  setPasswordConfirmation(event.target.value);
                  clearFieldError('password_confirmation');
                }}
              />
            )}
          </FormField>

          <div className="auth-form__actions">
            <Button type="submit" variant="primary" fullWidth loading={isSubmitting}>
              Załóż konto
            </Button>
          </div>
        </form>

        <div className="auth-links">
          <span>Masz już konto?</span>
          <Link
            to="/login"
            state={redirectFrom ? { from: redirectFrom } : undefined}
            className="auth-links__item"
          >
            Przejdź do logowania
          </Link>
        </div>
      </Card>
    </div>
  );
}
