import { describe, expect, it } from 'vitest';
import type { ApiClientError } from '../types/api';
import {
  buildRedirectTarget,
  getApiErrorMessage,
  mapFieldValidationErrors,
  parseResetPasswordHash,
  sanitizeInternalRedirect,
  validateEmail,
  validateExistingPassword,
  validateName,
  validateNewPassword,
  validatePasswordConfirmation,
  validateRecoveryCode,
  validateTotpCode,
} from './index';

describe('sanitizeInternalRedirect and buildRedirectTarget', () => {
  it('allows internal paths with query strings and hashes', () => {
    expect(sanitizeInternalRedirect('/security/2fa')).toBe('/security/2fa');
    expect(sanitizeInternalRedirect('/admin?tab=overview#top')).toBe('/admin?tab=overview#top');
    expect(buildRedirectTarget({ pathname: '/security/2fa', search: '?step=1' })).toBe(
      '/security/2fa?step=1',
    );
  });

  it('rejects external URLs, protocol-relative paths, backslashes and guest-only loops', () => {
    expect(sanitizeInternalRedirect('https://evil.example/phish')).toBe('/');
    expect(sanitizeInternalRedirect('//evil.example/phish')).toBe('/');
    expect(sanitizeInternalRedirect('/\\evil.example')).toBe('/');
    expect(sanitizeInternalRedirect('javascript:alert(1)')).toBe('/');
    expect(sanitizeInternalRedirect('/login')).toBe('/');
    expect(sanitizeInternalRedirect('/login/2fa')).toBe('/');
    expect(sanitizeInternalRedirect('/register')).toBe('/');
    expect(sanitizeInternalRedirect('/reset-password#token=abc')).toBe('/');
    expect(sanitizeInternalRedirect('/ok\r\nSet-Cookie: a=b')).toBe('/');
    expect(sanitizeInternalRedirect(undefined)).toBe('/');
  });
});

describe('auth form validation helpers', () => {
  it('validates names, ASCII emails and passwords without trimming passwords', () => {
    expect(validateName('   ')).toBeDefined();
    expect(validateName('Jan Kowalski')).toBeUndefined();

    expect(validateEmail('jan@example.com')).toBeUndefined();
    expect(validateEmail('  JAN@EXAMPLE.COM  ')).toBeUndefined();
    expect(validateEmail('zły@example.com')).toBeDefined();
    expect(validateEmail('not-an-email')).toBeDefined();

    // New password: 15..128 chars, whitespace-only rejected, leading/trailing spaces preserved
    expect(validateNewPassword('short-14-chars')).toBeDefined();
    expect(validateNewPassword('               ')).toBeDefined();
    expect(validateNewPassword('  valid password  ')).toBeUndefined();
    expect(validateNewPassword('a'.repeat(129))).toBeDefined();

    // Confirmation checks exact equality without trimming
    expect(validatePasswordConfirmation('  valid password  ', 'valid password')).toBeDefined();
    expect(
      validatePasswordConfirmation('  valid password  ', '  valid password  '),
    ).toBeUndefined();

    // Login password allows < 15 chars, rejects empty and > 128 chars
    expect(validateExistingPassword('short')).toBeUndefined();
    expect(validateExistingPassword('')).toBeDefined();
    expect(validateExistingPassword('a'.repeat(129))).toBeDefined();
  });

  it('validates 6-digit TOTP codes, recovery codes and reset password URL hashes', () => {
    expect(validateTotpCode('012345')).toBeUndefined();
    expect(validateTotpCode('12345')).toBeDefined();
    expect(validateTotpCode('12345a')).toBeDefined();

    expect(validateRecoveryCode('AAAAA-BBBBB-CCCCC-DDDDD-EEEEEE')).toBeUndefined();
    expect(validateRecoveryCode('   ')).toBeDefined();
    expect(validateRecoveryCode('A'.repeat(65))).toBeDefined();

    const validHash = `#token=${'a'.repeat(64)}&email=Jan%40Example.com`;
    expect(parseResetPasswordHash(validHash)).toEqual({
      ok: true,
      token: 'a'.repeat(64),
      email: 'jan@example.com',
    });

    expect(parseResetPasswordHash('')).toEqual({ ok: false, reason: 'missing' });
    expect(parseResetPasswordHash('#token=short&email=jan@example.com')).toEqual({
      ok: false,
      reason: 'invalid',
    });
  });
});

describe('API error localization', () => {
  it('localizes error codes, Retry-After delays and field details into Polish', () => {
    const rateLimitError: ApiClientError = {
      kind: 'api_error',
      status: 429,
      code: 'too_many_requests',
      message: 'Too many requests.',
      retryAfterSeconds: 75,
    };
    expect(getApiErrorMessage(rateLimitError)).toContain('1 min 15 s');

    const validationError: ApiClientError = {
      kind: 'api_error',
      status: 422,
      code: 'validation_failed',
      message: 'Validation failed.',
      details: {
        email: ['The provided email address cannot be used.'],
        password: ['The password field must be at least 15 characters.'],
      },
    };
    expect(mapFieldValidationErrors(validationError)).toEqual({
      email: 'Podany adres e-mail nie może zostać użyty.',
      password: 'Hasło musi mieć co najmniej 15 znaków.',
    });

    const currentPasswordError: ApiClientError = {
      kind: 'api_error',
      status: 401,
      code: 'invalid_credentials',
      message: 'Invalid credentials.',
    };
    expect(
      getApiErrorMessage(currentPasswordError, { credentialsContext: 'current_password' }),
    ).toBe('Podane aktualne hasło jest nieprawidłowe.');

    const webLocksUnavailable: ApiClientError = {
      kind: 'auth_coordination_error',
      code: 'web_locks_unavailable',
      message: 'Web Locks unavailable.',
    };
    const unavailableMessage = getApiErrorMessage(webLocksUnavailable);
    expect(unavailableMessage).toContain('Web Locks API');
    expect(unavailableMessage).not.toContain('ponowne użycie');

    const webLocksFailed: ApiClientError = {
      kind: 'auth_coordination_error',
      code: 'web_locks_failed',
      message: 'Lock failed.',
    };
    expect(getApiErrorMessage(webLocksFailed)).toContain('skoordynować');
  });
});
