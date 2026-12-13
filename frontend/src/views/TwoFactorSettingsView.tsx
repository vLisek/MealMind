import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { QRCodeSVG } from 'qrcode.react';
import {
  formatRetryAfterDuration,
  getApiErrorMessage,
  mapFieldValidationErrors,
  useAuth,
  validateExistingPassword,
  validateTotpCode,
} from '../auth';
import { RecoveryCodesPanel } from '../components/RecoveryCodesPanel';
import { TwoFactorReauthForm } from '../components/TwoFactorReauthForm';
import { Alert, Button, Card, FormField, Input } from '../components/ui';
import {
  confirmTwoFactor,
  disableTwoFactor,
  regenerateRecoveryCodes,
  setupTwoFactor,
} from '../services/apiClient';
import type { TwoFactorSetupPayload } from '../types/api';

interface ActiveRecoveryCodesState {
  codes: string[];
  requireRelogin: boolean;
}

function formatSecretGroups(secret: string): string {
  return secret.replace(/(.{4})/g, '$1 ').trim();
}

function TwoFactorSettingsPanel() {
  const auth = useAuth();
  const navigate = useNavigate();

  const [setupPassword, setSetupPassword] = useState('');
  const [setupPasswordError, setSetupPasswordError] = useState<string | undefined>(undefined);
  const [setupFormError, setSetupFormError] = useState<string | null>(null);
  const [isStartingSetup, setIsStartingSetup] = useState(false);

  const [setupData, setSetupData] = useState<TwoFactorSetupPayload | null>(null);
  const [secretCopyFeedback, setSecretCopyFeedback] = useState<{
    kind: 'success' | 'error';
    text: string;
  } | null>(null);
  const [now, setNow] = useState(() => Date.now());

  const [confirmCode, setConfirmCode] = useState('');
  const [confirmCodeError, setConfirmCodeError] = useState<string | undefined>(undefined);
  const [confirmFormError, setConfirmFormError] = useState<string | null>(null);
  const [isConfirming, setIsConfirming] = useState(false);

  const [recoveryState, setRecoveryState] = useState<ActiveRecoveryCodesState | null>(null);

  const isMountedRef = useRef(true);
  const sessionEpochRef = useRef(auth.sessionEpoch);
  const pendingReloginEpochRef = useRef<number | null>(null);
  const clearLocalSessionRef = useRef(auth.clearLocalSession);

  useEffect(() => {
    sessionEpochRef.current = auth.sessionEpoch;
  }, [auth.sessionEpoch]);

  useEffect(() => {
    clearLocalSessionRef.current = auth.clearLocalSession;
  }, [auth.clearLocalSession]);

  // If the user leaves the view after 2FA activation without clicking the acknowledge button,
  // clear ONLY the suspended session epoch so a newly established session in another tab
  // is never accidentally logged out during cleanup.
  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
      if (pendingReloginEpochRef.current !== null) {
        const expectedSuspendedEpoch = pendingReloginEpochRef.current;
        pendingReloginEpochRef.current = null;
        clearLocalSessionRef.current(
          {
            kind: 'info',
            message:
              'Uwierzytelnianie dwuskładnikowe zostało włączone. Zaloguj się ponownie, używając aplikacji uwierzytelniającej.',
          },
          expectedSuspendedEpoch,
        );
      }
    };
  }, []);

  const setupExpiresAtMs = setupData ? Date.parse(setupData.expires_at) : null;
  const setupRemainingSeconds =
    setupExpiresAtMs !== null && !Number.isNaN(setupExpiresAtMs)
      ? Math.max(0, Math.ceil((setupExpiresAtMs - now) / 1000))
      : null;
  const isSetupLocallyExpired = setupRemainingSeconds !== null && setupRemainingSeconds === 0;

  useEffect(() => {
    if (!setupData) {
      return;
    }

    const intervalId = setInterval(() => {
      setNow(Date.now());
    }, 1000);

    return () => {
      clearInterval(intervalId);
    };
  }, [setupData]);

  const isTwoFactorEnabled = auth.user?.two_factor_enabled ?? false;

  async function handleStartSetup(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isStartingSetup) {
      return;
    }

    const passwordError = validateExistingPassword(setupPassword, 'Podaj aktualne hasło.');
    if (passwordError) {
      setSetupPasswordError(passwordError);
      setSetupFormError('Popraw błąd w polu aktualnego hasła.');
      return;
    }

    const startEpoch = sessionEpochRef.current;

    setSetupPasswordError(undefined);
    setSetupFormError(null);
    setSecretCopyFeedback(null);
    setIsStartingSetup(true);

    try {
      const result = await setupTwoFactor({ current_password: setupPassword });

      if (!isMountedRef.current || sessionEpochRef.current !== startEpoch) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind === 'request_aborted') {
          return;
        }

        if (
          result.error.kind === 'api_error' &&
          result.error.code === 'two_factor_already_enabled'
        ) {
          void auth.refreshUser();
        }

        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (backendFieldErrors.current_password) {
          setSetupPasswordError(backendFieldErrors.current_password);
        }

        setSetupFormError(
          getApiErrorMessage(result.error, { credentialsContext: 'current_password' }),
        );
        return;
      }

      setSetupPassword('');
      setConfirmCode('');
      setConfirmCodeError(undefined);
      setConfirmFormError(null);
      setNow(Date.now());
      setSetupData(result.data);
    } finally {
      if (isMountedRef.current && sessionEpochRef.current === startEpoch) {
        setIsStartingSetup(false);
      }
    }
  }

  async function handleCopySecret() {
    if (!setupData) {
      return;
    }

    const startEpoch = sessionEpochRef.current;

    if (typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
      setSecretCopyFeedback({
        kind: 'error',
        text: 'Przeglądarka nie udostępnia automatycznego kopiowania. Skopiuj sekret ręcznie.',
      });
      return;
    }

    try {
      await navigator.clipboard.writeText(setupData.secret);
      if (!isMountedRef.current || sessionEpochRef.current !== startEpoch) {
        return;
      }
      setSecretCopyFeedback({
        kind: 'success',
        text: 'Sekret TOTP został skopiowany do schowka.',
      });
    } catch {
      if (!isMountedRef.current || sessionEpochRef.current !== startEpoch) {
        return;
      }
      setSecretCopyFeedback({
        kind: 'error',
        text: 'Nie udało się skopiować sekretu do schowka. Skopiuj go ręcznie.',
      });
    }
  }

  async function handleConfirmSetup(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (isConfirming || !setupData) {
      return;
    }

    const codeError = validateTotpCode(confirmCode);
    if (codeError) {
      setConfirmCodeError(codeError);
      setConfirmFormError('Popraw błąd w polu kodu TOTP.');
      return;
    }

    const startEpoch = sessionEpochRef.current;

    setConfirmCodeError(undefined);
    setConfirmFormError(null);
    setIsConfirming(true);

    try {
      const result = await confirmTwoFactor({ code: confirmCode });

      if (!isMountedRef.current || sessionEpochRef.current !== startEpoch) {
        return;
      }

      if (!result.ok) {
        if (result.error.kind === 'request_aborted') {
          return;
        }

        if (result.error.kind === 'api_error' && result.error.code === 'two_factor_setup_expired') {
          setSetupData(null);
          setConfirmCode('');
          setSetupFormError(getApiErrorMessage(result.error));
          return;
        }

        if (
          result.error.kind === 'api_error' &&
          result.error.code === 'two_factor_already_enabled'
        ) {
          setSetupData(null);
          void auth.refreshUser();
          return;
        }

        const backendFieldErrors = mapFieldValidationErrors(result.error);
        if (backendFieldErrors.code) {
          setConfirmCodeError(backendFieldErrors.code);
        }

        setConfirmFormError(getApiErrorMessage(result.error));
        return;
      }

      // Backend has enabled 2FA and revoked all sessions (including the current one).
      // Suspend session refresh while preserving this panel key via `suspendedFromEpoch`
      // so the user can safely copy all 10 one-time recovery codes before re-authenticating.
      const suspendedEpoch = auth.suspendSessionForPostAction(startEpoch);
      if (suspendedEpoch === null) {
        return;
      }

      pendingReloginEpochRef.current = suspendedEpoch;
      setSetupData(null);
      setConfirmCode('');
      setRecoveryState({
        codes: result.data.recovery_codes,
        requireRelogin: true,
      });
    } finally {
      if (isMountedRef.current) {
        setIsConfirming(false);
      }
    }
  }

  function handleAcknowledgeRecoveryCodes() {
    if (!recoveryState) {
      return;
    }

    const shouldRelogin = recoveryState.requireRelogin;
    const expectedEpoch = pendingReloginEpochRef.current ?? sessionEpochRef.current;
    const targetEmail = auth.user?.email ?? '';

    setRecoveryState(null);

    if (shouldRelogin) {
      pendingReloginEpochRef.current = null;
      auth.clearLocalSession(
        {
          kind: 'success',
          email: targetEmail,
          message:
            'Uwierzytelnianie dwuskładnikowe (TOTP) zostało włączone. Zaloguj się ponownie, używając aplikacji uwierzytelniającej (poczekaj na kolejny 30-sekundowy kod).',
        },
        expectedEpoch,
      );
      navigate('/login', { replace: true });
    }
  }

  function handleDisableSuccess(_data: unknown, completedEpoch: number) {
    if (!isMountedRef.current || sessionEpochRef.current !== completedEpoch) {
      return;
    }

    const targetEmail = auth.user?.email ?? '';
    setRecoveryState(null);
    auth.clearLocalSession(
      {
        kind: 'success',
        email: targetEmail,
        message:
          'Uwierzytelnianie dwuskładnikowe zostało wyłączone, a wszystkie aktywne sesje unieważniono. Zaloguj się ponownie.',
      },
      completedEpoch,
    );
    navigate('/login', { replace: true });
  }

  return (
    <div className="security-view">
      <Card
        title="Uwierzytelnianie dwuskładnikowe (TOTP)"
        headingLevel={1}
        padding="lg"
        description="Zabezpiecz konto dodatkowym kodem jednorazowym generowanym przez aplikację uwierzytelniającą (np. Aegis, 1Password, Google Authenticator)."
      >
        <div className="security-status">
          <span className="security-status__label">Aktualny status:</span>
          <span
            className={[
              'security-status__badge',
              isTwoFactorEnabled || recoveryState?.requireRelogin
                ? 'security-status__badge--enabled'
                : 'security-status__badge--disabled',
            ].join(' ')}
          >
            {isTwoFactorEnabled || recoveryState?.requireRelogin ? 'Aktywne' : 'Nieaktywne'}
          </span>
        </div>
      </Card>

      {recoveryState ? (
        <RecoveryCodesPanel
          codes={recoveryState.codes}
          title={
            recoveryState.requireRelogin
              ? 'TOTP zostało aktywowane — zapisz kody odzyskiwania'
              : 'Nowe kody odzyskiwania'
          }
          description={
            recoveryState.requireRelogin
              ? 'Zapisz poniższe kody przed przejściem do ponownego logowania.'
              : 'Poprzedni zestaw kodów odzyskiwania przestał działać. Twoja bieżąca sesja pozostaje aktywna.'
          }
          requireRelogin={recoveryState.requireRelogin}
          onAcknowledge={handleAcknowledgeRecoveryCodes}
        />
      ) : isTwoFactorEnabled ? (
        <div className="security-view__grid">
          <Card
            title="Ponowne wygenerowanie kodów odzyskiwania"
            description="Wygeneruj nowy zestaw 10 jednorazowych kodów. Poprzednie kody zostaną unieważnione, a bieżąca sesja pozostanie aktywna."
            headingLevel={2}
          >
            <TwoFactorReauthForm
              submitLabel="Wygeneruj nowe kody"
              submitVariant="primary"
              onSubmitRequest={(payload) => regenerateRecoveryCodes(payload)}
              onSuccess={(data, completedEpoch) => {
                if (isMountedRef.current && sessionEpochRef.current === completedEpoch) {
                  setRecoveryState({ codes: data.recovery_codes, requireRelogin: false });
                }
              }}
              onTwoFactorNotEnabled={() => void auth.refreshUser()}
            />
          </Card>

          <Card
            title="Wyłączenie uwierzytelniania dwuskładnikowego"
            description="Usunięcie konfiguracji TOTP i kodów odzyskiwania. Operacja unieważni wszystkie aktywne sesje na koncie."
            headingLevel={2}
          >
            <Alert variant="warning">
              Wyłączenie TOTP obniży poziom ochrony konta i wyloguje wszystkie urządzenia.
            </Alert>
            <TwoFactorReauthForm
              submitLabel="Wyłącz TOTP"
              submitVariant="danger"
              confirmationCheckbox={{
                label: 'Potwierdzam wyłączenie uwierzytelniania dwuskładnikowego',
                description:
                  'Wszystkie zapisane kody odzyskiwania zostaną usunięte, a aktywne sesje unieważnione.',
                requiredError: 'Zaznacz potwierdzenie, aby wyłączyć TOTP.',
              }}
              onSubmitRequest={(payload) => disableTwoFactor(payload)}
              onSuccess={handleDisableSuccess}
              onTwoFactorNotEnabled={() => void auth.refreshUser()}
            />
          </Card>
        </div>
      ) : setupData ? (
        <Card
          title="Krok 2: Zeskanuj kod QR i potwierdź aktywację"
          description="Kod QR został wygenerowany lokalnie w przeglądarce — sekret nie jest przesyłany do żadnych zewnętrznych usług."
          headingLevel={2}
          padding="lg"
        >
          {isSetupLocallyExpired ? (
            <Alert variant="warning" title="Konfiguracja wygasła">
              Czas na potwierdzenie konfiguracji (10 minut) upłynął. Anuluj ten krok i wygeneruj
              nowy sekret.
            </Alert>
          ) : (
            setupRemainingSeconds !== null && (
              <p className="auth-meta">
                Konfiguracja oczekująca na potwierdzenie wygasa za{' '}
                <strong>{formatRetryAfterDuration(setupRemainingSeconds)}</strong>.
              </p>
            )
          )}

          <div className="security-setup-layout">
            <div className="qr-box">
              <QRCodeSVG
                value={setupData.otpauth_uri}
                size={200}
                level="M"
                bgColor="#ffffff"
                fgColor="#111814"
                marginSize={2}
                title="Kod QR do konfiguracji aplikacji uwierzytelniającej"
              />
            </div>

            <div className="security-setup-details">
              <p className="security-setup-details__heading">Konfiguracja ręczna (sekret Base32)</p>
              <p className="auth-meta">
                Jeśli nie możesz zeskanować kodu QR, wpisz poniższy klucz w aplikacji
                uwierzytelniającej (SHA1, 6 cyfr, 30 s):
              </p>
              <div className="secret-box">
                <code className="secret-box__code" data-testid="totp-secret">
                  {formatSecretGroups(setupData.secret)}
                </code>
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  onClick={() => void handleCopySecret()}
                >
                  Kopiuj sekret
                </Button>
              </div>
              {secretCopyFeedback && (
                <Alert variant={secretCopyFeedback.kind === 'success' ? 'success' : 'error'}>
                  {secretCopyFeedback.text}
                </Alert>
              )}
            </div>
          </div>

          {confirmFormError && <Alert variant="error">{confirmFormError}</Alert>}

          <form
            className="auth-form"
            noValidate
            onSubmit={(event) => void handleConfirmSetup(event)}
          >
            <FormField
              label="Kod potwierdzający z aplikacji (6 cyfr)"
              hint="Po potwierdzeniu otrzymasz 10 kodów odzyskiwania, a wszystkie sesje zostaną unieważnione."
              error={confirmCodeError}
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
                  value={confirmCode}
                  disabled={isConfirming || isSetupLocallyExpired}
                  invalid={invalid}
                  required={required}
                  aria-describedby={describedBy}
                  placeholder="000000"
                  onChange={(event) => {
                    setConfirmCode(event.target.value);
                    setConfirmCodeError(undefined);
                  }}
                />
              )}
            </FormField>

            <div className="security-actions">
              <Button
                type="submit"
                variant="primary"
                loading={isConfirming}
                disabled={isSetupLocallyExpired}
              >
                Aktywuj TOTP
              </Button>
              <Button
                type="button"
                variant="secondary"
                disabled={isConfirming}
                onClick={() => {
                  setSetupData(null);
                  setConfirmCode('');
                  setConfirmCodeError(undefined);
                  setConfirmFormError(null);
                  setSecretCopyFeedback(null);
                }}
              >
                Anuluj konfigurację
              </Button>
            </div>
          </form>
        </Card>
      ) : (
        <Card
          title="Krok 1: Rozpocznij konfigurację TOTP"
          description="Potwierdź aktualne hasło, aby wygenerować nowy sekret i lokalny kod QR do aplikacji uwierzytelniającej."
          headingLevel={2}
          padding="lg"
        >
          {setupFormError && <Alert variant="error">{setupFormError}</Alert>}

          <form className="auth-form" noValidate onSubmit={(event) => void handleStartSetup(event)}>
            <FormField label="Aktualne hasło" error={setupPasswordError} required>
              {({ id, describedBy, invalid, required }) => (
                <Input
                  id={id}
                  type="password"
                  autoComplete="current-password"
                  value={setupPassword}
                  disabled={isStartingSetup}
                  invalid={invalid}
                  required={required}
                  aria-describedby={describedBy}
                  onChange={(event) => {
                    setSetupPassword(event.target.value);
                    setSetupPasswordError(undefined);
                  }}
                />
              )}
            </FormField>

            <div className="security-actions">
              <Button type="submit" variant="primary" loading={isStartingSetup}>
                Rozpocznij konfigurację TOTP
              </Button>
            </div>
          </form>
        </Card>
      )}
    </div>
  );
}

export function TwoFactorSettingsView() {
  const auth = useAuth();
  const panelSessionKey = auth.suspendedFromEpoch ?? auth.sessionEpoch;

  return <TwoFactorSettingsPanel key={`totp-session-${panelSessionKey}`} />;
}
