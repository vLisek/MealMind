# MealMind — Backend

Backend REST API aplikacji MealMind zbudowany w Laravel 13.x.

Opis projektu znajduje się w głównym [README.md](../README.md),
a zasady współpracy w [CONTRIBUTING.md](../CONTRIBUTING.md).

## Stan komponentu

Przygotowano szkielet aplikacji Laravel, endpoint kontrolny
`GET /api/health`, połączenie z PostgreSQL, konfigurację bazy
testowej oraz środowisko Docker Compose.

Funkcjonalności biznesowe, uwierzytelnianie, modele domenowe
i mechanizmy komunikacji aplikacyjnej z pozostałymi usługami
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

## Endpoint kontrolny

`GET /api/health` sprawdza dostępność aplikacji Laravel.
Nie weryfikuje stanu PostgreSQL ani pozostałych usług.

Adres:

http://localhost:8000/api/health

Oczekiwana odpowiedź: HTTP 200 oraz JSON:

```json
{
  "status": "ok"
}
```

## Automatyczne odświeżanie kodu

Katalogi kodu aplikacji są montowane w kontenerach backendu
i Queue Workera za pomocą bind mounts.

Zmiany kodu w zamontowanych katalogach nie wymagają
przebudowy obrazów.

Po zmianie zależności Composer lub Dockerfile należy wykonać:

```bash
docker compose up -d --build backend queue-worker
```