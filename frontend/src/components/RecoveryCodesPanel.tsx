import { useEffect, useRef, useState } from 'react';
import { Alert, Button, Card, Checkbox } from './ui';

export interface RecoveryCodesPanelProps {
  codes: readonly string[];
  title: string;
  description: string;
  requireRelogin: boolean;
  onAcknowledge: () => void;
}

export function RecoveryCodesPanel({
  codes,
  title,
  description,
  requireRelogin,
  onAcknowledge,
}: RecoveryCodesPanelProps) {
  const [hasConfirmedSave, setHasConfirmedSave] = useState(false);
  const [confirmError, setConfirmError] = useState<string | undefined>(undefined);
  const [copyFeedback, setCopyFeedback] = useState<{
    kind: 'success' | 'error';
    text: string;
  } | null>(null);
  const isMountedRef = useRef(true);

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  async function handleCopyCodes() {
    const formatted = codes.join('\n');

    if (typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
      setCopyFeedback({
        kind: 'error',
        text: 'Przeglądarka nie udostępnia automatycznego kopiowania. Zaznacz i skopiuj kody ręcznie.',
      });
      return;
    }

    try {
      await navigator.clipboard.writeText(formatted);
      if (!isMountedRef.current) {
        return;
      }
      setCopyFeedback({
        kind: 'success',
        text: 'Wszystkie kody odzyskiwania zostały skopiowane do schowka.',
      });
    } catch {
      if (!isMountedRef.current) {
        return;
      }
      setCopyFeedback({
        kind: 'error',
        text: 'Nie udało się skopiować kodów do schowka. Zapisz je ręcznie.',
      });
    }
  }

  function handleContinue() {
    if (!hasConfirmedSave) {
      setConfirmError('Potwierdź zapisanie kodów odzyskiwania przed kontynuowaniem.');
      return;
    }

    setConfirmError(undefined);
    onAcknowledge();
  }

  return (
    <Card title={title} description={description} headingLevel={2} padding="lg">
      <Alert variant="warning" title="Zapisz kody teraz — są wyświetlane jednorazowo">
        Każdy z poniższych 10 kodów można wykorzystać tylko raz jako awaryjny drugi składnik
        logowania. Ze względów bezpieczeństwa aplikacja nie umożliwia ich ponownego podejrzenia po
        opuszczeniu tego ekranu. Przechowuj je w bezpiecznym miejscu (np. w menedżerze haseł).
      </Alert>

      {requireRelogin && (
        <Alert variant="info" title="Wymagane ponowne logowanie">
          Aktywacja uwierzytelniania dwuskładnikowego unieważniła wszystkie aktywne sesje. Po
          zapisaniu kodów przejdziesz do ekranu logowania.
        </Alert>
      )}

      <ol className="recovery-codes-grid" aria-label="Jednorazowe kody odzyskiwania">
        {codes.map((code) => (
          <li key={code} className="recovery-codes-grid__item">
            <code>{code}</code>
          </li>
        ))}
      </ol>

      <div className="security-actions">
        <Button type="button" variant="secondary" onClick={() => void handleCopyCodes()}>
          Kopiuj wszystkie kody
        </Button>
      </div>

      {copyFeedback && (
        <Alert variant={copyFeedback.kind === 'success' ? 'success' : 'error'}>
          {copyFeedback.text}
        </Alert>
      )}

      <Checkbox
        label="Zapisałem wszystkie 10 kodów odzyskiwania w bezpiecznym miejscu"
        description="Rozumiem, że po zamknięciu tego ekranu nie będzie można ich ponownie wyświetlić."
        checked={hasConfirmedSave}
        error={confirmError}
        onChange={(event) => {
          setHasConfirmedSave(event.target.checked);
          if (event.target.checked) {
            setConfirmError(undefined);
          }
        }}
      />

      <div className="security-actions">
        <Button type="button" variant="primary" onClick={handleContinue}>
          {requireRelogin ? 'Przejdź do ponownego logowania' : 'Zamknij listę kodów'}
        </Button>
      </div>
    </Card>
  );
}
