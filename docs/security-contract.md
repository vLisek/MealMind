# Kontrakt bezpieczeństwa (Core Data Model & Security Contract v1.0)

Dokument jest samodzielnym źródłem informacji o zatwierdzonych decyzjach
bezpieczeństwa dla M02 (Core & Security). Model danych opisuje
[core-data-model.md](core-data-model.md).

> **Jak czytać ten dokument.** Kontrakt opisuje docelowy stan M02
> oraz aktualny stan jego implementacji.
> Issue #22 wprowadziło podstawowy model danych użytkownika i profilu.
> Issue #23 wprowadziło JWT, sesje, rejestrację, logowanie, rotację
> refresh tokenów, wylogowanie, CSRF i rate limiting.
> Issue #24 wprowadziło autoryzację zasobów (Policies, Gates, własność
> zadań asynchronicznych) i zabezpieczenie `POST /api/tasks` oraz
> `GET /api/tasks/{id}`.
> Issue #25 wprowadziło resetowanie hasła, asynchroniczną wysyłkę
> wiadomości e-mail, Mailpit oraz atomowe unieważnianie poświadczeń.
> TOTP oraz integracja frontendowa pozostają w zakresie kolejnych Issues.
> Znacznik **[M01]** oznacza zachowanie istniejące od M01,
> a **[#N]** wskazuje Issue odpowiedzialne za dany element.

## Spis treści

1. [Zakres i podział Issues](#zakres-i-podział-issues)
2. [Uwierzytelnianie JWT i sesje (#23)](#uwierzytelnianie-jwt-i-sesje-23)
3. [Hasła](#hasła)
4. [Frontend, cookies i CSRF (#23 / #29)](#frontend-cookies-i-csrf-23--29)
5. [CORS](#cors)
6. [Autoryzacja (#24)](#autoryzacja-24)
7. [Resetowanie hasła (#25)](#resetowanie-hasła-25)
8. [TOTP (#26)](#totp-26)
9. [Kontrakt REST API](#kontrakt-rest-api)
10. [Katalog kodów błędów](#katalog-kodów-błędów)
11. [Rate limiting](#rate-limiting)
12. [Standardy bezpieczeństwa](#standardy-bezpieczeństwa)

## Zakres i podział Issues

| Issue | Osoba | Zakres |
| --- | --- | --- |
| #22 | Oliwier | User, role, `auth_version`, profil, migracje, fabryki, seedery, ERD, kontrakt |
| #23 | Filip | JWT, rejestracja, logowanie, sesje, refresh, CSRF |
| #24 | Oliwier | Autoryzacja, Policies, Gates, bezpieczeństwo `task_runs` |
| #25 | Filip | Reset hasła i Mailpit |
| #26 | Oliwier | TOTP, kody odzyskiwania, challenges |
| #27 | Filip | OpenAPI i Swagger UI |
| #28 | Konrad | Application Shell & Theme |
| #29 | Konrad | Authentication UI & API Integration |
| #30 | Konrad | User Profile & Preferences (w tym walidacja domenowa i endpointy profilu) |
| #31 | Wszyscy | Końcowa weryfikacja M02 |

Konkretne biblioteki JWT, TOTP i OpenAPI zostaną wybrane w odpowiednich Issues.
Nie wprowadzamy płatnych usług ani zależności.

## Uwierzytelnianie JWT i sesje (#23)

### Access token (JWT)

- Ważność: **maksymalnie 15 minut**.
- Access JWT **nie może być ważny dłużej niż powiązana sesja**.
- Claims: `iss`, `aud`, `sub`, `sid`, `jti`, `iat`, `nbf`, `exp`.
- Walidacja obejmuje: podpis, dozwolony algorytm (allowlista), czas ważności,
  wystawcę, odbiorcę, typ oraz przeznaczenie tokena.
- **Rola nie jest zaufanym uprawnieniem w JWT.** Aktualna rola jest zawsze
  pobierana z bazy danych.

### Sesje

- Każde logowanie tworzy **odrębną sesję** (`auth_sessions`).
- Maksymalny bezwzględny czas sesji: **7 dni od zalogowania**.
  Odnowienie tokena **nie przedłuża** sesji.
- Wylogowanie unieważnia bieżącą sesję.
- Reset hasła unieważnia wszystkie wcześniejsze sesje (i zwiększa `auth_version`).
- Rejestracja **nie** loguje automatycznie.
- Podczas **każdego chronionego żądania** backend sprawdza: JWT, stan sesji
  (nie unieważniona, nie wygasła), istnienie użytkownika oraz zgodność
  `auth_version` przechowywanego w sesji z aktualną wartością w `users`.

### Refresh token

- Losowy, entropia **minimum 256 bitów**, kodowanie **Base64URL**.
- W bazie przechowywany wyłącznie jako **hash SHA-256** (`CHAR(64)`).
- **Atomowa rotacja** przy każdym odnowieniu (stary token oznaczany jako
  wykorzystany, nowy wydawany w jednej operacji odpornej na wyścigi).
- **Wykrywanie ponownego użycia** wcześniej wykorzystanego tokena:
  unieważnia powiązaną sesję i zwraca `refresh_token_reused`.
- Historia wykorzystanych tokenów jest zachowywana **do końca ważności sesji**.
- Przy utracie odpowiedzi po skutecznej rotacji dopuszczamy konieczność
  ponownego zalogowania — nie osłabiamy wykrywania replay.

### Tabele sesji i refresh tokenów (zaimplementowane w #23)

`auth_sessions`: `id` UUID PK, `user_id` FK (indeks), `auth_version`,
`created_at`, `expires_at`, `last_refreshed_at`, `revoked_at`,
`revocation_reason`.

`auth_refresh_tokens`: `id` BIGINT PK, `session_id` UUID FK (indeks),
`token_hash` CHAR(64) UNIQUE, `created_at`, `used_at`. Częściowy indeks
unikalny zapewnia **maksymalnie jeden niewykorzystany token na sesję**
(`UNIQUE (session_id) WHERE used_at IS NULL`).

### Ustalenia implementacyjne #23

- Biblioteka JWT: `lcobucci/jwt` (`^5.7`), licencja BSD-3-Clause.
- Algorytm podpisu: HS256.
- Issuer: `mealmind`.
- Audience: `mealmind-api`.
- Typ access tokena: `at+jwt`.
- Klucz `JWT_SECRET`: 32 losowe bajty zapisane jako 64 znaki szesnastkowe, niezależny od `APP_KEY`.
- Konfiguracja bezpieczeństwa: `backend/config/security.php`.
- Uwierzytelnianie API wykorzystuje guard `api` ze sterownikiem
  `mealmind-jwt`, zarejestrowanym w `AppServiceProvider`.
- Chronione endpointy korzystają z middleware
  `App\Http\Middleware\AuthenticateJwt`.
- Middleware akceptuje access token wyłącznie z nagłówka Authorization
  w schemacie Bearer. Nie korzysta z sesji webowych ani parametrów URL.
- Uwierzytelniony użytkownik jest dostępny przez `Auth::user()`,
  `Auth::id()` oraz `$request->user()`.
- Aktualna sesja jest dostępna przez atrybut żądania
  `mealmind.auth_session`.
- Laravel Gates i Policies korzystają z użytkownika uwierzytelnionego
  przez guard API. Reguły autoryzacji wprowadziło #24 (sekcja
  [Autoryzacja](#autoryzacja-24)).
- Middleware zwraca błędy uwierzytelniania HTTP 401 w uzgodnionym
  formacie JSON wraz z nagłówkiem `WWW-Authenticate`.
- Hashowanie nowych haseł: Argon2id (64 MiB pamięci, 4 iteracje, 1 wątek).
- Obsługa haseł jest realizowana przez `App\Services\Auth\PasswordService`.
- Dozwolone algorytmy weryfikacji istniejących haseł: bcrypt i Argon2id.
- Nowe hasła są hashowane wyłącznie za pomocą Argon2id.
- Metoda `verify()` sprawdza hasło bez modyfikowania bazy danych.
- Metoda `verifyForLogin()` sprawdza hasło i aktualizuje nieaktualny hash,
  zwracając zweryfikowany model użytkownika lub `null`.
- Migracja hasha odbywa się po poprawnej weryfikacji hasła, z kontrolą
  aktualności hasha oraz `auth_version` w transakcji.
- Migracja algorytmu hashowania nie zwiększa `auth_version`.
- Dla bcrypt odrzucamy hasła przekraczające 72 bajty oraz zawierające
  bajt NUL. Nie obcinamy haseł automatycznie.
- Użytkownicy posiadający starsze hasła bcrypt przekraczające 72 bajty
  wymagają resetowania hasła.
- Globalna weryfikacja algorytmu hashowania pozostaje włączona.
- `auth_version` przechowywane w sesji jest porównywane z aktualną wartością w `users`. Nie wymaga dodatkowego claimu w JWT.
- Usunięcie użytkownika usuwa jego sesje, a usunięcie sesji usuwa powiązaną historię refresh tokenów (`ON DELETE CASCADE`).
- Modele `AuthSession` i `AuthRefreshToken` nie pozwalają na mass assignment.
- Operacje transakcyjne wykorzystują wspólną kolejność blokowania rekordów: `users` → `auth_sessions` → `auth_refresh_tokens`.
- Ustalona kolejność blokad obowiązuje również podczas późniejszej
  integracji resetowania hasła (#25) i TOTP (#26).
- Wspólna usługa unieważniania poświadczeń:
  `App\Services\Auth\CredentialInvalidationService`.
- Metoda `invalidateAll(int $userId, string $reason)` zwiększa
  `auth_version` i unieważnia wszystkie nieodwołane sesje użytkownika
  w ramach transakcji.
- Obsługiwane powody: `password_reset`, `two_factor_enabled`,
  `two_factor_disabled`.
- Usługa zachowuje historię refresh tokenów oraz wcześniejsze
  powody unieważnienia sesji.
- W #25 i #26 usługa musi zostać wywołana wewnątrz wspólnej
  transakcji obejmującej zmianę hasła lub konfiguracji TOTP.
  Rekord użytkownika musi zostać zablokowany jako pierwszy.
- `LoginService::verifyCredentials()` weryfikuje pierwszy składnik
  uwierzytelniania i nie wydaje tokenów ani nie tworzy sesji.
- W #26 po weryfikacji hasła należy sprawdzić stan TOTP przed
  wydaniem sesji. Aktywny TOTP wymaga wydania challenge zamiast JWT.
- W #26 wydanie sesji po poprawnej weryfikacji drugiego składnika
  musi uwzględniać aktualność challenge oraz `auth_version`.
- W #26 należy również zastąpić tymczasową wartość `false` pola
  `two_factor_enabled` w `UserResource` rzeczywistym stanem TOTP.

Powyższe ustalenia opisują implementację #23 oraz punkty integracji
dla kolejnych Issues. Resetowanie hasła, TOTP i autoryzacja zasobów
nie są częścią implementacji #23.

## Hasła

- Długość: **minimum 15, maksimum 128 znaków**.
- **Bez** sztucznych wymagań dotyczących znaków specjalnych.
- **Bez cichego obcinania** haseł (zbyt długie hasło jest odrzucane
  błędem walidacji).
- **Algorytm nowych haseł [#23]: Argon2id.**
- Konfiguracja znajduje się w `backend/config/hashing.php`.
- Domyślne parametry: 65536 KiB pamięci, 4 iteracje, 1 wątek.
- Parametry określają zmienne `ARGON_MEMORY`, `ARGON_TIME`
  oraz `ARGON_THREADS`.
- Środowisko testowe wykorzystuje niższy koszt hashowania.
- Starsze hashe bcrypt są obsługiwane i aktualizowane do Argon2id
  po poprawnym uwierzytelnieniu.
- Weryfikacja i aktualizacja hashy odbywa się przez `PasswordService`.
- Rejestracja i logowanie pobierają dane uwierzytelniające wyłącznie
  z treści JSON, nie z parametrów URL.

## Frontend, cookies i CSRF (#23 / #29)

- **Access JWT wyłącznie w pamięci aplikacji React.**
  Zakaz przechowywania tokenów w `localStorage` i `sessionStorage`.
- **Refresh token wyłącznie w HttpOnly cookie** (nigdy w treści odpowiedzi
  JSON).

| Atrybut cookie | Wartość |
| --- | --- |
| Nazwa | `mealmind_refresh` |
| `HttpOnly` | tak |
| `SameSite` | `Lax` |
| `Path` | `/api/auth` |
| `Domain` | nie ustawiamy |
| `Secure` | **obowiązkowe na produkcji** |
| Ważność | ograniczona do pozostałego czasu sesji |

### Ochrona CSRF

Endpointy tworzące lub wykorzystujące refresh cookie
(`login`, `2fa/verify`, `refresh`, `logout`) wymagają:

1. kontroli nagłówka **`Origin`** względem zaufanych originów,
2. **`Content-Type: application/json`**,
3. nagłówka **`X-MealMind-CSRF: 1`**.

Niespełnienie któregokolwiek warunku → HTTP 403 `csrf_failed`.

### Koordynacja odnowień na frontendzie

Frontend koordynuje odnowienia tokena wewnątrz jednej karty i pomiędzy
kartami. Preferowane mechanizmy: **single-flight**, **Web Locks API**
i **BroadcastChannel**. Docelowo preferujemy wspólny origin frontendu i API.

## CORS

- Wyłącznie **jawnie zdefiniowane zaufane originy** (bez `*`).
- Konfiguracja CORS jest centralna i zależna od środowiska.
- **Stan implementacji [#23]:** konfiguracja znajduje się w
  `backend/config/cors.php` i obejmuje trasy `api/*`.
- Zaufany origin jest określany przez zmienną `FRONTEND_URL`.
- Dozwolone metody: `GET`, `POST`, `PATCH`, `DELETE`, `OPTIONS`.
- Dozwolone nagłówki: `Accept`, `Content-Type`, `Authorization`,
  `X-MealMind-CSRF`.
- Udostępniane nagłówki odpowiedzi: `Retry-After`, `WWW-Authenticate`.
- `supports_credentials` jest ustawione na `true`.
- `max_age` wynosi `0`.
- Middleware `App\Http\Middleware\EnsureAuthCsrf` sprawdza dokładną
  zgodność nagłówka `Origin` z listą zaufanych originów CORS.
- Konfiguracja wdrożeniowa nie może zawierać wildcardów.

## Autoryzacja (#24)

- **Laravel Policies i Gates.**
- **Brak globalnego omijania Policies przez administratora**
  (żadnego `Gate::before` nadającego wszystko adminowi).
  Uprawnienia administracyjne są definiowane jawnie.
- **Kontrola własności** wszystkich prywatnych zasobów po stronie backendu.
- Próba dostępu do cudzego prywatnego zasobu zwraca **HTTP 404**
  (nie ujawniamy istnienia zasobu).
- Użytkownik **nie może samodzielnie zmienić swojej roli**
  (`role` nie jest mass-assignable; to wymusza już #22).
- `task_runs`: nullable `user_id` (migracja w #24). Historyczne zadania M01
  pozostają zachowane. **Zadania bez właściciela nie są dostępne przez API
  — również dla administratora.** Każde nowe zadanie ma właściciela ustalonego
  z uwierzytelnionego użytkownika.
- Zachowujemy istniejącą kolejkę, retry, backoff i komunikację z Pythonem
  (wzorce opisane w [service-communication.md](service-communication.md)).

### Ustalenia implementacyjne #24

**Standard kontroli własności zasobu.** Każdy prywatny zasób ma
Policy, a kontroler wywołuje `Gate::authorize('<ability>', $zasób)`.
Właściciel jest ustalany wyłącznie z uwierzytelnionej tożsamości
(`$request->user()`), nigdy z treści żądania; relacja `hasMany` ustawia
klucz obcy, a kolumna właściciela nie jest mass-assignable. Policy
odmawiające dostępu do cudzego zasobu zwracają
`Response::denyAsNotFound()`, co daje odpowiedź **identyczną** z
odpowiedzią dla nieistniejącego zasobu (`404 not_found`, to samo ciało).
Kod `403 forbidden` jest zarezerwowany dla odmowy dostępu do zasobu lub
funkcji, której istnienie nie jest tajne (np. Gate `access-admin`).

**Policies i Gates**

- `App\Policies\TaskRunPolicy` (rejestracja jawna w `AppServiceProvider`):
  `view` — wyłącznie właściciel (zadanie cudze i zadanie bez właściciela
  → `404`, także dla administratora); `create` — każdy uwierzytelniony
  użytkownik.
- Gate `access-admin` (`User::isAdmin()`): jedyna jawnie zdefiniowana
  zdolność administracyjna. Żaden endpoint jej jeszcze nie używa —
  #24 dostarcza mechanizm, a nie funkcje administracyjne.
- **Brak `Gate::before`.** Administrator nie omija Policies; test sprawdza,
  że nieznana zdolność jest odrzucana także dla niego.

**Kolejność middleware.** Dla tras z route-model binding
`AuthenticateJwt` i `ThrottleAuthRequests` wykonują się **przed**
`SubstituteBindings` (priorytet ustawiony w `bootstrap/app.php`). Bez
tego niezalogowany klient dostawałby `404` dla nieznanego UUID i `401` dla
istniejącego, czyli mógłby sprawdzać, które identyfikatory zadań istnieją.
Test `test_guest_cannot_tell_existing_ids_from_unknown_ones` pilnuje tej
własności.

**Zadania (`task_runs`)**

- Migracja `2026_12_06_100000_add_user_id_to_task_runs_table`:
  `user_id BIGINT NULL`, FK → `users.id` `ON DELETE CASCADE`, indeks.
  Usunięcie użytkownika usuwa jego zadania; zadania bez właściciela
  zostają w bazie, ale są niedostępne przez API.
- `POST /api/tasks` wymaga Bearer JWT, a limiter `tasks-create`
  (10 / minutę na użytkownika) obowiązuje po uwierzytelnieniu.
  Pole `user_id` przesłane w treści jest ignorowane.
- `GET /api/tasks/{id}` wymaga Bearer JWT i podlega limitowi
  `authenticated-api` (60 / minutę na użytkownika).
- Odpowiedź o zadaniu nie zawiera `user_id` ani `payload`.
- Zapis rekordu i dispatch joba pozostają w jednej transakcji, a zapisy
  stanu zadania w jobie — atomowe i warunkowe (bez zmian względem M01).
  Job `RunEchoTask` nie zależy od właściciela, więc nadal przetwarza także
  historyczne zadania.
- Ograniczenie nadużyć kolejki w #24 to wyłącznie limit żądań. Limit
  liczby jednocześnie aktywnych zadań na użytkownika nie został wprowadzony.

## Resetowanie hasła (#25)

Mechanizm resetowania hasła został zaimplementowany w #25 z wykorzystaniem
Laravel Password Broker oraz istniejącej tabeli `password_reset_tokens` [M01].
Nie wprowadzono nowych tabel ani migracji.

### Tokeny resetujące

- Token jest generowany przez Laravel Password Broker i ma postać
  64 małych znaków szesnastkowych.
- Tokeny są przechowywane wyłącznie w postaci hashy Argon2id.
- Czas ważności tokena wynosi **30 minut**.
- Minimalny odstęp pomiędzy wygenerowaniem kolejnych tokenów dla tego samego
  użytkownika wynosi 60 sekund (throttle Password Broker).
- Wygenerowanie nowego tokena unieważnia poprzedni.
- Adresy w `password_reset_tokens` (klucz główny `email`) są znormalizowane
  tak samo jak `users.email` przez `User::normalizeEmail()`.
- Wygasłe tokeny są odrzucane niezależnie od fizycznego usunięcia rekordu.
- Usuwanie wygasłych tokenów zapewnia polecenie `php artisan auth:clear-resets users`.

### Inicjowanie resetowania hasła

- `POST /api/auth/forgot-password` przyjmuje poprawnie zwalidowany adres
  e-mail i przekazuje zadanie `App\Jobs\SendPasswordResetLink` do kolejki.
- Kontroler nie sprawdza istnienia użytkownika. Poprawne żądania dotyczące
  istniejących i nieistniejących kont zwracają identyczne HTTP 200.
- Asynchroniczne wykonanie ogranicza możliwość enumeracji kont na podstawie
  czasu odpowiedzi API.
- Job implementuje `ShouldQueue` oraz `ShouldBeEncrypted`.
- Payload zadania zawiera adres e-mail, ale nie zawiera tokena resetującego.
- Token powstaje dopiero w `ForgotPasswordService`, po zablokowaniu rekordu
  użytkownika w transakcji PostgreSQL.
- Wiadomość jest wysyłana po zatwierdzeniu transakcji.
- Zadanie ma maksymalnie jedną próbę wykonania i timeout 30 sekund.
- Niepowodzenie dostarczenia wiadomości nie zmienia wcześniej zwróconej
  odpowiedzi API. Użytkownik może ponowić żądanie zgodnie z limiterami
  i throttlem Password Broker.

### Wykonanie resetowania hasła

- `POST /api/auth/reset-password` wykorzystuje `ResetPasswordService`
  oraz natywną metodę `Password::broker('users')->reset()`.
- Rekord użytkownika jest blokowany przed weryfikacją tokena
  (`lockForUpdate()`).
- Generowanie oraz wykorzystanie tokenów są serializowane względem
  tego samego rekordu użytkownika.
- Weryfikacja tokena, zmiana hasła, rotacja `remember_token`,
  unieważnienie sesji i usunięcie tokena odbywają się w jednej transakcji.
- Nowe hasło jest hashowane przez istniejący `PasswordService` (Argon2id).
- `CredentialInvalidationService::invalidateAll()` z powodem
  `password_reset` zwiększa `auth_version` i unieważnia wszystkie
  wcześniejsze nieodwołane sesje.
- Zachowywana jest historia refresh tokenów oraz wcześniejsze powody
  unieważnienia sesji.
- Niepowodzenie dowolnej operacji powoduje rollback całej transakcji.
- Jednorazowość tokena została zweryfikowana testem dwóch niezależnych
  procesów PHP korzystających z rzeczywistych blokad PostgreSQL.
- Brak automatycznego logowania i wydawania nowych tokenów JWT.
- Reset hasła nie zmienia roli użytkownika ani nie wyłącza TOTP.
- Po wdrożeniu #26 logowanie po resecie nadal musi wymagać drugiego
  składnika, jeśli TOTP jest aktywne. Zmiana `auth_version` musi również
  unieważniać wcześniej wydane wyzwania uwierzytelniające.
- Nieistniejące konto oraz nieprawidłowy, wykorzystany lub wygasły token
  zwracają identyczne `422 invalid_reset_token`.
- Mechanizm Timebox ogranicza różnice czasowe odpowiedzi, ale nie stanowi
  gwarancji całkowicie stałego czasu wykonania.

### Poczta elektroniczna i Mailpit

- Lokalna poczta jest obsługiwana przez Mailpit działający w Docker Compose.
- SMTP jest dostępne wewnątrz sieci Docker pod adresem `mailpit:1025`.
- Interfejs Mailpit jest dostępny lokalnie pod `http://localhost:8025`.
- Konfiguracja transportu SMTP pochodzi ze zmiennych środowiskowych.
- Resetowanie hasła dopuszcza transport `smtp` oraz `array` wyłącznie
  w środowisku testowym.
- Transport `log` nie jest dozwolony podczas resetowania hasła.
- Nie stosujemy fallbacku zapisującego wiadomości resetujące do logów.
- Błędy wysyłania są raportowane bez surowych komunikatów SMTP,
  adresów e-mail i tokenów.
- Wiadomość resetująca jest przygotowana w języku polskim.
- W przypadku niejednoznacznego błędu dostarczenia wygenerowany token
  pozostaje ważny do wygaśnięcia, wykorzystania lub zastąpienia.
- Mailpit jest narzędziem deweloperskim i nie jest przeznaczony
  do obsługi rzeczywistej poczty produkcyjnej.

### Integracja frontendowa (#29)

Odnośnik resetujący jest budowany na podstawie zaufanego originu
z konfiguracji `FRONTEND_URL`, zwalidowanego przez konfigurację CORS.
Nagłówek Host żądania nie jest źródłem adresu resetującego.

Poza środowiskiem lokalnym i testowym wymagany jest HTTPS.

Ścieżka frontendu:

```text
/reset-password
```

Format odnośnika:

```text
http://localhost:5173/reset-password#token=TOKEN&email=user%40example.com
```

- Token i adres e-mail są przekazywane we fragmencie URL, nie w query string.
- Frontend odczytuje parametry za pomocą `URLSearchParams`
  na podstawie `window.location.hash` bez początkowego znaku `#`.
- Po odczytaniu parametrów frontend usuwa fragment z adresu przeglądarki.
- Token resetujący pozostaje wyłącznie w pamięci aplikacji i nie może
  trafiać do localStorage, sessionStorage, logów ani narzędzi analitycznych.
- Dane resetowania hasła są przekazywane do API wyłącznie w treści JSON.
- Komunikat po przyjęciu żądania resetowania nie może ujawniać,
  czy konto istnieje ani gwarantować dostarczenia wiadomości.
- Po poprawnym resecie frontend usuwa lokalny stan uwierzytelnienia
  i kieruje użytkownika do logowania.
- Należy obsłużyć błędy walidacji, `invalid_reset_token`, HTTP 429
  z nagłówkiem `Retry-After` oraz błędy serwera.
- Wszystkie komunikaty widoczne dla użytkownika są w języku polskim.

Pełna weryfikacja adresów e-mail pozostaje poza M02. Zmiana adresu e-mail
wymaga osobnego, bezpiecznego mechanizmu i nie jest częścią podstawowej
edycji profilu. Przyszłe operacje zmiany adresu lub usunięcia konta muszą
również unieważniać powiązane tokeny resetujące.

## TOTP (#26)

- Standard **RFC 6238**: 6 cyfr, okres 30 s, tolerancja ±1 okres.
- Sekrety przechowywane **w postaci zaszyfrowanej**.
- Aktywacja po potwierdzeniu poprawnego kodu; niepotwierdzona konfiguracja
  **wygasa po 10 minutach**.
- **Atomowa** ochrona przed ponownym wykorzystaniem kodu (`last_used_step`).
- **Challenge token** (drugi etap logowania): jednorazowy, ważny **5 minut**.
  Challenge **nie jest** access JWT i **nie daje dostępu** do chronionego API.
  Pełnoprawne tokeny sesji nie są wydawane przed zakończeniem drugiego etapu.
- **10 jednorazowych kodów odzyskiwania**, entropia minimum **128 bitów**,
  przechowywane jako hashe.
- Kody QR generowane **lokalnie**, bez przekazywania sekretów usługom zewnętrznym.
- Dezaktywacja TOTP i regeneracja kodów odzyskiwania wymagają
  **ponownego potwierdzenia tożsamości**.
- Aktywacja i dezaktywacja TOTP **zwiększają `auth_version`** i unieważniają
  wcześniejsze sesje.

### Docelowe tabele (implementowane w #26 — **jeszcze nie istnieją**)

- `user_two_factors`: `user_id` PK/FK, `secret` (zaszyfrowany),
  `setup_expires_at`, `confirmed_at`, `last_used_step`, `created_at`, `updated_at`.
- `two_factor_recovery_codes`: `id` PK, `user_id` FK (indeks), `code_hash`,
  `created_at`, `used_at`.
- `auth_challenges`: `id` UUID PK, `user_id` FK (indeks), `token_hash` UNIQUE,
  `auth_version`, `purpose` (w M02: `two_factor_login`), `attempts`,
  `created_at`, `expires_at`, `consumed_at`.

## Kontrakt REST API

### Konwencje (zachowane z M01)

- Prefiks `/api`, nazwy pól JSON w **snake_case**.
- Sukces: `{"data": {...}}`.
- Błąd: `{"error": {"code": "...", "message": "..."}}`.
- Błędy walidacji (422) mają dodatkowo `error.details` (pole → lista komunikatów).
- Wyjątek formatu: `GET /api/health` zwraca płaskie `{"status":"ok"}` [M01].
- Operacje bez danych zwracają **HTTP 200** z `{"data": {"success": true}}`
  (zamiast pustego 204).
- Odpowiedzi 401 dla Bearer zachowują nagłówek `WWW-Authenticate`;
  odpowiedzi 429 zawierają `Retry-After`.
- Odpowiedzi nigdy nie zawierają stack trace'ów, haszy ani sekretów.
- Refresh token jest przekazywany **wyłącznie** przez `Set-Cookie`.

### Tabela endpointów

| Metoda | Endpoint | Issue | Stan |
| --- | --- | --- | --- |
| GET | `/api/health` | M01 | zaimplementowany |
| GET | `/api/status` | M01 | zaimplementowany |
| POST | `/api/tasks` | #24 | zaimplementowany [M01], zabezpieczony [#24] (Bearer, limit 10/min) |
| GET | `/api/tasks/{id}` | #24 | zaimplementowany [M01], zabezpieczony [#24] (Bearer, tylko właściciel) |
| POST | `/api/auth/register` | #23 | zaimplementowany |
| POST | `/api/auth/login` | #23 | zaimplementowany (TOTP w #26) |
| POST | `/api/auth/refresh` | #23 | zaimplementowany |
| POST | `/api/auth/logout` | #23 | zaimplementowany |
| GET | `/api/auth/me` | #23 | zaimplementowany |
| POST | `/api/auth/forgot-password` | #25 | zaimplementowany |
| POST | `/api/auth/reset-password` | #25 | zaimplementowany |
| POST | `/api/auth/2fa/setup` | #26 | planowany |
| POST | `/api/auth/2fa/confirm` | #26 | planowany |
| POST | `/api/auth/2fa/verify` | #26 | planowany |
| DELETE | `/api/auth/2fa` | #26 | planowany |
| POST | `/api/auth/2fa/recovery-codes` | #26 | planowany |
| GET | `/api/profile` | #30 | planowany |
| PATCH | `/api/profile` | #30 | planowany |

### Szczegóły endpointów

Skrót „CSRF” oznacza wymóg kontroli `Origin` + `Content-Type: application/json`
+ `X-MealMind-CSRF: 1`. Skrót „Bearer” oznacza nagłówek
`Authorization: Bearer <access_token>`. Błędy wspólne dla wszystkich
endpointów: 404 `not_found`, 405 `method_not_allowed`, 429
`too_many_requests`, 500 `internal_error`.

#### Bezpieczna reprezentacja użytkownika

Każda odpowiedź zawierająca użytkownika używa jawnego API Resource z polami:

| Pole | Typ | Uwagi |
| --- | --- | --- |
| `id` | integer | |
| `name` | string | |
| `email` | string | znormalizowany |
| `role` | string | `user` lub `admin` |
| `two_factor_enabled` | boolean | `true`, gdy TOTP jest aktywne (potwierdzone) |

Reprezentacja **nigdy** nie zawiera `password`, `remember_token`,
`auth_version`, sekretów TOTP, kodów odzyskiwania ani żadnych tokenów.

#### `POST /api/auth/register` (#23)

- **Auth:** brak. **CSRF:** nie (nie używa refresh cookie).
- **Wejście:** `name`, `email`, `password` (15–128 znaków),
  `password_confirmation` (musi być identyczne z `password`).
  Adres `email` jest normalizowany i musi mieć obsługiwany format
  (ASCII, patrz [core-data-model.md](core-data-model.md#normalizacja-adresów-e-mail)).
- **Efekt:** utworzenie użytkownika (`role = user`) **i** pustego profilu
  w jednej transakcji. **Bez logowania.**
- **Sukces:** **`201 Created`** `{"data": {"user": {...}}}` (bezpieczna
  reprezentacja użytkownika, patrz niżej).
- **Walidacja:** `name` jest wymaganym ciągiem o maksymalnej długości
  255 znaków. E-mail po normalizacji ma maksymalnie 255 znaków
  i musi być zgodny z obsługiwanym formatem ASCII.
- Hasła nie są przycinane ani normalizowane. Hasła składające się
  wyłącznie z białych znaków nie są akceptowane.
- Hasło jest jawnie hashowane przez `PasswordService::hash()` przed
  przekazaniem do modelu `User`.
- Pola `role`, `auth_version`, `email_verified_at` oraz `remember_token`
  nie mogą występować w żądaniu rejestracji.
- Unikalność znormalizowanego adresu e-mail jest egzekwowana przez
  PostgreSQL, również przy równoczesnych próbach rejestracji.
- **Błędy:** `422 validation_failed`, `429`.
- W przypadku konfliktu adresu e-mail zwracamy komunikat
  `The provided email address cannot be used.`
  w `error.details.email`. Nie ujawniamy danych istniejącego konta.
- Różnica pomiędzy odpowiedzią 201 i 422 nadal pozwala wnioskować
  o dostępności adresu. Rate limiting ogranicza możliwość masowego
  sprawdzania adresów, ale nie eliminuje całkowicie enumeracji kont.

#### `POST /api/auth/login` (#23)

- **Auth:** brak. **CSRF:** tak.
- **Wejście:** `email`, `password`, przekazywane w treści JSON.
- Dane uwierzytelniające nie są pobierane z parametrów URL.
- E-mail jest normalizowany za pomocą `User::normalizeEmail()`.
- Maksymalna długość hasła podczas logowania wynosi 128 znaków.
  Minimalna długość 15 znaków dotyczy nowych haseł, a nie logowania.
- Nieistniejące konto i niepoprawne hasło zwracają identyczny kod
  błędu oraz komunikat `The provided credentials are invalid.`.
- Dodatkowa operacja Argon2id ogranicza różnice czasowe odpowiedzi
  przy nieistniejącym koncie i nieudanej weryfikacji starszych hashy.
  Nie gwarantuje całkowitego wyeliminowania różnic czasowych.
- Logika logowania znajduje się w `App\Services\Auth\LoginService`.
- Obsługę refresh cookie realizuje
  `App\Services\Auth\RefreshCookieService`.
- Cookie posiada atrybut `Secure` poza środowiskami `local` i `testing`.
- Odpowiedź zawierająca tokeny posiada nagłówek `Cache-Control: no-store`.
- Integracja logowania z drugim składnikiem uwierzytelniania
  pozostaje w zakresie #26.
- **Sukces bez TOTP — `200`:**

```json
{
  "data": {
    "two_factor_required": false,
    "access_token": "<jwt>",
    "token_type": "Bearer",
    "expires_in": 900,
    "session_expires_at": "2026-12-12T10:00:00Z",
    "user": {
      "id": 1,
      "name": "…",
      "email": "…",
      "role": "user",
      "two_factor_enabled": false
    }
  }
}
```

  `Set-Cookie: mealmind_refresh=…` (HttpOnly; SameSite=Lax; Path=/api/auth).
- **Sukces z TOTP — `200`** (brak access tokena i cookie):

```json
{ "data": { "two_factor_required": true, "challenge_token": "<token>", "expires_in": 300 } }
```

- **Błędy:** `401 invalid_credentials`, `403 csrf_failed`, `422
  validation_failed`, `429`.

#### `POST /api/auth/refresh` (#23)

- **Auth:** refresh cookie. **CSRF:** tak. **Wejście:** brak treści.
- **Sukces — `200`:** nowy `access_token`, `token_type`, `expires_in`,
  `session_expires_at`; rotacja refresh tokena przez `Set-Cookie`.
- **Błędy:** `401 invalid_refresh_token`, `401 refresh_token_reused`
  (sesja unieważniona), `401 session_expired`, `401 session_revoked`,
  `403 csrf_failed`, `429`.

#### `POST /api/auth/logout` (#23)

- **Auth:** refresh cookie (działa także po wygaśnięciu access JWT).
  **CSRF:** tak. **Idempotentny** — brak/nieważny cookie również daje sukces.
- **Sukces — `200`:** `{"data": {"success": true}}`; cookie jest czyszczone.
- **Błędy:** `403 csrf_failed`, `429`.

#### `GET /api/auth/me` (#23)

- **Auth:** Bearer. **Sukces — `200`:** `{"data": {"user": {...}}}`
  (bezpieczna reprezentacja użytkownika, patrz niżej).
- **Błędy:** `401` (`unauthenticated`, `invalid_token`, `token_expired`,
  `session_revoked`, `session_expired`).

#### `POST /api/auth/forgot-password` (#25)

- **Auth:** brak. **Wejście (JSON):** `email`.
- **Sukces — `200`:** `{"data": {"success": true}}` po przyjęciu poprawnego
  żądania, również dla nieistniejącego konta.
- Odpowiedź potwierdza przyjęcie żądania, nie dostarczenie wiadomości.
- Wysyłka wiadomości odbywa się asynchronicznie.
- **Błędy:** `400 invalid_request`, `422 validation_failed`,
  `429 too_many_requests`, `500 internal_error`.

#### `POST /api/auth/reset-password` (#25)

- **Auth:** brak. **Wejście (JSON):** `email`, `token` (64 małe znaki
  szesnastkowe), `password` (15–128 znaków), `password_confirmation`
  (musi być identyczne z `password`).
- Obowiązują te same wymagania dotyczące nowego hasła co przy rejestracji.
- **Sukces — `200`:** `{"data": {"success": true}}`; sesje unieważnione,
  `auth_version` zwiększone, token wykorzystany, brak logowania.
- Nieprawidłowy format danych: `422 validation_failed`.
- Nieistniejące konto, nieprawidłowy, wykorzystany lub wygasły token
  o poprawnym formacie: `422 invalid_reset_token`.
- **Pozostałe błędy:** `400 invalid_request`, `429 too_many_requests`,
  `500 internal_error`.
- Odpowiedzi sukcesu obu endpointów zawierają `Cache-Control: no-store`.

#### `POST /api/auth/2fa/setup` (#26)

- **Auth:** Bearer + **aktualne hasło**. **Wejście:** `current_password`.
- **Sukces — `200`:** sekret/URI `otpauth` i kod QR generowany lokalnie;
  konfiguracja wygasa po 10 minutach.
- **Błędy:** `401 invalid_credentials` (błędne aktualne hasło; to nie jest
  utrata sesji — klient rozróżnia ten przypadek po `error.code`), `401`
  (brak/nieważny token), `409 two_factor_already_enabled`,
  `422 validation_failed`, `429`.

#### `POST /api/auth/2fa/confirm` (#26)

- **Auth:** Bearer. **Wejście:** `code` (6 cyfr).
- **Sukces — `200`:** aktywacja TOTP, 10 kodów odzyskiwania (jednorazowo
  w odpowiedzi), `auth_version` zwiększone (wcześniejsze sesje unieważnione).
- **Błędy:** `401 invalid_two_factor_code`, `409 two_factor_already_enabled`,
  `422 validation_failed`, `429`.

#### `POST /api/auth/2fa/verify` (#26)

- **Auth:** `challenge_token` (nie access JWT). **CSRF:** tak.
- **Wejście:** `challenge_token` oraz `code` albo `recovery_code`.
- **Sukces — `200`:** jak pomyślne logowanie
  (`two_factor_required: false`, `access_token`, … + refresh cookie).
- **Błędy:** `401 invalid_challenge`, `401 challenge_expired`,
  `401 invalid_two_factor_code`, `403 csrf_failed`, `422`, `429`.

#### `DELETE /api/auth/2fa` (#26)

- **Auth:** Bearer + ponowne potwierdzenie tożsamości: **aktualne hasło
  oraz kod TOTP albo kod odzyskiwania**.
- **Wejście (JSON w treści `DELETE`):** `current_password` oraz dokładnie
  jedno z: `code` (6 cyfr TOTP) albo `recovery_code`.
- **Sukces — `200`** `{"data": {"success": true}}`; `auth_version`
  zwiększone (wcześniejsze sesje unieważnione).
- **Błędy:** `401 invalid_credentials` (błędne hasło),
  `401 invalid_two_factor_code`, `401` (brak/nieważny token),
  `422 validation_failed`, `429`.

#### `POST /api/auth/2fa/recovery-codes` (#26)

- **Auth:** Bearer + ponowne potwierdzenie tożsamości: **aktualne hasło
  oraz kod TOTP albo kod odzyskiwania**.
- **Wejście:** `current_password` oraz dokładnie jedno z: `code`
  albo `recovery_code`.
- **Sukces — `200`:** nowy komplet 10 kodów (poprzednie przestają działać),
  pokazany jednorazowo.
- **Błędy:** `401 invalid_credentials`, `401 invalid_two_factor_code`,
  `401` (brak/nieważny token), `422 validation_failed`, `429`.

#### `GET /api/profile`, `PATCH /api/profile` (#30)

- **Auth:** Bearer; zawsze profil uwierzytelnionego użytkownika
  (brak identyfikatora w URL → brak dostępu do cudzych profili).
- **Odpowiedź `200` (GET i PATCH):**
  `{"data": {"user": {...}, "profile": {...}}}` — `user` to bezpieczna
  reprezentacja użytkownika, `profile` zawiera pola z `user_profiles`
  (bez `user_id`).
- **Pola możliwe do zmiany przez `PATCH`:** `name` oraz pola profilu:
  `diet_type`, `allergies`, `intolerances`, `food_preferences`,
  `food_restrictions`, `nutrition_goal`, `daily_calorie_target`,
  `protein_target_g`, `carbohydrate_target_g`, `fat_target_g`.
- **Pola niezmienialne:** `PATCH` **nie** zmienia `email`, `password`,
  `role`, `auth_version` ani `user_id`. Przesłanie któregokolwiek z nich
  (lub innego nieznanego pola) → `422 validation_failed` — pola nie są
  po cichu ignorowane. Zmiana adresu e-mail wymaga osobnego, bezpiecznego
  mechanizmu (poza M02).
- **Semantyka `PATCH` (częściowa aktualizacja):**

| Wartość w żądaniu | Znaczenie |
| --- | --- |
| pole pominięte | bez zmian |
| pole z wartością | ustawienie wartości (po walidacji) |
| `null` dla pola nullable (`diet_type`, `nutrition_goal`, `daily_calorie_target`, `protein_target_g`, `carbohydrate_target_g`, `fat_target_g`) | **wyczyszczenie** wartości (`NULL` w bazie) |
| `null` dla `name` lub kolekcji (`allergies`, `intolerances`, `food_preferences`, `food_restrictions`) | `422 validation_failed` (pole nie może być `null`) |
| `[]` dla kolekcji | **wyczyszczenie** kolekcji (pusta tablica) |
| `{}` (brak pól) | operacja bez zmian, `200` z aktualnym stanem |

  `name` nie może być pustym ciągiem. Kolekcje muszą być tablicami
  (nie obiektami); `daily_calorie_target` > 0, cele makroskładników ≥ 0
  (zgodnie z ograniczeniami w bazie).
- Walidacja domenowa (słowniki wartości, limity) i implementacja — zakres #30.

#### Zadania (`/api/tasks`) po #24

- `POST /api/tasks`, `GET /api/tasks/{id}` wymagają Bearer; właściciel
  ustalany z uwierzytelnionego użytkownika. Cudze zadanie lub zadanie bez
  właściciela → `404 not_found`. Zachowanie semantyki z M01
  (`GET` zawsze 200 dla znalezionego zadania, także `failed`).
- **Błędy `POST /api/tasks`:** `401` (`unauthenticated`, `invalid_token`,
  `token_expired`, `session_revoked`, `session_expired`; sprawdzane przed
  walidacją), `422 validation_failed`, `429 too_many_requests`.
- **Błędy `GET /api/tasks/{id}`:** `401` (jak wyżej), `404 not_found` (zadanie
  nieistniejące, cudze, bez właściciela lub niepoprawny identyfikator —
  identyczna odpowiedź), `429 too_many_requests`.
- `POST` zwraca `202` z `{"data": {"id", "status"}}` (jak w M01).

## Katalog kodów błędów

| HTTP | `error.code` | Znaczenie | Stan |
| --- | --- | --- | --- |
| 400 | `invalid_request` | Nieprawidłowe żądanie (np. niepoprawny JSON) | zaimplementowany [#23] |
| 401 | `unauthenticated` | Brak uwierzytelnienia | zaimplementowany [#23] |
| 401 | `invalid_credentials` | Zły e-mail lub hasło | zaimplementowany [#23] |
| 401 | `invalid_token` | Nieprawidłowy access JWT | zaimplementowany [#23] |
| 401 | `token_expired` | Access JWT wygasł | zaimplementowany [#23] |
| 401 | `session_revoked` | Sesja unieważniona | zaimplementowany [#23] |
| 401 | `session_expired` | Sesja wygasła | zaimplementowany [#23] |
| 401 | `invalid_refresh_token` | Nieprawidłowy refresh token | zaimplementowany [#23] |
| 401 | `refresh_token_reused` | Ponowne użycie refresh tokena; sesja unieważniona | zaimplementowany [#23] |
| 401 | `invalid_challenge` | Nieprawidłowy challenge TOTP | planowany [#26] |
| 401 | `challenge_expired` | Challenge TOTP wygasł | planowany [#26] |
| 401 | `invalid_two_factor_code` | Zły kod TOTP lub odzyskiwania | planowany [#26] |
| 403 | `forbidden` | Brak uprawnień (np. Gate `access-admin`) | zaimplementowany [#23], Policies i Gates [#24] |
| 403 | `csrf_failed` | Nieudana kontrola CSRF | zaimplementowany [#23] |
| 404 | `not_found` | Nieznana trasa lub zasób, także cudzy zasób prywatny (ta sama odpowiedź) | zaimplementowany [M01], odmowy Policies [#24] |
| 405 | `method_not_allowed` | Metoda niedozwolona | zaimplementowany [M01] |
| 409 | `two_factor_already_enabled` | TOTP już aktywne | planowany [#26] |
| 422 | `validation_failed` | Błąd walidacji (z `error.details`) | zaimplementowany [M01] |
| 422 | `invalid_reset_token` | Nieprawidłowy, wykorzystany lub wygasły token resetu albo nieistniejące konto | zaimplementowany [#25] |
| 429 | `too_many_requests` | Limit żądań (z `Retry-After`) | zaimplementowany [#23] |
| 500 | `internal_error` | Nieoczekiwany błąd | zaimplementowany [M01] |
| 502 | `upstream_error` | Błąd usługi Python | zaimplementowany [M01] |
| 503 | `upstream_unavailable` | Usługa Python niedostępna | zaimplementowany [M01] |
| 504 | `upstream_timeout` | Przekroczony limit czasu usługi Python | zaimplementowany [M01] |

Wspólny format błędów API jest obsługiwany przez
`backend/bootstrap/app.php`, middleware oraz kontrolery uwierzytelniania.
Odpowiedzi zachowują wymagane nagłówki HTTP, w szczególności
`WWW-Authenticate` i `Retry-After`.

Szczegóły komunikacji z frontendem opisano w
[service-communication.md](service-communication.md).

## Rate limiting

Limity są **centralnie konfigurowalne** (jedno miejsce konfiguracji
w #23; wartości nie są „zaszyte” w trasach). Przekroczenie limitu daje
`429 too_many_requests` z nagłówkiem `Retry-After`. Poniższe wartości są
**początkowymi ustawieniami** i można je zmieniać konfiguracją bez zmiany
kodu.

### Implementacja #23

- Konfiguracja limitów: `backend/config/security.php`.
- Definicje limiterów: `App\Services\Auth\AuthRateLimits`.
- Middleware: `App\Http\Middleware\ThrottleAuthRequests`.
- Mechanizm limitowania wykorzystuje Laravel Rate Limiter.
- Środowisko Docker Compose wykorzystuje współdzielony cache PostgreSQL.
- Limity logowania uwzględniają znormalizowany e-mail i adres IP.
- Klucze limitów nie zawierają surowych adresów e-mail ani tokenów.
- Limit refresh jest przypisany do sesji, a nie pojedynczego tokena.
- Nieznane refresh tokeny podlegają zastępczemu limitowi według IP.
- Limiter `authenticated-api` jest uruchamiany po `AuthenticateJwt`.
- Odpowiedź 429 zawiera kod `too_many_requests` i nagłówek `Retry-After`.
- Limiter `tasks-create` (#24) jest kluczowany użytkownikiem
  (`user:<id>`), a nie adresem IP, i działa po `AuthenticateJwt`.
  Konfiguracja: `security.rate_limits.tasks_create`.
- **Stan implementacji [#25]:** limity resetowania hasła są zdefiniowane
  w `AuthRateLimits` oraz `config/security.php`:
  - `auth-forgot-password`: 3 / godzinę na znormalizowany adres e-mail
    oraz 10 / godzinę na IP (`forgot_password`, `forgot_password_ip`).
  - `auth-reset-password`: 5 / 15 minut na znormalizowany adres e-mail
    połączony z IP (`reset_password`).
  - Adresy e-mail są hashowane SHA-256 w kluczach rate limitingu.
  - Limity działają niezależnie od istnienia konta.
  - Dodatkowo Password Broker ogranicza generowanie kolejnego tokena
    dla użytkownika do jednego na 60 sekund.
- Limity endpointów TOTP pozostają w zakresie #26.
- **Znane ryzyko (do uzgodnienia z frontendem, #29):** demonstracyjny polling
  `useTaskPolling.ts` odpytuje `GET /api/tasks/{id}` co ok. 1 s, a limit
  dla tego endpointu wynosi 60 / minutę na użytkownika, więc długo trwające
  zadanie może wyczerpać limit.

| Grupa | Endpointy | Klucz limitu | Limit początkowy |
| --- | --- | --- | --- |
| Logowanie | `POST /api/auth/login` | e-mail + IP | 5 / minutę |
| Logowanie (IP) | `POST /api/auth/login` | IP | 30 / minutę |
| Rejestracja | `POST /api/auth/register` | IP | 5 / 15 minut |
| Odnowienie tokena | `POST /api/auth/refresh` | sesja (`sid`) | 30 / minutę |
| Wylogowanie | `POST /api/auth/logout` | IP | 30 / minutę |
| Reset hasła — żądanie | `POST /api/auth/forgot-password` | e-mail | 3 / godzinę |
| Reset hasła — żądanie (IP) | `POST /api/auth/forgot-password` | IP | 10 / godzinę |
| Reset hasła — wykonanie | `POST /api/auth/reset-password` | konto + IP | 5 / 15 minut |
| TOTP — limit dodatkowy | `POST /api/auth/2fa/verify` | użytkownik | 10 / minutę |
| Drugi etap logowania (challenge) | `POST /api/auth/2fa/verify` | `auth_challenges.attempts` | 5 prób na challenge |
| Operacje TOTP wymagające uwierzytelnienia | `2fa/setup`, `2fa/confirm`, `DELETE 2fa`, `2fa/recovery-codes` | użytkownik | 5 / minutę |
| Tworzenie zadań | `POST /api/tasks` | użytkownik | 10 / minutę |
| Pozostałe chronione API | m.in. `/api/auth/me`, `/api/profile`, `GET /api/tasks/{id}` | użytkownik | 60 / minutę |

Zasady:

- **Właściwy klucz limitowania ma znaczenie.** Limit na IP nie zastępuje
  limitu na użytkownika lub sesję: limity z kluczem użytkownika albo
  sesji (`refresh`, `2fa/verify`, tworzenie zadań, operacje TOTP) liczy się
  po tożsamości z uwierzytelnienia, a nie po adresie IP.
- Limity per e-mail liczą się po **znormalizowanym** adresie i nie ujawniają,
  czy konto istnieje.
- Po wyczerpaniu 5 prób challenge jest unieważniany (`invalid_challenge`),
  a użytkownik loguje się od nowa.
- Limity nie zastępują blokad jednorazowych tokenów — te chronią
  atomowe, warunkowe operacje w bazie.

## Standardy bezpieczeństwa

- Wszystkie daty i znaczniki czasu przechowujemy w **UTC**.
- Parametry bezpieczeństwa (czasy życia tokenów, limity, trusted origins)
  i **rate limiting** są **centralnie konfigurowalne**.
- Operacje na jednorazowych tokenach i kodach (refresh, reset hasła, TOTP,
  recovery codes, challenge) muszą być **odporne na race conditions**
  (atomowe, warunkowe aktualizacje — wzorzec już stosowany dla `TaskRun`).
- **Sekrety, hasła, tokeny i kody nie są zapisywane w logach.**
- Raportowanie wyjątków bazodanowych oraz nieoczekiwanych wyjątków
  endpointów `api/auth/*` wykorzystuje bezpieczny komunikat i typ
  wyjątku, bez surowych komunikatów, parametrów SQL i stack trace.
- Mechanizm raportowania jest skonfigurowany w `backend/bootstrap/app.php`
  i objęty testami automatycznymi.
- Preferujemy **API Resources** do jawnej serializacji danych (zamiast
  zwracania modeli).
- Nie stosujemy własnych procedur składowanych, funkcji bazodanowych ani
  triggerów (integralność = `CHECK`, `UNIQUE`, `FOREIGN KEY`).
- Konfiguracja repozytorium nie zawiera poufnych danych (`.env.example` ma
  puste lub przykładowe wartości; rzeczywiste `.env` nie są commitowane).
- Zachowujemy zgodność z wymaganiami AI2, ISI i dotychczasową architekturą.
- Wszystkie treści przeznaczone bezpośrednio dla użytkownika, w tym
  interfejs aplikacji, komunikaty, powiadomienia i wiadomości e-mail,
  są przygotowywane w języku polskim.
- Nazwy klas, metod, zmiennych, komentarze techniczne i kody błędów REST API
  pozostają w języku angielskim.
- Frontend odpowiada za lokalizację komunikatów API na podstawie
  `error.code` oraz szczegółów walidacji. Surowe komunikaty techniczne
  backendu nie są bezpośrednio prezentowane użytkownikowi.
