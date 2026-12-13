import { useEffect, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import {
  getApiErrorMessage,
  mapFieldValidationErrors,
  parseResetPasswordHash,
  useAuth,
  validateNewPassword,
  validatePasswordConfirmation,
  type ParsedResetHashResult,
} from '../auth';
import { Alert, Button, Card, FormField, Input } from '../components/ui';
import { resetPassword } from '../services/apiClient';

interface ResetFieldErrors {
  password?: string;
  password_confirmation?: string;
}

export function ResetPasswordView() {
  const auth = useAuth();
  const location = useLocation();
  const navigate = useNavigate();

  const [lastHash, setLastHash] = useState(location.hash);
  const [resetParams, setResetParams] = useState<ParsedResetHashResult>(() =>
    parseResetPasswordHash(location.hash),
  );
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [fieldErrors, setFieldErrors] = useState<ResetFieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [isTokenRejected, setIsTokenRejected] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  if (location.hash.length > 0 && location.hash !== lastHash) {
    setLastHash(location.hash);
    setResetParams(parseResetPasswordHash(location.hash));
    setIsTokenRejected(false);
    setFormError(null);
    setFieldErrors({});
  }

  useEffect(() => {
    if (location.hash.length > 0) {
      navigate(
        {
          pathname: location.pathname,
          search: location.search,
          hash: '',
        },
        { replace: true },
      );
    }
  }, [location.hash, location.pathname, location.search, navigate]);

  const clearFieldError = (field: keyof ResetFieldErrors) => {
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

    if (isSubmitting || !resetParams.ok || isTokenRejected) {
      return;
    }

    const nextErrors: ResetFieldErrors = {};
    const passwordError = validateNewPassword(password);
    const confirmationError = validatePasswordConfirmation(password, passwordConfirmation);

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
      const result = await resetPassword({
        email: resetParams.email,
        token: resetParams.token,
        password,
        password_confirmation: passwordConfirmation,
      });

      if (!result.ok) {
        if (result.error.kind === 'api_error' && result.error.code === 'invalid_reset_token') {
          setIsTokenRejected(true);
          setFormError(getApiErrorMessage(result.error));
          return;
        }

        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (backendFieldErrors.token || backendFieldErrors.email) {
          setIsTokenRejected(true);
          setFormError(
            backendFieldErrors.token ??
              backendFieldErrors.email ??
              getApiErrorMessage(result.error),
          );
          return;
        }

        if (backendFieldErrors.password || backendFieldErrors.password_confirmation) {
          setFieldErrors({
            password: backendFieldErrors.password,
            password_confirmation: backendFieldErrors.password_confirmation,
          });
        }

        setFormError(getApiErrorMessage(result.error));
        return;
      }

      const targetEmail = resetParams.email;
      setPassword('');
      setPasswordConfirmation('');
      setResetParams({ ok: false, reason: 'missing' });

      auth.clearLocalSession(null);

      navigate('/login', {
        replace: true,
        state: {
          email: targetEmail,
          notice: {
            kind: 'success' as const,
            message:
              'Hasło zostało zmienione, a wszystkie wcześniejsze sesje unieważniono. Zaloguj się nowym hasłem.',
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
        title="Ustawienie nowego hasła"
        headingLevel={1}
        padding="lg"
        description="Ustaw nowe hasło dla swojego konta MealMind. Zmiana hasła unieważni wszystkie aktywne sesje, ale nie wyłączy TOTP."
      >
        {!resetParams.ok ? (
          <>
            <Alert variant="error" title="Nieprawidłowy lub niepełny odnośnik">
              {resetParams.reason === 'missing'
                ? 'Brakuje danych resetowania hasła w adresie strony. Otwórz pełny odnośnik z wiadomości e-mail lub poproś o nowy.'
                : 'Odnośnik do resetowania hasła ma nieprawidłowy format lub został uszkodzony. Poproś o wygenerowanie nowego odnośnika.'}
            </Alert>
            <div className="auth-form__actions">
              <Link
                to="/forgot-password"
                className="ui-button ui-button--primary ui-button--md ui-button--full"
              >
                Poproś o nowy odnośnik
              </Link>
              <Link
                to="/login"
                className="ui-button ui-button--secondary ui-button--md ui-button--full"
              >
                Wróć do logowania
              </Link>
            </div>
          </>
        ) : (
          <>
            <p className="auth-meta">
              Resetowanie hasła dla konta: <strong>{resetParams.email}</strong>
            </p>

            {formError && <Alert variant="error">{formError}</Alert>}

            {isTokenRejected ? (
              <div className="auth-form__actions">
                <Link
                  to="/forgot-password"
                  className="ui-button ui-button--primary ui-button--md ui-button--full"
                >
                  Poproś o nowy odnośnik
                </Link>
                <Link
                  to="/login"
                  className="ui-button ui-button--secondary ui-button--md ui-button--full"
                >
                  Wróć do logowania
                </Link>
              </div>
            ) : (
              <form className="auth-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
                <FormField
                  label="Nowe hasło"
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

                <FormField
                  label="Powtórz nowe hasło"
                  error={fieldErrors.password_confirmation}
                  required
                >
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
                    Ustaw nowe hasło
                  </Button>
                </div>
              </form>
            )}

            <div className="auth-links">
              <Link to="/login" className="auth-links__item">
                Wróć do logowania
              </Link>
              <Link to="/forgot-password" className="auth-links__item">
                Wyślij nowy odnośnik
              </Link>
            </div>
          </>
        )}
      </Card>
    </div>
  );
}
