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

Funkcjonalności biznesowe, uwierzytelnianie i modele domenowe
będą implementowane w kolejnych zadaniach.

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

Po zmianie `FRONTEND_URL` należy zrestartować kontener backendu
(`docker compose restart backend`), ponieważ plik konfiguracyjny
jest odczytywany przy starcie aplikacji.

## Migracje

```bash
docker compose exec backend php artisan migrate
docker compose exec backend php artisan migrate:status
```

## Testy i jakość kodu

Testy korzystają z osobnej bazy `mealmind_test`.
Kontener PostgreSQL musi być uruchomiony.

```bash
docker compose exec backend php artisan test
docker compose exec backend php vendor/bin/pint --test
```

Testy uruchamiamy sekwencyjnie.

W przypadku wykrycia zbuforowanej konfiguracji Laravel:

```bash
docker compose exec backend php artisan config:clear
```

## Queue Worker

Kolejka Laravel działa w osobnym kontenerze `queue-worker`,
korzystającym z tego samego obrazu co backend.

W środowisku deweloperskim wykorzystywane jest polecenie
`php artisan queue:listen`, umożliwiające korzystanie
z aktualnego kodu podczas wykonywania kolejnych zadań.

```bash
docker compose logs -f queue-worker
```

Jedynym zadaniem kolejkowanym obecnie jest `App\Jobs\RunEchoTask`
(demonstracyjne zadanie `/echo`, zadanie #9): maksymalnie 3 próby,
odstępy 5 s i 15 s, timeout pojedynczej próby 30 s. Domyślny timeout
procesu `queue:listen` (60 s) pozostaje większy niż timeout
pojedynczej próby joba — zmiana na `queue:work` lub obniżenie tego
limitu wymaga uzgodnienia z zespołem.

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
kod/komunikat błędu, liczbę prób oraz znaczniki czasu.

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
