import { useEffect, useRef, useState, type FormEvent } from 'react';
import {
  getApiErrorMessage,
  mapFieldValidationErrors,
  useOptionalAuth,
  validateExistingPassword,
  validateRecoveryCode,
  validateTotpCode,
} from '../auth';
import type { ApiResult, TwoFactorReauthRequest } from '../types/api';
import { Alert, Button, Checkbox, FormField, Input } from './ui';

type ReauthMethod = 'totp' | 'recovery';

interface ReauthFieldErrors {
  current_password?: string;
  code?: string;
  recovery_code?: string;
  confirmation?: string;
}

export interface TwoFactorReauthFormProps<T> {
  submitLabel: string;
  submitVariant?: 'primary' | 'danger';
  confirmationCheckbox?: {
    label: string;
    description: string;
    requiredError: string;
  };
  onSubmitRequest: (payload: TwoFactorReauthRequest) => Promise<ApiResult<T>>;
  onSuccess: (data: T, sessionEpoch: number) => void;
  onTwoFactorNotEnabled?: () => void;
}

export function TwoFactorReauthForm<T>({
  submitLabel,
  submitVariant = 'primary',
  confirmationCheckbox,
  onSubmitRequest,
  onSuccess,
  onTwoFactorNotEnabled,
}: TwoFactorReauthFormProps<T>) {
  const auth = useOptionalAuth();
  const [method, setMethod] = useState<ReauthMethod>('totp');
  const [currentPassword, setCurrentPassword] = useState('');
  const [totpCode, setTotpCode] = useState('');
  const [recoveryCode, setRecoveryCode] = useState('');
  const [isConfirmed, setIsConfirmed] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<ReauthFieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const isMountedRef = useRef(true);
  const sessionEpochRef = useRef(auth?.sessionEpoch ?? 0);

  useEffect(() => {
    sessionEpochRef.current = auth?.sessionEpoch ?? 0;
  }, [auth?.sessionEpoch]);

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  const clearFieldError = (field: keyof ReauthFieldErrors) => {
    setFieldErrors((current) => {
      if (!current[field]) {
        return current;
      }

      const next = { ...current };
      delete next[field];
      return next;
    });
  };

  function handleToggleMethod() {
    if (isSubmitting) {
      return;
    }

    setMethod((current) => (current === 'totp' ? 'recovery' : 'totp'));
    setFieldErrors((current) => ({
      current_password: current.current_password,
      confirmation: current.confirmation,
    }));
    setFormError(null);
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isSubmitting) {
      return;
    }

    const nextErrors: ReauthFieldErrors = {};
    const passwordError = validateExistingPassword(currentPassword, 'Podaj aktualne hasło.');

    if (passwordError) {
      nextErrors.current_password = passwordError;
    }

    if (method === 'totp') {
      const codeError = validateTotpCode(totpCode);
      if (codeError) {
        nextErrors.code = codeError;
      }
    } else {
      const recoveryError = validateRecoveryCode(recoveryCode);
      if (recoveryError) {
        nextErrors.recovery_code = recoveryError;
      }
    }

    if (confirmationCheckbox && !isConfirmed) {
      nextErrors.confirmation = confirmationCheckbox.requiredError;
    }

    if (Object.keys(nextErrors).length > 0) {
      setFieldErrors(nextErrors);
      setFormError('Popraw błędy w zaznaczonych polach formularza.');
      return;
    }

    const startEpoch = sessionEpochRef.current;

    setFieldErrors({});
    setFormError(null);
    setIsSubmitting(true);

    try {
      const payload: TwoFactorReauthRequest =
        method === 'totp'
          ? { current_password: currentPassword, code: totpCode }
          : { current_password: currentPassword, recovery_code: recoveryCode.trim() };

      const result = await onSubmitRequest(payload);

      if (!isMountedRef.current || sessionEpochRef.current !== startEpoch) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind === 'request_aborted') {
          return;
        }

        if (result.error.kind === 'api_error' && result.error.code === 'two_factor_not_enabled') {
          onTwoFactorNotEnabled?.();
        }

        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (Object.keys(backendFieldErrors).length > 0) {
          setFieldErrors({
            current_password: backendFieldErrors.current_password,
            code: backendFieldErrors.code,
            recovery_code: backendFieldErrors.recovery_code,
          });
        }

        setFormError(getApiErrorMessage(result.error, { credentialsContext: 'current_password' }));
        return;
      }

      setCurrentPassword('');
      setTotpCode('');
      setRecoveryCode('');
      setIsConfirmed(false);
      onSuccess(result.data, startEpoch);
    } finally {
      if (isMountedRef.current && sessionEpochRef.current === startEpoch) {
        setIsSubmitting(false);
      }
    }
  }

  return (
    <form className="auth-form" noValidate onSubmit={(event) => void handleSubmit(event)}>
      {formError && <Alert variant="error">{formError}</Alert>}

      <FormField label="Aktualne hasło" error={fieldErrors.current_password} required>
        {({ id, describedBy, invalid, required }) => (
          <Input
            id={id}
            type="password"
            autoComplete="current-password"
            value={currentPassword}
            disabled={isSubmitting}
            invalid={invalid}
            required={required}
            aria-describedby={describedBy}
            onChange={(event) => {
              setCurrentPassword(event.target.value);
              clearFieldError('current_password');
            }}
          />
        )}
      </FormField>

      {method === 'totp' ? (
        <FormField
          label="Kod z aplikacji (6 cyfr)"
          hint="Wpisz aktualny 6-cyfrowy kod TOTP."
          error={fieldErrors.code}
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
              disabled={isSubmitting}
              invalid={invalid}
              required={required}
              aria-describedby={describedBy}
              placeholder="000000"
              onChange={(event) => {
                setTotpCode(event.target.value);
                clearFieldError('code');
              }}
            />
          )}
        </FormField>
      ) : (
        <FormField
          label="Kod odzyskiwania"
          hint="Użyty kod odzyskiwania zostanie trwale wykorzystany."
          error={fieldErrors.recovery_code}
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
              disabled={isSubmitting}
              invalid={invalid}
              required={required}
              aria-describedby={describedBy}
              placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXXX"
              onChange={(event) => {
                setRecoveryCode(event.target.value);
                clearFieldError('recovery_code');
              }}
            />
          )}
        </FormField>
      )}

      {confirmationCheckbox && (
        <Checkbox
          label={confirmationCheckbox.label}
          description={confirmationCheckbox.description}
          checked={isConfirmed}
          disabled={isSubmitting}
          error={fieldErrors.confirmation}
          onChange={(event) => {
            setIsConfirmed(event.target.checked);
            if (event.target.checked) {
              clearFieldError('confirmation');
            }
          }}
        />
      )}

      <div className="security-actions">
        <Button type="submit" variant={submitVariant} loading={isSubmitting}>
          {submitLabel}
        </Button>
        <Button type="button" variant="ghost" disabled={isSubmitting} onClick={handleToggleMethod}>
          {method === 'totp' ? 'Użyj kodu odzyskiwania' : 'Użyj 6-cyfrowego kodu z aplikacji'}
        </Button>
      </div>
    </form>
  );
}
