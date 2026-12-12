import { useEffect, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import {
  formatRetryAfterDuration,
  getApiErrorMessage,
  mapFieldValidationErrors,
  sanitizeInternalRedirect,
  useAuth,
  validateRecoveryCode,
  validateTotpCode,
} from '../auth';
import { Alert, Button, Card, FormField, Input } from '../components/ui';

type VerificationMethod = 'totp' | 'recovery';

export function TwoFactorVerifyView() {
  const auth = useAuth();
  const navigate = useNavigate();

  const [method, setMethod] = useState<VerificationMethod>('totp');
  const [totpCode, setTotpCode] = useState('');
  const [recoveryCode, setRecoveryCode] = useState('');
  const [fieldError, setFieldError] = useState<string | undefined>(undefined);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [now, setNow] = useState(() => Date.now());

  const expiresAt = auth.twoFactorChallenge?.expiresAt ?? null;
  const remainingSeconds =
    expiresAt !== null ? Math.max(0, Math.ceil((expiresAt - now) / 1000)) : 0;
  const isLocallyExpired = expiresAt !== null && remainingSeconds === 0;

  useEffect(() => {
    if (expiresAt === null) {
      return;
    }

    const intervalId = setInterval(() => {
      setNow(Date.now());
    }, 1000);

    return () => {
      clearInterval(intervalId);
    };
  }, [expiresAt]);

  function handleToggleMethod() {
    if (isSubmitting) {
      return;
    }

    setMethod((current) => (current === 'totp' ? 'recovery' : 'totp'));
    setFieldError(undefined);
    setFormError(null);
  }

  function handleBackToLogin() {
    auth.cancelTwoFactorChallenge();
    navigate('/login', { replace: true });
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isSubmitting) {
      return;
    }

    if (isLocallyExpired) {
      auth.clearLocalSession({
        kind: 'warning',
        message:
          'Czas na wpisanie kodu weryfikacyjnego minął (5 minut). Zaloguj się ponownie od początku.',
      });
      navigate('/login', { replace: true });
      return;
    }

    const validationError =
      method === 'totp' ? validateTotpCode(totpCode) : validateRecoveryCode(recoveryCode);

    if (validationError) {
      setFieldError(validationError);
      setFormError('Popraw błąd w polu formularza.');
      return;
    }

    setFieldError(undefined);
    setFormError(null);
    setIsSubmitting(true);

    const destination = sanitizeInternalRedirect(auth.twoFactorChallenge?.redirectTo, '/');

    try {
      const result = await auth.verifyTwoFactor(
        method === 'totp' ? { code: totpCode } : { recovery_code: recoveryCode.trim() },
      );

      if (!result.ok) {
        if (
          result.error.kind === 'api_error' &&
          (result.error.code === 'invalid_challenge' || result.error.code === 'challenge_expired')
        ) {
          navigate('/login', { replace: true });
          return;
        }

        const backendFieldErrors = mapFieldValidationErrors(result.error);
        const mappedError =
          method === 'totp' ? backendFieldErrors.code : backendFieldErrors.recovery_code;

        if (mappedError) {
          setFieldError(mappedError);
        }

        setFormError(getApiErrorMessage(result.error));
        return;
      }

      navigate(destination, { replace: true });
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="auth-view">
      <Card
        title="Weryfikacja dwuetapowa"
        headingLevel={1}
        padding="lg"
        description={
          method === 'totp'
            ? 'Wpisz 6-cyfrowy kod wygenerowany przez Twoją aplikację uwierzytelniającą.'
            : 'Wpisz jeden z jednorazowych kodów odzyskiwania zapisanych podczas aktywacji 2FA.'
        }
      >
        {isLocallyExpired ? (
          <Alert variant="warning" title="Okno weryfikacji wygasło">
            Sesja logowania dwuetapowego wygasła po 5 minutach. Wróć do ekranu logowania i
            rozpocznij ponownie.
          </Alert>
        ) : (
          <p className="auth-meta">
            Okno weryfikacji logowania wygasa za{' '}
            <strong>{formatRetryAfterDuration(remainingSeconds)}</strong> (maksymalnie 5 błędnych
            prób).
          </p>
        )}

        {formError && <Alert variant="error">{formError}</Alert>}

        <form className="auth-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
          {method === 'totp' ? (
            <FormField
              label="Kod z aplikacji (6 cyfr)"
              hint="Kod w aplikacji zmienia się co 30 sekund. Jeśli właśnie aktywowałeś 2FA, poczekaj na kolejny kod."
              error={fieldError}
              required
            >
              {({ id, describedBy, invalid, required }) => (
                <Input
                  id={id}
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  maxLength={6}
                  monospace
                  value={totpCode}
                  disabled={isSubmitting || isLocallyExpired}
                  invalid={invalid}
                  required={required}
                  aria-describedby={describedBy}
                  placeholder="000000"
                  onChange={(event) => {
                    setTotpCode(event.target.value);
                    setFieldError(undefined);
                  }}
                />
              )}
            </FormField>
          ) : (
            <FormField
              label="Kod odzyskiwania"
              hint="Wielkość liter oraz myślniki nie mają znaczenia. Każdy kod można wykorzystać tylko raz."
              error={fieldError}
              required
            >
              {({ id, describedBy, invalid, required }) => (
                <Input
                  id={id}
                  type="text"
                  inputMode="text"
                  autoComplete="off"
                  spellCheck={false}
                  maxLength={64}
                  monospace
                  value={recoveryCode}
                  disabled={isSubmitting || isLocallyExpired}
                  invalid={invalid}
                  required={required}
                  aria-describedby={describedBy}
                  placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXXX"
                  onChange={(event) => {
                    setRecoveryCode(event.target.value);
                    setFieldError(undefined);
                  }}
                />
              )}
            </FormField>
          )}

          <div className="auth-form__actions">
            <Button
              type="submit"
              variant="primary"
              fullWidth
              loading={isSubmitting}
              disabled={isLocallyExpired}
            >
              Potwierdź i zaloguj się
            </Button>
            <Button
              type="button"
              variant="ghost"
              fullWidth
              disabled={isSubmitting}
              onClick={handleToggleMethod}
            >
              {method === 'totp' ? 'Użyj kodu odzyskiwania' : 'Użyj 6-cyfrowego kodu z aplikacji'}
            </Button>
            <Button
              type="button"
              variant="secondary"
              fullWidth
              disabled={isSubmitting}
              onClick={handleBackToLogin}
            >
              Wróć do logowania
            </Button>
          </div>
        </form>
      </Card>
    </div>
  );
}
