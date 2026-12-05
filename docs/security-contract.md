# Kontrakt bezpieczeństwa (Core Data Model & Security Contract v1.0)

Dokument jest samodzielnym źródłem informacji o zatwierdzonych decyzjach
bezpieczeństwa dla M02 (Core & Security). Model danych opisuje
[core-data-model.md](core-data-model.md).

> **Jak czytać ten dokument.** Kontrakt opisuje stan **docelowy** M02.
> W ramach #22 zaimplementowano wyłącznie model danych (`role`,
> `auth_version`, profil, normalizację e-mail). Wszystko pozostałe
> (JWT, sesje, CSRF, TOTP, reset hasła, Policies) jest zaimplementowane
> w kolejnych Issues. Znacznik **[M01]** oznacza zachowanie istniejące,
> **[#N]** — zachowanie, które wprowadzi Issue o tym numerze.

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
  `auth_version` (z JWT/sesji z wartością w `users`).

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

### Docelowe tabele (implementowane w #23 — **jeszcze nie istnieją**)

`auth_sessions`: `id` UUID PK, `user_id` FK (indeks), `auth_version`,
`created_at`, `expires_at`, `last_refreshed_at`, `revoked_at`,
`revocation_reason`.

`auth_refresh_tokens`: `id` BIGINT PK, `session_id` UUID FK (indeks),
`token_hash` CHAR(64) UNIQUE, `created_at`, `used_at`. Częściowy indeks
unikalny zapewnia **maksymalnie jeden niewykorzystany token na sesję**
(`UNIQUE (session_id) WHERE used_at IS NULL`).

## Hasła

- Długość: **minimum 15, maksimum 128 znaków**.
- **Bez** sztucznych wymagań dotyczących znaków specjalnych.
- **Bez cichego obcinania** haseł (zbyt długie hasło jest odrzucane
  błędem walidacji).
- Preferowany algorytm: **Argon2id**, po sprawdzeniu kompatybilności i z
  zachowaniem obsługi istniejących hashy (decyzja i konfiguracja w #23).
- **Stan obecny [M01/#22]:** model `User` rzutuje `password` na `hashed`
  (domyślny sterownik Laravela — bcrypt). Aplikacja nie ma własnego
  `config/hashing.php`, ale Laravel 13 dostarcza domyślną konfigurację
  hashowania na poziomie frameworka
  (`vendor/laravel/framework/config/hashing.php`), która jest scalana z
  konfiguracją aplikacji. Dlatego `BCRYPT_ROUNDS` **działa**: domyślnie
  12 rund, a `phpunit.xml` ustawia `BCRYPT_ROUNDS=4` dla testów
  (zweryfikowane: `config('hashing.bcrypt.rounds')` zwraca 12, a po
  `BCRYPT_ROUNDS=4` — 4). Sterownik można zmienić zmienną `HASH_DRIVER`
  (`argon2id`); wybór i parametry Argon2id to zakres #23.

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
- **Stan obecny [M01]:** `backend/config/cors.php` dopuszcza jeden origin
  (`FRONTEND_URL`), metody `GET`, `POST`, `OPTIONS`, nagłówki `Accept`
  i `Content-Type`, bez poświadczeń (opis w
  [service-communication.md](service-communication.md#cors)).
- **Do zrobienia w #23/#24:** dodanie `Authorization` i `X-MealMind-CSRF`
  do dozwolonych nagłówków, metod `PATCH` i `DELETE` (endpointy `/api/profile`,
  `/api/auth/2fa`) oraz `supports_credentials` dla cookie `mealmind_refresh`
  (przy wspólnym originie frontendu i API może nie być potrzebne).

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

## Resetowanie hasła (#25)

- Wykorzystujemy istniejący **Laravel Password Broker** i tabelę
  `password_reset_tokens` [M01].
- Token ważny **30 minut** (obecna konfiguracja `auth.passwords.users.expire`
  to 60 minut — do zmiany w #25).
- **Jednorazowość odporna na równoczesne żądania.**
- Brak ujawniania, czy konto istnieje (identyczna odpowiedź dla znanego
  i nieznanego adresu).
- Po resecie: **unieważnienie wszystkich wcześniejszych sesji** i
  **zwiększenie `auth_version`**; **brak automatycznego logowania**.
- Reset hasła **nie wyłącza TOTP**.
- Mailpit służy do lokalnego testowania wiadomości.
- Pełna weryfikacja adresów e-mail pozostaje **poza M02**. Zmiana adresu
  e-mail wymaga osobnego, bezpiecznego mechanizmu i nie jest częścią
  podstawowej edycji profilu.
- Adresy w `password_reset_tokens` (klucz główny `email`) są znormalizowane
  tak samo jak `users.email` (małe litery, bez spacji).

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
| POST | `/api/tasks` | #24 (zabezpieczenie) | istnieje [M01], bez uwierzytelniania |
| GET | `/api/tasks/{id}` | #24 (zabezpieczenie) | istnieje [M01], bez uwierzytelniania |
| POST | `/api/auth/register` | #23 | planowany |
| POST | `/api/auth/login` | #23 | planowany |
| POST | `/api/auth/refresh` | #23 | planowany |
| POST | `/api/auth/logout` | #23 | planowany |
| GET | `/api/auth/me` | #23 | planowany |
| POST | `/api/auth/forgot-password` | #25 | planowany |
| POST | `/api/auth/reset-password` | #25 | planowany |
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
- **Błędy:** `422 validation_failed` (m.in. zajęty e-mail — komunikat nie
  powinien ułatwiać enumeracji kont; decyzja szczegółowa w #23),
  `429`.

#### `POST /api/auth/login` (#23)

- **Auth:** brak. **CSRF:** tak.
- **Wejście:** `email`, `password`.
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

- **Auth:** brak. **Wejście:** `email`.
- **Sukces — `200`:** `{"data": {"success": true}}` zawsze, także dla
  nieistniejącego konta.
- **Błędy:** `422 validation_failed` (zły format), `429`.

#### `POST /api/auth/reset-password` (#25)

- **Auth:** brak. **Wejście:** `email`, `token`, `password` (15–128 znaków),
  `password_confirmation` (musi być identyczne z `password`).
- **Sukces — `200`:** `{"data": {"success": true}}`; sesje unieważnione,
  `auth_version` zwiększone, brak logowania.
- **Błędy:** `422 invalid_reset_token`, `422 validation_failed`, `429`.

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

## Katalog kodów błędów

| HTTP | `error.code` | Znaczenie | Stan |
| --- | --- | --- | --- |
| 400 | `invalid_request` | Nieprawidłowe żądanie (np. niepoprawny JSON) | planowany |
| 401 | `unauthenticated` | Brak uwierzytelnienia | planowany |
| 401 | `invalid_credentials` | Zły e-mail lub hasło | planowany |
| 401 | `invalid_token` | Nieprawidłowy access JWT | planowany |
| 401 | `token_expired` | Access JWT wygasł | planowany |
| 401 | `session_revoked` | Sesja unieważniona | planowany |
| 401 | `session_expired` | Sesja przekroczyła 7 dni | planowany |
| 401 | `invalid_refresh_token` | Nieprawidłowy refresh token | planowany |
| 401 | `refresh_token_reused` | Ponowne użycie refresh tokena; sesja unieważniona | planowany |
| 401 | `invalid_challenge` | Nieprawidłowy challenge TOTP | planowany |
| 401 | `challenge_expired` | Challenge TOTP wygasł | planowany |
| 401 | `invalid_two_factor_code` | Zły kod TOTP lub odzyskiwania | planowany |
| 403 | `forbidden` | Brak uprawnień | planowany |
| 403 | `csrf_failed` | Nieudana kontrola CSRF | planowany |
| 404 | `not_found` | Nieznana trasa lub zasób (także cudzy zasób prywatny) | zaimplementowany [M01] |
| 405 | `method_not_allowed` | Metoda niedozwolona | zaimplementowany [M01] |
| 409 | `two_factor_already_enabled` | TOTP już aktywne | planowany |
| 422 | `validation_failed` | Błąd walidacji (z `error.details`) | zaimplementowany [M01] |
| 422 | `invalid_reset_token` | Nieprawidłowy lub zużyty token resetu | planowany |
| 429 | `too_many_requests` | Limit żądań (z `Retry-After`) | planowany |
| 500 | `internal_error` | Nieoczekiwany błąd | zaimplementowany [M01] |
| 502 | `upstream_error` | Błąd usługi Python | zaimplementowany [M01] |
| 503 | `upstream_unavailable` | Usługa Python niedostępna | zaimplementowany [M01] |
| 504 | `upstream_timeout` | Przekroczony limit czasu usługi Python | zaimplementowany [M01] |

Aktualny stan implementacji obsługi błędów (kody 401, 403, 429 nie są jeszcze
mapowane na format `{"error": …}`) opisuje
[service-communication.md](service-communication.md#kody-błędów);
rozszerzenie `backend/bootstrap/app.php` jest częścią #23/#24.

## Rate limiting

Limity są **centralnie konfigurowalne** (jedno miejsce konfiguracji
w #23; wartości nie są „zaszyte” w trasach). Przekroczenie limitu daje
`429 too_many_requests` z nagłówkiem `Retry-After`. Poniższe wartości są
**początkowymi ustawieniami** i można je zmieniać konfiguracją bez zmiany
kodu.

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
- Preferujemy **API Resources** do jawnej serializacji danych (zamiast
  zwracania modeli).
- Nie stosujemy własnych procedur składowanych, funkcji bazodanowych ani
  triggerów (integralność = `CHECK`, `UNIQUE`, `FOREIGN KEY`).
- Konfiguracja repozytorium nie zawiera poufnych danych (`.env.example` ma
  puste lub przykładowe wartości; rzeczywiste `.env` nie są commitowane).
- Zachowujemy zgodność z wymaganiami AI2, ISI i dotychczasową architekturą.
