import { useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import {
  getApiErrorMessage,
  mapFieldValidationErrors,
  normalizeEmailInput,
  sanitizeInternalRedirect,
  useAuth,
  validateEmail,
  validateExistingPassword,
} from '../auth';
import { Alert, Button, Card, FormField, Input } from '../components/ui';

interface LoginFieldErrors {
  email?: string;
  password?: string;
}

interface LoginBannerNotice {
  kind: 'info' | 'success' | 'warning' | 'error';
  message: string;
}

interface ParsedLoginLocationState {
  from: string;
  prefilledEmail: string;
  notice: LoginBannerNotice | null;
}

function parseLoginLocationState(state: unknown): ParsedLoginLocationState {
  if (typeof state !== 'object' || state === null) {
    return { from: '/', prefilledEmail: '', notice: null };
  }

  const record = state as Record<string, unknown>;
  const from = sanitizeInternalRedirect(record.from, '/');
  const prefilledEmail = typeof record.email === 'string' ? record.email : '';

  let notice: LoginBannerNotice | null = null;
  if (typeof record.notice === 'object' && record.notice !== null) {
    const candidate = record.notice as Record<string, unknown>;
    if (
      typeof candidate.message === 'string' &&
      (candidate.kind === 'info' ||
        candidate.kind === 'success' ||
        candidate.kind === 'warning' ||
        candidate.kind === 'error')
    ) {
      notice = { kind: candidate.kind, message: candidate.message };
    }
  }

  return { from, prefilledEmail, notice };
}

export function LoginView() {
  const auth = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const locationInfo = parseLoginLocationState(location.state);

  const [email, setEmail] = useState(
    () => locationInfo.prefilledEmail || auth.sessionNotice?.email || '',
  );
  const [password, setPassword] = useState('');
  const [fieldErrors, setFieldErrors] = useState<LoginFieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const clearFieldError = (field: keyof LoginFieldErrors) => {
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

    const nextErrors: LoginFieldErrors = {};
    const emailError = validateEmail(email);
    const passwordError = validateExistingPassword(password);

    if (emailError) {
      nextErrors.email = emailError;
    }
    if (passwordError) {
      nextErrors.password = passwordError;
    }

    if (Object.keys(nextErrors).length > 0) {
      setFieldErrors(nextErrors);
      setFormError('Popraw błędy w zaznaczonych polach formularza.');
      return;
    }

    setFieldErrors({});
    setFormError(null);
    auth.clearSessionNotice();
    setIsSubmitting(true);

    try {
      const result = await auth.login(
        {
          email: normalizeEmailInput(email),
          password,
        },
        locationInfo.from,
      );

      if (!result.ok) {
        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (Object.keys(backendFieldErrors).length > 0) {
          setFieldErrors({
            email: backendFieldErrors.email,
            password: backendFieldErrors.password,
          });
        }
        setFormError(getApiErrorMessage(result.error));
        return;
      }

      if (result.data.two_factor_required) {
        navigate('/login/2fa', { replace: true });
        return;
      }

      navigate(locationInfo.from, { replace: true });
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="auth-view">
      <Card
        title="Logowanie"
        headingLevel={1}
        padding="lg"
        description="Zaloguj się do swojego konta MealMind."
      >
        {locationInfo.notice && !formError && (
          <Alert variant={locationInfo.notice.kind}>{locationInfo.notice.message}</Alert>
        )}

        {auth.sessionNotice && !formError && (
          <Alert
            variant={auth.sessionNotice.kind}
            actions={
              <Button variant="ghost" size="sm" onClick={auth.clearSessionNotice}>
                Zamknij
              </Button>
            }
          >
            {auth.sessionNotice.message}
          </Alert>
        )}

        {formError && <Alert variant="error">{formError}</Alert>}

        <form className="auth-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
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

          <FormField label="Hasło" error={fieldErrors.password} required>
            {({ id, describedBy, invalid, required }) => (
              <Input
                id={id}
                type="password"
                autoComplete="current-password"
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

          <div className="auth-form__actions">
            <Button type="submit" variant="primary" fullWidth loading={isSubmitting}>
              Zaloguj się
            </Button>
          </div>
        </form>

        <div className="auth-links">
          <Link to="/forgot-password" className="auth-links__item">
            Nie pamiętasz hasła?
          </Link>
          <Link
            to="/register"
            state={locationInfo.from !== '/' ? { from: locationInfo.from } : undefined}
            className="auth-links__item"
          >
            Załóż konto
          </Link>
        </div>
      </Card>
    </div>
  );
}
