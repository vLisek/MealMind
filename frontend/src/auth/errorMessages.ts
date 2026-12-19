import type { ApiClientError } from '../types/api';

export interface ErrorMessageOptions {
  /** Overrides generic `invalid_credentials` message when re-authenticating with current password. */
  credentialsContext?: 'login' | 'current_password';
}

export function formatRetryAfterDuration(seconds: number): string {
  const safeSeconds = Math.max(1, Math.ceil(seconds));

  if (safeSeconds < 60) {
    return `${safeSeconds} s`;
  }

  const minutes = Math.floor(safeSeconds / 60);
  const remainingSeconds = safeSeconds % 60;

  if (remainingSeconds === 0) {
    return `${minutes} min`;
  }

  return `${minutes} min ${remainingSeconds} s`;
}

export function formatRateLimitMessage(retryAfterSeconds?: number): string {
  if (typeof retryAfterSeconds === 'number' && retryAfterSeconds > 0) {
    return `Przekroczono limit żądań. Spróbuj ponownie za ${formatRetryAfterDuration(retryAfterSeconds)}.`;
  }

  return 'Przekroczono limit żądań. Odczekaj chwilę i spróbuj ponownie.';
}

/**
 * Translates an `ApiClientError` into a user-facing Polish message based on
 * `error.kind`, `error.code` and HTTP status — never exposing raw backend strings.
 */
export function getApiErrorMessage(
  error: ApiClientError,
  options: ErrorMessageOptions = {},
): string {
  switch (error.kind) {
    case 'network_error':
      return 'Nie udało się połączyć z serwerem. Sprawdź połączenie sieciowe i spróbuj ponownie.';
    case 'request_timeout':
      return 'Przekroczono czas oczekiwania na odpowiedź serwera. Spróbuj ponownie.';
    case 'invalid_response':
      return 'Otrzymano nieprawidłową odpowiedź serwera. Spróbuj ponownie za chwilę.';
    case 'request_aborted':
      return 'Żądanie zostało przerwane.';
    case 'auth_coordination_error':
      if (error.code === 'web_locks_unavailable') {
        return 'Przeglądarka nie obsługuje Web Locks API wymaganego do bezpiecznej koordynacji odnawiania sesji między kartami. Przywracanie sesji po odświeżeniu strony i automatyczne odnawianie tokena są niedostępne — zaloguj się ponownie lub użyj wspieranej przeglądarki.';
      }
      return 'Nie udało się skoordynować bezpiecznego odnawiania sesji między kartami. Spróbuj ponownie lub zaloguj się jeszcze raz.';
    case 'api_error':
      break;
  }

  switch (error.code) {
    case 'invalid_request':
      return 'Przesłane żądanie ma nieprawidłowy format. Odśwież stronę i spróbuj ponownie.';
    case 'invalid_credentials':
      return options.credentialsContext === 'current_password'
        ? 'Podane aktualne hasło jest nieprawidłowe.'
        : 'Nieprawidłowy adres e-mail lub hasło.';
    case 'unauthenticated':
    case 'invalid_token':
    case 'token_expired':
      return 'Wymagane jest ponowne zalogowanie.';
    case 'session_revoked':
      return 'Twoja sesja została unieważniona. Zaloguj się ponownie.';
    case 'session_expired':
      return 'Twoja sesja wygasła. Zaloguj się ponownie.';
    case 'invalid_refresh_token':
      return 'Nie udało się odnowić sesji. Zaloguj się ponownie.';
    case 'refresh_token_reused':
      return 'Wykryto ponowne użycie tokena sesji. Ze względów bezpieczeństwa zaloguj się ponownie.';
    case 'invalid_challenge':
      return 'Sesja weryfikacji dwuetapowej jest nieprawidłowa lub wyczerpano limit 5 prób. Zaloguj się ponownie od początku.';
    case 'challenge_expired':
      return 'Czas na wpisanie kodu weryfikacyjnego minął (5 minut). Zaloguj się ponownie od początku.';
    case 'invalid_two_factor_code':
      return 'Nieprawidłowy kod weryfikacyjny lub kod odzyskiwania. Jeśli właśnie aktywowałeś 2FA, poczekaj na kolejny kod.';
    case 'forbidden':
      return 'Nie masz uprawnień do wykonania tej operacji.';
    case 'csrf_failed':
      return 'Weryfikacja bezpieczeństwa żądania nie powiodła się. Odśwież stronę i spróbuj ponownie.';
    case 'not_found':
      return 'Nie znaleziono żądanego zasobu.';
    case 'method_not_allowed':
      return 'Ta operacja nie jest obsługiwana.';
    case 'two_factor_already_enabled':
      return 'Uwierzytelnianie dwuskładnikowe jest już aktywne dla tego konta.';
    case 'two_factor_not_enabled':
      return 'Uwierzytelnianie dwuskładnikowe nie jest obecnie aktywne dla tego konta.';
    case 'two_factor_setup_expired':
      return 'Konfiguracja TOTP wygasła (ważność 10 minut) lub nie została rozpoczęta. Rozpocznij konfigurację ponownie.';
    case 'validation_failed':
      return 'Popraw błędy w zaznaczonych polach formularza.';
    case 'invalid_reset_token':
      return 'Odnośnik do resetowania hasła jest nieprawidłowy, wygasł lub został już wykorzystany. Poproś o nowy odnośnik.';
    case 'too_many_requests':
      return formatRateLimitMessage(error.retryAfterSeconds);
    case 'upstream_timeout':
      return 'Przetwarzanie zadania w usłudze pomocniczej przekroczyło limit czasu. Spróbuj ponownie.';
    case 'upstream_unavailable':
    case 'upstream_error':
      return 'Usługa przetwarzania jest chwilowo niedostępna. Spróbuj ponownie za chwilę.';
    case 'internal_error':
      return 'Wystąpił błąd serwera. Spróbuj ponownie później.';
    default:
      break;
  }

  if (error.status === 429) {
    return formatRateLimitMessage(error.retryAfterSeconds);
  }

  if (error.status !== undefined && error.status >= 500) {
    return 'Wystąpił błąd serwera. Spróbuj ponownie później.';
  }

  if (error.status === 403) {
    return 'Nie masz uprawnień do wykonania tej operacji.';
  }

  if (error.status === 401) {
    return 'Uwierzytelnienie nie powiodło się. Zaloguj się ponownie.';
  }

  if (error.status === 400) {
    return 'Przesłane dane są nieprawidłowe.';
  }

  return 'Wystąpił nieoczekiwany błąd podczas komunikacji z serwerem.';
}

function translateSingleFieldDetail(field: string, rawMessage: string): string {
  const lower = rawMessage.toLowerCase();
  const segments = field.split('.');
  const baseField = segments[0];
  const leafField = segments[segments.length - 1];

  if (field === 'email') {
    if (lower.includes('cannot be used') || lower.includes('already been taken')) {
      return 'Podany adres e-mail nie może zostać użyty.';
    }
    if (lower.includes('required')) {
      return 'Podaj adres e-mail.';
    }
    if (lower.includes('max') || lower.includes('greater than')) {
      return 'Adres e-mail jest zbyt długi (maksymalnie 255 znaków).';
    }
    return 'Podaj poprawny adres e-mail.';
  }

  if (field === 'name') {
    if (lower.includes('required') || lower.includes('empty')) {
      return 'Podaj imię lub nazwę użytkownika.';
    }
    if (lower.includes('control')) {
      return 'Nazwa użytkownika zawiera niedozwolone znaki sterujące.';
    }
    if (lower.includes('max') || lower.includes('greater than')) {
      return 'Nazwa może mieć maksymalnie 255 znaków.';
    }
    return 'Podana nazwa jest nieprawidłowa.';
  }

  if (field === 'password') {
    if (lower.includes('required')) {
      return 'Podaj hasło.';
    }
    if (lower.includes('confirmed') || lower.includes('confirmation')) {
      return 'Hasła muszą być identyczne.';
    }
    if (lower.includes('whitespace') || lower.includes('blank')) {
      return 'Hasło nie może składać się wyłącznie z białych znaków.';
    }
    if (lower.includes('at least') || lower.includes('min')) {
      return 'Hasło musi mieć co najmniej 15 znaków.';
    }
    if (lower.includes('max') || lower.includes('greater than')) {
      return 'Hasło może mieć maksymalnie 128 znaków.';
    }
    return 'Podane hasło nie spełnia wymagań.';
  }

  if (field === 'password_confirmation') {
    if (lower.includes('required')) {
      return 'Potwierdź nowe hasło.';
    }
    return 'Hasła muszą być identyczne.';
  }

  if (field === 'current_password') {
    if (lower.includes('required')) {
      return 'Podaj aktualne hasło.';
    }
    if (lower.includes('max') || lower.includes('greater than')) {
      return 'Hasło może mieć maksymalnie 128 znaków.';
    }
    return 'Podane aktualne hasło jest nieprawidłowe.';
  }

  if (field === 'code') {
    if (lower.includes('required')) {
      return 'Podaj 6-cyfrowy kod z aplikacji uwierzytelniającej.';
    }
    return 'Kod TOTP musi składać się dokładnie z 6 cyfr.';
  }

  if (field === 'recovery_code') {
    if (lower.includes('required')) {
      return 'Podaj kod odzyskiwania.';
    }
    if (lower.includes('max') || lower.includes('greater than')) {
      return 'Kod odzyskiwania może mieć maksymalnie 64 znaki.';
    }
    return 'Podany kod odzyskiwania ma nieprawidłowy format.';
  }

  if (field === 'token') {
    return 'Token resetowania hasła jest nieprawidłowy lub niepełny.';
  }

  if (field === 'challenge_token') {
    return 'Sesja weryfikacji dwuetapowej jest nieprawidłowa. Zaloguj się ponownie.';
  }

  if (baseField === 'diet_type') {
    return 'Wybrany rodzaj diety jest nieprawidłowy.';
  }

  if (baseField === 'nutrition_goal') {
    return 'Wybrany cel żywieniowy jest nieprawidłowy.';
  }

  if (
    baseField === 'allergies' ||
    baseField === 'intolerances' ||
    baseField === 'food_preferences' ||
    baseField === 'food_restrictions'
  ) {
    if (lower.includes('more than')) {
      return 'Możesz dodać maksymalnie 50 pozycji na liście.';
    }
    if (lower.includes('greater than')) {
      return 'Każda pozycja może mieć maksymalnie 64 znaki.';
    }
    if (lower.includes('control')) {
      return 'Pozycje na liście nie mogą zawierać znaków sterujących.';
    }
    if (lower.includes('empty')) {
      return 'Pozycje na liście nie mogą być puste.';
    }
    return 'Lista zawiera nieprawidłowe wartości.';
  }

  if (baseField === 'daily_calorie_target') {
    if (lower.includes('integer')) {
      return 'Dzienny cel kaloryczny musi być liczbą całkowitą.';
    }
    return 'Dzienny cel kaloryczny musi mieścić się w zakresie od 1 do 10 000 kcal.';
  }

  if (
    baseField === 'protein_target_g' ||
    baseField === 'carbohydrate_target_g' ||
    baseField === 'fat_target_g'
  ) {
    if (lower.includes('decimal')) {
      return 'Podaj maksymalnie dwa miejsca po przecinku.';
    }
    if (lower.includes('between')) {
      return 'Wartość musi mieścić się w zakresie od 0 do 1000 g.';
    }
    return 'Podaj poprawną wartość liczbową (od 0 do 1000 g).';
  }

  // Recipe & cookbook validation errors (#47)
  if (field === 'title') {
    if (lower.includes('required') || lower.includes('empty')) {
      return 'Podaj nazwę przepisu.';
    }
    if (lower.includes('greater than')) {
      return 'Nazwa przepisu może mieć maksymalnie 255 znaków.';
    }
    if (lower.includes('control')) {
      return 'Nazwa przepisu zawiera niedozwolone znaki sterujące.';
    }
    return 'Podana nazwa przepisu jest nieprawidłowa.';
  }

  if (field === 'description') {
    if (lower.includes('greater than')) {
      return 'Opis może mieć maksymalnie 5000 znaków.';
    }
    if (lower.includes('control')) {
      return 'Opis zawiera niedozwolone znaki sterujące.';
    }
    return 'Podany opis jest nieprawidłowy.';
  }

  if (field === 'preparation_time_minutes') {
    return 'Czas przygotowania musi być liczbą całkowitą z zakresu od 0 do 10 080 minut.';
  }

  if (field === 'servings') {
    return 'Liczba porcji musi być liczbą całkowitą z zakresu od 1 do 100.';
  }

  if (field === 'category_id') {
    return 'Wybrana kategoria przepisu jest nieprawidłowa.';
  }

  if (field === 'visibility') {
    return 'Wybrana widoczność przepisu jest nieprawidłowa.';
  }

  if (baseField === 'tags') {
    if (lower.includes('more than')) {
      return 'Możesz dodać maksymalnie 10 tagów do przepisu.';
    }
    if (lower.includes('duplicates')) {
      return 'Ten tag został już dodany (także po uproszczeniu znaków).';
    }
    if (lower.includes('letter or digit')) {
      return 'Tag musi zawierać co najmniej jedną literę lub cyfrę.';
    }
    if (lower.includes('greater than')) {
      return 'Tag może mieć maksymalnie 50 znaków.';
    }
    if (lower.includes('empty')) {
      return 'Tag nie może być pusty.';
    }
    return 'Podany tag jest nieprawidłowy.';
  }

  if (baseField === 'ingredients') {
    if (field === 'ingredients') {
      if (lower.includes('at least one')) {
        return 'Dodaj co najmniej jeden składnik przepisu.';
      }
      if (lower.includes('more than')) {
        return 'Przepis może mieć maksymalnie 100 składników.';
      }
      return 'Lista składników jest nieprawidłowa.';
    }
    if (leafField === 'ingredient_id') {
      return 'Wybierz aktywny produkt z katalogu.';
    }
    if (leafField === 'unit_id') {
      return 'Wybierz aktywną jednostkę miary.';
    }
    if (leafField === 'quantity') {
      if (lower.includes('greater than zero')) {
        return 'Ilość musi być większa od zera.';
      }
      return 'Podaj dodatnią ilość (maksymalnie 6 miejsc po przecinku).';
    }
    if (leafField === 'notes') {
      return 'Uwagi do składnika mogą mieć maksymalnie 500 znaków.';
    }
    return 'Dane składnika są nieprawidłowe.';
  }

  if (baseField === 'steps') {
    if (field === 'steps') {
      if (lower.includes('at least one')) {
        return 'Dodaj co najmniej jeden krok przygotowania.';
      }
      if (lower.includes('more than')) {
        return 'Przepis może mieć maksymalnie 100 kroków przygotowania.';
      }
      return 'Lista kroków przygotowania jest nieprawidłowa.';
    }
    if (lower.includes('empty') || lower.includes('required')) {
      return 'Wpisz treść kroku przygotowania.';
    }
    if (lower.includes('greater than')) {
      return 'Treść kroku może mieć maksymalnie 2000 znaków.';
    }
    return 'Treść kroku jest nieprawidłowa.';
  }

  if (field === 'image') {
    if (lower.includes('5 mb') || lower.includes('exceed')) {
      return 'Rozmiar zdjęcia nie może przekraczać 5 MB.';
    }
    if (lower.includes('dimensions')) {
      return 'Wymiary zdjęcia muszą mieścić się w zakresie od 100×100 do 4096×4096 pikseli.';
    }
    if (lower.includes('jpeg') || lower.includes('png') || lower.includes('webp')) {
      return 'Dozwolone formaty zdjęcia to wyłącznie JPEG, PNG oraz WebP.';
    }
    if (lower.includes('required')) {
      return 'Wybierz plik zdjęcia do przesłania.';
    }
    return 'Przesłany plik zdjęcia jest nieprawidłowy.';
  }

  if (lower.includes('not allowed')) {
    return 'To pole nie może zostać zmodyfikowane w tym formularzu.';
  }

  if (lower.includes('required')) {
    return 'To pole jest wymagane.';
  }

  return 'Wartość w tym polu jest nieprawidłowa.';
}

/**
 * Extracts localized Polish field-level validation messages from a 422 API error.
 */
export function mapFieldValidationErrors(error: ApiClientError): Record<string, string> {
  if (error.kind !== 'api_error' || !error.details) {
    return {};
  }

  const mapped: Record<string, string> = {};

  for (const [field, messages] of Object.entries(error.details)) {
    const firstMessage = messages[0];
    if (typeof firstMessage === 'string') {
      mapped[field] = translateSingleFieldDetail(field, firstMessage);
    }
  }

  return mapped;
}
