# MealMind — Backend

Backend REST API aplikacji MealMind zbudowany w Laravel 13.x.

Opis projektu znajduje się w głównym [README.md](../README.md),
a zasady współpracy w [CONTRIBUTING.md](../CONTRIBUTING.md).

## Stan komponentu

Przygotowano szkielet aplikacji Laravel, endpoint kontrolny
`GET /api/health`, połączenie z PostgreSQL, konfigurację bazy
testowej oraz środowisko Docker Compose.

Skonfigurowano komunikację z frontendem: CORS ograniczony do
jednego dozwolonego originu, ujednolicony format odpowiedzi API
(sukces/błąd) oraz demonstracyjny endpoint `GET /api/status`.
Szczegóły opisano w [docs/service-communication.md](../docs/service-communication.md).

Skonfigurowano komunikację z usługą Python oraz asynchroniczne
przetwarzanie zadań: klient `App\Services\PythonServiceClient`,
kolejkowany `App\Jobs\RunEchoTask` z ponowieniami i backoffem oraz
endpointy `POST /api/tasks` i `GET /api/tasks/{id}`. Szczegóły
kontraktu opisano w
[docs/service-communication.md](../docs/service-communication.md).

Zaimplementowano podstawowy model danych użytkownika i profilu (#22)
oraz uwierzytelnianie JWT (#23): rejestrację, logowanie, odnowienie
sesji, wylogowanie, endpoint aktualnego użytkownika, rotację refresh
tokenów, wykrywanie replay, CSRF i rate limiting.

Wprowadzono autoryzację zasobów (#24): Laravel Policies i Gates,
kontrolę własności zadań asynchronicznych oraz zabezpieczenie
`POST /api/tasks` i `GET /api/tasks/{id}` (Bearer JWT, limit tworzenia
zadań).

Zaimplementowano resetowanie hasła (#25) z wykorzystaniem Laravel
Password Broker, asynchronicznej wysyłki wiadomości e-mail, Mailpit,
jednorazowych tokenów oraz atomowego unieważniania sesji JWT.

Zaimplementowano drugi składnik uwierzytelniania TOTP (#26): konfigurację
i aktywację TOTP, dwuetapowe logowanie z challenge, kody odzyskiwania,
wyłączanie TOTP oraz ochronę przed ponownym użyciem kodów.

Zaimplementowano zarządzanie profilem użytkownika i preferencjami
żywieniowymi (#30): endpointy `GET /api/profile` i `PATCH /api/profile`,
walidację domenową z odrzucaniem nieznanych i niedozwolonych pól,
transakcyjną aktualizację nazwy i profilu oraz dokumentację OpenAPI.

Zaimplementowano centralny katalog produktów (#45): API odczytu dla
zalogowanych, zarządzanie dla administratora oraz komendę
`php artisan ingredients:import-usda`. Kontrakt i sposób importu opisuje
[docs/ingredient-catalog.md](../docs/ingredient-catalog.md).

Zaimplementowano wspólny mechanizm jednostek miary, konwersji ilości
i skalowania porcji (#46) wraz z seederem słownika jednostek:

```powershell
docker compose exec backend php artisan db:seed --class=UnitSeeder
```

Kontrakt dla pozostałych modułów opisuje
[docs/unit-conversion.md](../docs/unit-conversion.md).

Pozostałe funkcjonalności biznesowe należą do kolejnych zadań.

## Wymagania

- PHP `~8.5.0`.
- Composer 2.x.
- PostgreSQL 18.
- Rozszerzenia PHP wymagane przez Laravel i jego zależności,
  w tym `pdo_pgsql`, `intl` oraz `pcntl` dla obsługi kolejki
  w środowisku Linux.

Wymagane środowisko uruchomieniowe jest przygotowywane
automatycznie podczas budowania obrazu Docker.

Lokalna instalacja PHP, Composer, Node.js i npm nie jest
wymagana do uruchomienia backendu w Dockerze.

## Uruchomienie w Dockerze

Pierwszą inicjalizację należy wykonać zgodnie z instrukcją
w głównym [README.md](../README.md).

Standardowe uruchomienie środowiska:

```bash
docker compose up -d
```

Backend jest dostępny pod adresem:

http://localhost:8000

Podgląd logów:

```bash
docker compose logs -f backend
```

## Konfiguracja środowiska

Docker Compose korzysta z głównego pliku `.env` projektu.

Plik `backend/.env.example` pozostaje wzorcem konfiguracji
na potrzeby uruchamiania Laravel poza Dockerem.

Szczegóły konfiguracji PostgreSQL opisano
w [docs/database.md](../docs/database.md).

### CORS

Zmienna `FRONTEND_URL` (domyślnie `http://localhost:5173`)
określa jedyny dozwolony origin dla żądań `api/*`, zgodnie
z konfiguracją w `backend/config/cors.php`.

Po zmianie `FRONTEND_URL` w głównym pliku `.env` należy odtworzyć
kontenery, aby Docker Compose przekazał nowe zmienne środowiskowe:

```bash
docker compose up -d --force-recreate backend queue-worker
```

### JWT i bezpieczeństwo

Wymagane zmienne w głównym pliku `.env`:

| Zmienna | Wartość domyślna / opis |
| --- | --- |
| `JWT_SECRET` | 32 losowe bajty zapisane jako 64 małe znaki szesnastkowe |
| `JWT_ACCESS_TTL_SECONDS` | `900` |
| `AUTH_SESSION_TTL_SECONDS` | `604800` |
| `ARGON_MEMORY` | `65536` |
| `ARGON_TIME` | `4` |
| `ARGON_THREADS` | `1` |

Własny sekret JWT można wygenerować w PowerShellu:

```powershell
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$bytes = New-Object byte[] 32
$rng.GetBytes($bytes)
$secret = -join ($bytes | ForEach-Object { $_.ToString("x2") })
$rng.Dispose()
Set-Clipboard -Value $secret
Remove-Variable secret, bytes, rng
```

Wygenerowany sekret należy wkleić jako wartość `JWT_SECRET`
w lokalnym pliku `.env`, a następnie wyczyścić schowek.
Nie wolno commitować rzeczywistego sekretu ani udostępniać go w logach.

Sekret JWT musi być niezależny od `APP_KEY`.

Po zmianie konfiguracji środowiskowej:

```bash
docker compose up -d --force-recreate backend queue-worker
```

### Endpointy uwierzytelniania

| Metoda | Endpoint | Uwierzytelnianie |
| --- | --- | --- |
| POST | `/api/auth/register` | publiczny |
| POST | `/api/auth/login` | e-mail, hasło, CSRF |
| POST | `/api/auth/refresh` | refresh cookie, CSRF |
| POST | `/api/auth/logout` | refresh cookie, CSRF |
| POST | `/api/auth/forgot-password` | publiczny |
| POST | `/api/auth/reset-password` | publiczny, token resetujący |
| GET | `/api/auth/me` | Bearer JWT |
| POST | `/api/auth/2fa/setup` | Bearer JWT, aktualne hasło |
| POST | `/api/auth/2fa/confirm` | Bearer JWT, kod TOTP |
| POST | `/api/auth/2fa/verify` | `challenge_token`, CSRF |
| DELETE | `/api/auth/2fa` | Bearer JWT, hasło + kod TOTP/odzyskiwania |
| POST | `/api/auth/2fa/recovery-codes` | Bearer JWT, hasło + kod TOTP/odzyskiwania |

Szczegółowe formaty żądań, odpowiedzi, błędów oraz limity opisano
w [kontrakcie bezpieczeństwa](../docs/security-contract.md).

Chronione endpointy korzystają z middleware `AuthenticateJwt`.
Aktualny użytkownik jest dostępny przez `Auth::user()` oraz
`$request->user()`. Middleware `ThrottleAuthRequests` zapewnia
limitowanie żądań zgodne z centralną konfiguracją.

### Autoryzacja zasobów i zadania (#24)

| Metoda | Endpoint | Uwierzytelnianie | Limit |
| --- | --- | --- | --- |
| POST | `/api/tasks` | Bearer JWT | 10 / minutę na użytkownika |
| GET | `/api/tasks/{id}` | Bearer JWT, tylko właściciel | 60 / minutę na użytkownika |

- Kontrola własności: `App\Policies\TaskRunPolicy`; kontroler wywołuje
  `Gate::authorize('view', $task)`. Cudze zadanie, zadanie bez właściciela i
  nieistniejący UUID zwracają identyczne `404 not_found`.
- Administrator **nie omija** Policies (brak `Gate::before`). Jedyną jawną
  zdolnością administracyjną jest Gate `access-admin`.
- Właściciela zadania ustala `$request->user()`, nigdy treść żądania.
  Historyczne zadania z M01 mają `user_id = NULL` i są niedostępne przez API.
- Limit tworzenia zadań: `config/security.php` → `rate_limits.tasks_create`.
- `AuthenticateJwt` i `ThrottleAuthRequests` wykonują się przed
  route-model binding (priorytet w `bootstrap/app.php`) — dlatego zmiana
  tego pliku wymaga przebudowy obrazu (patrz „Automatyczne odświeżanie
  kodu”).

Testy autoryzacji i izolacji danych:

```bash
docker compose exec backend php artisan test --filter='AuthorizationPolicyTest|TaskAuthorizationTest|TaskRunMigrationTest|TaskApiTest'
```

Zasady opisuje [kontrakt bezpieczeństwa](../docs/security-contract.md#autoryzacja-24).

### Profil użytkownika i preferencje żywieniowe (#30)

| Metoda | Endpoint | Uwierzytelnianie | Limit |
| --- | --- | --- | --- |
| GET | `/api/profile` | Bearer JWT | 60 / minutę na użytkownika (`authenticated-api`) |
| PATCH | `/api/profile` | Bearer JWT | 60 / minutę na użytkownika (`authenticated-api`) |

- Właściciel profilu jest ustalany wyłącznie z `$request->user()` — brak
  identyfikatora w URL i brak administracyjnego dostępu do cudzych profili.
- `UpdateProfileRequest` dekoduje surowy JSON (rozróżniając `{}` od `[]`
  w kolekcjach), odrzuca wszystkie nieznane i niedozwolone pola (`role`,
  `user_id`, `email`, `password`, `auth_version` itp.) z kodem `422
  validation_failed` oraz zachowuje semantykę `PATCH` (pominięte pole bez
  zmian, `null` czyści pola nullable, `[]` czyści kolekcje, `0` jest
  poprawną wartością makroskładnika, `{}` to bezpieczny no-op).
- `ProfileService` zapisuje jednoczesną zmianę `users.name` i pól
  `user_profiles` w jednej transakcji bez zmiany `auth_version` i bez
  unieważniania sesji; `ProfileController` zwraca `UserResource` +
  `UserProfileResource` (bez `user_id`, makroskładniki jako liczby JSON
  lub `null`) z nagłówkiem `Cache-Control: no-store`.

Testy profilu i preferencji:

```bash
docker compose exec backend php artisan test --filter='ProfileApiTest|UserProfileTest|UserFactoryAndSeederTest'
```

## Resetowanie hasła i poczta elektroniczna (#25)

Backend wykorzystuje Laravel Password Broker oraz istniejącą tabelę
`password_reset_tokens`. Resetowanie hasła nie wymaga dodatkowych migracji.

### Konfiguracja SMTP

Zmienne środowiskowe w głównym pliku `.env`:

| Zmienna | Domyślna wartość lokalna |
| --- | --- |
| `MAIL_MAILER` | `smtp` |
| `MAIL_SCHEME` | `null` |
| `MAIL_HOST` | `mailpit` |
| `MAIL_PORT` | `1025` |
| `MAIL_USERNAME` | `null` |
| `MAIL_PASSWORD` | `null` |
| `MAIL_FROM_ADDRESS` | `no-reply@mealmind.test` |
| `MAIL_FROM_NAME` | `MealMind` |
| `MAIL_TIMEOUT` | `10` |

Docker Compose przekazuje konfigurację poczty zarówno do backendu,
jak i do queue-workera.

Po zmianie zmiennych środowiskowych należy ponownie utworzyć
odpowiednie kontenery:

```bash
docker compose up -d --force-recreate backend queue-worker
```

W środowisku wdrożeniowym należy skonfigurować rzeczywisty serwer SMTP,
bezpieczny transport oraz zaufany adres HTTPS frontendu.
Rzeczywiste dane dostępowe SMTP nie mogą znajdować się w repozytorium.

Resetowanie hasła nie dopuszcza transportu `log`. Testy automatyczne
korzystają z transportu `array`.

### Mailpit

Mailpit przechwytuje wiadomości wysyłane przez lokalne środowisko
deweloperskie bez dostarczania ich do rzeczywistych skrzynek pocztowych.

- Obraz: `axllent/mailpit:v1.34.1`.
- SMTP: `mailpit:1025` (wewnętrzna sieć Docker).
- Interfejs WWW: http://localhost:8025.
- Port SMTP nie jest publikowany na hoście.
- Interfejs WWW jest publikowany wyłącznie na `127.0.0.1`.
- Wiadomości mogą zawierać aktywne tokeny resetowania hasła.
  Mailpit nie powinien być udostępniany publicznie.

Uruchomienie usługi:

```bash
docker compose up -d mailpit
```

Podczas uruchamiania całego środowiska Mailpit startuje automatycznie.
Wysyłka wiadomości wymaga również działającego queue-workera.

### Endpointy

- `POST /api/auth/forgot-password` — inicjowanie resetowania hasła.
- `POST /api/auth/reset-password` — ustawienie nowego hasła.

Token resetujący jest ważny przez 30 minut. Poprawne wykorzystanie
tokena zmienia hasło, unieważnia wszystkie wcześniejsze sesje JWT,
zwiększa `auth_version` i usuwa token w jednej transakcji.

Wiadomość resetująca jest przygotowana w języku polskim, a odnośnik
jest generowany na podstawie zaufanej konfiguracji `FRONTEND_URL`.

Szczegółowy kontrakt endpointów, format odnośnika oraz wymagania
integracji frontendowej opisuje
[kontrakt bezpieczeństwa](../docs/security-contract.md#resetowanie-hasła-25).

### Czyszczenie wygasłych tokenów

```bash
docker compose exec backend php artisan auth:clear-resets users
```

Polecenie usuwa wygasłe rekordy bez naruszania ważnych tokenów.
Wygasłe tokeny są odrzucane również przed ich fizycznym usunięciem.

W środowisku wdrożeniowym należy skonfigurować cykliczne uruchamianie
tego polecenia. Lokalny Docker Compose nie posiada obecnie osobnego
kontenera schedulera.

### Testy resetowania hasła

```bash
docker compose exec backend php artisan test --filter='ForgotPasswordTest|ResetPasswordTest|PasswordResetSecurityTest|PasswordResetConcurrencyTest'
```

Testy obejmują generowanie i hashowanie tokenów, normalizację danych,
walidację, limity żądań, ochronę przed enumeracją kont, wygasanie,
jednorazowość tokenów, unieważnianie sesji, rollback, szyfrowanie
payloadu kolejki oraz bezpieczną obsługę awarii SMTP.

Równoczesne wykorzystanie tokena jest testowane na PostgreSQL
za pomocą dwóch niezależnych procesów PHP.

## TOTP — drugi składnik uwierzytelniania (#26)

Biblioteka: `spomky-labs/otphp`. Kontrakt endpointów, kody błędów,
transakcje i kolejność blokad opisuje
[kontrakt bezpieczeństwa](../docs/security-contract.md#totp-26), a tabele
[model danych](../docs/core-data-model.md#totp-26).

### Konfiguracja

Parametry są w `config/security.php` (bez zmiennych środowiskowych):

| Klucz | Wartość |
| --- | --- |
| `two_factor.issuer` | `MealMind` |
| `two_factor.digits` / `period_seconds` / `window_steps` | `6` / `30` / `1` (kroki N-1, N, N+1) |
| `two_factor.secret_bytes` | `20` (160 bitów, Base32 bez paddingu) |
| `two_factor.setup_ttl_seconds` | `600` |
| `two_factor.challenge_ttl_seconds` | `300` |
| `two_factor.recovery_codes_count` / `recovery_code_bytes` | `10` / `16` |
| `rate_limits.two_factor_manage` | 5 / minutę na użytkownika (setup, confirm, DELETE, recovery-codes) |
| `rate_limits.two_factor_verify` | 10 / minutę na użytkownika (wszystkie jego challenge) |

### Sekrety TOTP a `APP_KEY`

Sekret TOTP jest zapisany w `user_two_factors.secret` zaszyfrowany kluczem
`APP_KEY` (cast `encrypted`).

- **Utrata `APP_KEY`** oznacza, że sekretów nie da się odszyfrować:
  kod TOTP jest odrzucany jako `401 invalid_two_factor_code` (w logu
  ostrzeżenie `TOTP secret could not be decrypted.` z samym `user_id`),
  a użytkownik może się zalogować tylko kodem odzyskiwania i powinien
  ponownie skonfigurować TOTP.
- **Rotacja `APP_KEY`:** poprzedni klucz trzeba podać w `APP_PREVIOUS_KEYS`
  (lista po przecinku), inaczej istniejące sekrety staną się nieczytelne.
  Laravel odszyfrowuje wtedy starym kluczem, ale **nie** szyfruje wartości
  ponownie nowym kluczem — stary klucz musi pozostać w `APP_PREVIOUS_KEYS`.
  `docker-compose.yaml` nie przekazuje obecnie tej zmiennej do kontenerów.
- Sekret, `otpauth_uri`, kody TOTP, kody odzyskiwania i `challenge_token`
  nie trafiają do logów.

### Ręczna weryfikacja bez frontendu (PowerShell)

Procedura zakłada uruchomione środowisko (`docker compose up -d`). Kod TOTP
jest generowany w kontenerze przez `TotpService`, więc aplikacja
uwierzytelniająca nie jest potrzebna. Sekret jest przekazywany do kontenera
przez zmienną środowiskową, a nie w treści polecenia.

```powershell
$api = 'http://localhost:8000/api'
$csrf = @{ 'Origin' = 'http://localhost:5173'; 'X-MealMind-CSRF' = '1' }
$email = 'totp-demo@example.com'
$password = 'totp-demo-password-2026'

$null = Invoke-RestMethod -Method Post -Uri "$api/auth/register" -ContentType 'application/json' -Body (@{ name = 'TOTP Demo'; email = $email; password = $password; password_confirmation = $password } | ConvertTo-Json)

$login = Invoke-RestMethod -Method Post -Uri "$api/auth/login" -Headers $csrf -ContentType 'application/json' -Body (@{ email = $email; password = $password } | ConvertTo-Json)
$bearer = @{ Authorization = "Bearer $($login.data.access_token)" }

$setup = Invoke-RestMethod -Method Post -Uri "$api/auth/2fa/setup" -Headers $bearer -ContentType 'application/json' -Body (@{ current_password = $password } | ConvertTo-Json)
$setup.data.otpauth_uri

$env:TOTP_SECRET = $setup.data.secret
$code = docker compose exec -T -e TOTP_SECRET backend php artisan tinker --execute='$t = app(App\Services\Auth\TotpService::class); echo $t->codeForStep(getenv(''TOTP_SECRET''), $t->currentStep());'

$confirm = Invoke-RestMethod -Method Post -Uri "$api/auth/2fa/confirm" -Headers $bearer -ContentType 'application/json' -Body (@{ code = $code } | ConvertTo-Json)
$recoveryCodes = $confirm.data.recovery_codes
```

`confirm` zwraca 10 kodów odzyskiwania i unieważnia wszystkie sesje, także
bieżącą. Kolejne logowanie wymaga drugiego etapu. Kod z aktywacji jest już
zużyty, dlatego procedura używa kodu z następnego kroku czasowego
(`currentStep() + 1`, mieści się w oknie ±1):

```powershell
$second = Invoke-RestMethod -Method Post -Uri "$api/auth/login" -Headers $csrf -ContentType 'application/json' -Body (@{ email = $email; password = $password } | ConvertTo-Json)
$second.data.two_factor_required

$next = docker compose exec -T -e TOTP_SECRET backend php artisan tinker --execute='$t = app(App\Services\Auth\TotpService::class); echo $t->codeForStep(getenv(''TOTP_SECRET''), $t->currentStep() + 1);'
$session = Invoke-RestMethod -Method Post -Uri "$api/auth/2fa/verify" -Headers $csrf -ContentType 'application/json' -Body (@{ challenge_token = $second.data.challenge_token; code = $next } | ConvertTo-Json)

$bearer = @{ Authorization = "Bearer $($session.data.access_token)" }
(Invoke-RestMethod -Uri "$api/auth/me" -Headers $bearer).data.user | ConvertTo-Json -Compress
```

`/me` zwraca `"two_factor_enabled":true`. Regeneracja kodów odzyskiwania
i wyłączenie TOTP (każde zużywa jeden kod odzyskiwania):

```powershell
$regenerated = Invoke-RestMethod -Method Post -Uri "$api/auth/2fa/recovery-codes" -Headers $bearer -ContentType 'application/json' -Body (@{ current_password = $password; recovery_code = $recoveryCodes[0] } | ConvertTo-Json)
$regenerated.data.recovery_codes.Count

(Invoke-RestMethod -Method Delete -Uri "$api/auth/2fa" -Headers $bearer -ContentType 'application/json' -Body (@{ current_password = $password; recovery_code = $regenerated.data.recovery_codes[0] } | ConvertTo-Json)).data | ConvertTo-Json -Compress
```

Sprzątanie (usuwa konto demonstracyjne wraz z danymi TOTP, `ON DELETE CASCADE`):

```powershell
Remove-Item Env:TOTP_SECRET
docker compose exec -T backend php artisan tinker --execute='App\Models\User::query()->where(''email'', ''totp-demo@example.com'')->delete();'
```

### Testy TOTP

```bash
docker compose exec backend php artisan test --filter='TwoFactor'
```

Testy obejmują schemat i ograniczenia bazy (SQLSTATE), wektory RFC 6238,
okno kroków i replay między endpointami, kody odzyskiwania, logowanie
dwuetapowe, licznik prób, limity żądań, integrację z resetem hasła,
rollback, brak sekretów w odpowiedziach i logach oraz współbieżność na
PostgreSQL (dwa niezależne procesy PHP).

## Dokumentacja OpenAPI i Swagger UI (#27)

Backend wykorzystuje OpenAPI 3.1.0, L5-Swagger oraz swagger-php
do generowania interaktywnej dokumentacji REST API.

Definicje dokumentacji są utrzymywane w katalogu `app/OpenApi/`
i pozostają oddzielone od logiki biznesowej aplikacji.

Generowanie specyfikacji:

```bash
docker compose exec backend php artisan l5-swagger:generate
```

Swagger UI jest dostępny pod adresem:

http://localhost:5173/api-docs

Dokumentacja obsługuje uwierzytelnianie Bearer JWT,
refresh cookie oraz wymagania CSRF.

Dostęp do dokumentacji jest ograniczony do środowiska `local`.
Poprawność specyfikacji jest automatycznie weryfikowana w CI.

Szczegółową konfigurację, zasady bezpieczeństwa oraz instrukcję
dokumentowania kolejnych endpointów opisano w
[docs/openapi.md](../docs/openapi.md).

## Migracje

```bash
docker compose exec backend php artisan migrate
docker compose exec backend php artisan migrate:status
```

Model użytkownika i profilu opisuje
[docs/core-data-model.md](../docs/core-data-model.md), a kontrakt
uwierzytelniania i autoryzacji (stan docelowy M02) —
[docs/security-contract.md](../docs/security-contract.md).

Konta deweloperskie (administrator i zwykły użytkownik) tworzy wyłącznie
jawnie uruchamiany seeder, tylko w środowisku `local`. Kontener nie czyta
`backend/.env` z hosta, więc hasło przekazujemy z sesji PowerShella
(`-e DEV_SEED_PASSWORD` kopiuje zmienną z hosta bez wpisywania wartości
w poleceniu). Szczegóły: [docs/core-data-model.md](../docs/core-data-model.md#uruchomienie-w-dockerze).

```powershell
$env:DEV_SEED_PASSWORD = Read-Host "Hasło kont deweloperskich"
docker compose exec -e DEV_SEED_PASSWORD backend php artisan db:seed --class=DevelopmentUserSeeder
Remove-Item Env:DEV_SEED_PASSWORD
```

## Testy i jakość kodu

Testy korzystają z osobnej bazy `mealmind_test`.
Kontener PostgreSQL musi być uruchomiony.

```bash
docker compose exec backend php artisan test
docker compose exec backend php vendor/bin/pint --test
```

Zestaw testów uruchamiamy sekwencyjnie.

`RefreshConcurrencyTest` uruchamia dwa niezależne procesy PHP
i weryfikuje współbieżną rotację refresh tokena na PostgreSQL.
Test wymaga rzeczywistych blokad bazodanowych i korzysta wyłącznie
z bazy `mealmind_test`.

Zakres testów uwierzytelniania obejmuje również JWT, hashowanie,
rejestrację, logowanie, cookies, CSRF, rate limiting, wylogowanie,
wykrywanie replay oraz unieważnianie wszystkich sesji użytkownika.

W przypadku wykrycia zbuforowanej konfiguracji Laravel:

```bash
docker compose exec backend php artisan config:clear
```

## Queue Worker

Kolejka Laravel działa w osobnym kontenerze `queue-worker`,
korzystającym z tego samego obrazu co backend, z poleceniem
`php artisan queue:work` (ciągły proces, nie `queue:listen`).

```bash
docker compose logs -f queue-worker
```

Obecnie kolejka obsługuje dwa rodzaje zadań:

| Zadanie | Zastosowanie | Maksymalna liczba prób | Backoff | Timeout |
| --- | --- | --- | --- | --- |
| `App\Jobs\RunEchoTask` | Demonstracyjne zadanie `/echo` (#9) | 3 | 5 s, 15 s | 30 s |
| `App\Jobs\SendPasswordResetLink` | Wysyłka wiadomości resetującej (#25) | 1 | brak | 30 s |

`SendPasswordResetLink` implementuje `ShouldBeEncrypted`.
Token resetujący powstaje dopiero podczas wykonywania zadania
i nie jest przechowywany w payloadzie kolejki.

Błąd wysyłania wiadomości resetującej nie powoduje automatycznego
ponowienia zadania. Użytkownik może ponowić żądanie zgodnie
z obowiązującymi limitami bezpieczeństwa.

Poniższy opis ponowień, backoff i zapisywania stanu zadania
dotyczy `RunEchoTask`.

### Dlaczego `queue:work`, a nie `queue:listen`

Atrybut `#[Timeout(30)]` jest egzekwowany wyłącznie przez mechanizm
oparty na sygnale `SIGALRM`, rejestrowany jedynie w pętli
`Worker::daemon()` — czyli tylko podczas ciągłej pracy `queue:work`.
`queue:listen` uruchamia dla każdego zadania osobny, świeży proces
potomny `queue:work --once`, który tej pętli (i rejestracji
`SIGALRM`) nigdy nie używa — w efekcie `#[Timeout(30)]` pod
`queue:listen` **nigdy by się nie uruchomił**, a jedynym realnym
ograniczeniem czasu byłby zewnętrzny, 60-sekundowy timeout procesu
Symfony, który zabija proces bez wywołania `failed()` joba. Zweryfikowano
to bezpośrednio w źródłach frameworka
(`vendor/laravel/framework/src/Illuminate/Queue/Worker.php`,
`Illuminate/Queue/Listener.php`) — `registerTimeoutHandler()` jest
wywoływane tylko wewnątrz `daemon()`, nigdy wewnątrz `runNextJob()`.

### Konsekwencje `queue:work` dla developmentu

`queue:work` to długo żyjący proces, który ładuje aplikację raz przy
starcie — w przeciwieństwie do `queue:listen`, które za każdym
zadaniem uruchamiało świeży proces i tym samym zawsze widziało
aktualny kod. Zmiana kodu w katalogach zamontowanych bind mountami
(`app`, `config`, `database`, `routes`) wymaga więc teraz ręcznego
restartu kontenera workera:

```bash
docker compose restart queue-worker
```

### Zachowanie po twardym timeoucie (`#[Timeout(30)]`)

Po przekroczeniu 30 s pojedynczej próby, handler `SIGALRM`:

1. Jeśli to była ostatnia dozwolona próba (3/3) — synchronicznie
   wywołuje `failed()` joba (nasz `RunEchoTask::failed()` zapisuje
   `status=failed`, `error.code=upstream_timeout`) zanim proces
   zostanie zabity.
2. Jeśli próby jeszcze zostały — rekord w tabeli `jobs` pozostaje
   oznaczony jako zarezerwowany (`reserved_at`), bez wywołania
   `failed()`.
3. W obu przypadkach cały proces workera jest następnie ubijany
   (`exit`/`SIGKILL`) — to zamierzone zachowanie Laravela, nie błąd.
   Stąd `restart: on-failure` dla `queue-worker` w
   `docker-compose.yaml`: Docker automatycznie podnosi kontener
   z powrotem.
4. Dla przypadku (2): zadanie stanie się ponownie dostępne do
   przetworzenia dopiero po upływie `retry_after` (90 s, bez zmian) —
   `App\Jobs\RunEchoTask::handle()` bezpiecznie wznawia pracę nad
   rekordem w statusie `running` (nie traktuje go jako terminalnego).

## Usługa Python i zadania asynchroniczne

Backend komunikuje się z wewnętrzną usługą Python wyłącznie przez
`App\Services\PythonServiceClient` (nigdy jako publiczne proxy).
Adres i limity czasu konfigurowane są zmiennymi `PYTHON_SERVICE_URL`
i `PYTHON_SERVICE_TIMEOUT` (`backend/config/services.php`).

```bash
docker compose exec backend curl --fail http://python-service:8000/health
```

`POST /api/tasks` tworzy zadanie demonstracyjne (echo) i zwraca `202`
z identyfikatorem zadania; `GET /api/tasks/{id}` zwraca jego aktualny
stan (`queued`/`running`/`succeeded`/`failed`) wraz z wynikiem lub
bezpiecznym komunikatem błędu. Pełny kontrakt, kody błędów
(`upstream_timeout`, `upstream_unavailable`, `upstream_error`) oraz
politykę ponowień opisano w
[docs/service-communication.md](../docs/service-communication.md).

Migracja `task_runs` (model `App\Models\TaskRun`) przechowuje stan
każdego zadania demonstracyjnego — UUID, status, payload, wynik,
kod/komunikat błędu, liczbę prób oraz znaczniki czasu. Od #24 zadanie ma
też właściciela (`user_id`, nullable dla zadań historycznych); endpointy
zadań wymagają uwierzytelnienia — patrz „Autoryzacja zasobów i zadania”.

## Endpointy kontrolne

`GET /api/health` sprawdza dostępność aplikacji Laravel.
Nie weryfikuje stanu PostgreSQL ani pozostałych usług.

Adres:

http://localhost:8000/api/health

Oczekiwana odpowiedź: HTTP 200 oraz JSON (bez dodatkowej koperty):

```json
{
  "status": "ok"
}
```

`GET /api/status` to demonstracyjny endpoint wykorzystywany do
weryfikacji komunikacji frontend–backend. W odróżnieniu od
`/api/health`, odpowiedź jest opakowana zgodnie ze standardową
kopertą API opisaną w
[docs/service-communication.md](../docs/service-communication.md):

```json
{
  "data": {
    "status": "ok"
  }
}
```

## Automatyczne odświeżanie kodu

Katalogi kodu aplikacji są montowane w kontenerach backendu
i Queue Workera za pomocą bind mounts.

Katalog `bootstrap/` (w tym konfiguracja obsługi wyjątków
w `bootstrap/app.php`) nie jest zamontowany — zmiany w nim
wymagają przebudowy obrazu:

```bash
docker compose up -d --build backend queue-worker
```

Pozostałe zmiany kodu w zamontowanych katalogach (`app`, `config`,
`database`, `routes`, `resources`, `public`, `tests`) nie wymagają
przebudowy obrazów.

Po zmianie zależności Composer lub Dockerfile należy wykonać
analogiczną przebudowę.