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

Resetowanie hasła (#25), TOTP (#26)
oraz funkcjonalności biznesowe pozostają w zakresie kolejnych zadań.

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
| GET | `/api/auth/me` | Bearer JWT |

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

Jedynym zadaniem kolejkowanym obecnie jest `App\Jobs\RunEchoTask`
(demonstracyjne zadanie `/echo`, zadanie #9): maksymalnie 3 próby,
odstępy 5 s i 15 s, timeout pojedynczej próby 30 s
(`#[Tries(3)]`/`#[Backoff([5, 15])]`/`#[Timeout(30)]`).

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
