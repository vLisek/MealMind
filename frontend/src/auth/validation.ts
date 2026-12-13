export const MAX_NAME_LENGTH = 255;
export const MAX_EMAIL_LENGTH = 255;
export const MIN_NEW_PASSWORD_LENGTH = 15;
export const MAX_PASSWORD_LENGTH = 128;
export const MAX_RECOVERY_CODE_LENGTH = 64;

const ASCII_PRINTABLE_EMAIL_PATTERN = /^[\x21-\x7E]+$/;
const BASIC_EMAIL_SHAPE_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const TOTP_CODE_PATTERN = /^[0-9]{6}$/;
const RESET_TOKEN_PATTERN = /^[0-9a-f]{64}$/;

export function normalizeEmailInput(email: string): string {
  return email.trim().toLowerCase();
}

export function validateName(name: string): string | undefined {
  const trimmed = name.trim();

  if (trimmed.length === 0) {
    return 'Podaj imię lub nazwę użytkownika.';
  }

  if (trimmed.length > MAX_NAME_LENGTH) {
    return `Nazwa może mieć maksymalnie ${MAX_NAME_LENGTH} znaków.`;
  }

  return undefined;
}

export function validateEmail(email: string): string | undefined {
  const normalized = normalizeEmailInput(email);

  if (normalized.length === 0) {
    return 'Podaj adres e-mail.';
  }

  if (normalized.length > MAX_EMAIL_LENGTH) {
    return `Adres e-mail może mieć maksymalnie ${MAX_EMAIL_LENGTH} znaków.`;
  }

  if (
    !ASCII_PRINTABLE_EMAIL_PATTERN.test(normalized) ||
    !BASIC_EMAIL_SHAPE_PATTERN.test(normalized)
  ) {
    return 'Podaj poprawny adres e-mail (znaki ASCII, np. jan@example.com).';
  }

  return undefined;
}

/**
 * Validates new passwords (registration and password reset).
 * Intentionally does NOT trim or normalize passwords.
 */
export function validateNewPassword(password: string): string | undefined {
  if (password.length === 0) {
    return 'Podaj nowe hasło.';
  }

  if (password.trim().length === 0) {
    return 'Hasło nie może składać się wyłącznie z białych znaków.';
  }

  if (password.length < MIN_NEW_PASSWORD_LENGTH) {
    return `Hasło musi mieć co najmniej ${MIN_NEW_PASSWORD_LENGTH} znaków.`;
  }

  if (password.length > MAX_PASSWORD_LENGTH) {
    return `Hasło może mieć maksymalnie ${MAX_PASSWORD_LENGTH} znaków.`;
  }

  return undefined;
}

/**
 * Validates password confirmation without trimming either value.
 */
export function validatePasswordConfirmation(
  password: string,
  confirmation: string,
): string | undefined {
  if (confirmation.length === 0) {
    return 'Potwierdź nowe hasło.';
  }

  if (password !== confirmation) {
    return 'Hasła muszą być identyczne.';
  }

  return undefined;
}

/**
 * Validates login / current password.
 * Minimum 15-character rule applies only to new passwords, not existing logins.
 */
export function validateExistingPassword(
  password: string,
  fieldLabel = 'Podaj hasło.',
): string | undefined {
  if (password.length === 0) {
    return fieldLabel;
  }

  if (password.length > MAX_PASSWORD_LENGTH) {
    return `Hasło może mieć maksymalnie ${MAX_PASSWORD_LENGTH} znaków.`;
  }

  return undefined;
}

export function validateTotpCode(code: string): string | undefined {
  if (code.length === 0) {
    return 'Podaj 6-cyfrowy kod z aplikacji uwierzytelniającej.';
  }

  if (!TOTP_CODE_PATTERN.test(code)) {
    return 'Kod TOTP musi składać się dokładnie z 6 cyfr.';
  }

  return undefined;
}

export function validateRecoveryCode(recoveryCode: string): string | undefined {
  if (recoveryCode.trim().length === 0) {
    return 'Podaj kod odzyskiwania.';
  }

  if (recoveryCode.length > MAX_RECOVERY_CODE_LENGTH) {
    return `Kod odzyskiwania może mieć maksymalnie ${MAX_RECOVERY_CODE_LENGTH} znaków.`;
  }

  return undefined;
}

export function isValidResetTokenFormat(token: string): boolean {
  return RESET_TOKEN_PATTERN.test(token);
}

export type ParsedResetHashResult =
  { ok: true; token: string; email: string } | { ok: false; reason: 'missing' | 'invalid' };

/**
 * Parses `/reset-password#token=...&email=...` from `window.location.hash`.
 */
export function parseResetPasswordHash(hash: string): ParsedResetHashResult {
  const raw = hash.startsWith('#') ? hash.slice(1) : hash;

  if (raw.trim().length === 0) {
    return { ok: false, reason: 'missing' };
  }

  const params = new URLSearchParams(raw);
  const token = params.get('token') ?? '';
  const email = params.get('email') ?? '';

  if (token.length === 0 || email.length === 0) {
    return { ok: false, reason: 'missing' };
  }

  if (!isValidResetTokenFormat(token) || validateEmail(email) !== undefined) {
    return { ok: false, reason: 'invalid' };
  }

  return { ok: true, token, email: normalizeEmailInput(email) };
}
