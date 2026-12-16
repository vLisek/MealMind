# Baza danych MealMind (PostgreSQL)

Dokument opisuje konfigurację PostgreSQL dla środowiska
deweloperskiego i testowego projektu MealMind.

Baza danych jest częścią wspólnego środowiska Docker Compose.
Instrukcja pierwszego uruchomienia projektu znajduje się
w głównym [README.md](../README.md).

## Parametry

| Element | Wartość |
| --- | --- |
| Wersja PostgreSQL | 18 (`postgres:18`) |
| Nazwa usługi | `postgres` |
| Baza deweloperska | `mealmind` |
| Baza testowa | `mealmind_test` |
| Użytkownik aplikacyjny | `mealmind` |
| Użytkownik administracyjny | `postgres` |
| Port wewnętrzny | `5432` |
| Port na hoście | `127.0.0.1:5432` |
| Wolumen | `postgres_data` |
| Punkt montowania wolumenu | `/var/lib/postgresql` |

Użytkownik aplikacyjny jest właścicielem obu baz danych i nie
posiada uprawnień superusera ani uprawnień do tworzenia ról
i baz danych.

Dane testowe są odseparowane od danych deweloperskich.
Konfiguracja nie wykorzystuje procedur składowanych,
funkcji ani triggerów.

## Zmienne środowiskowe

Konfiguracja Docker Compose wykorzystuje główny plik `.env`,
tworzony na podstawie `.env.example`.

| Zmienna | Przeznaczenie |
| --- | --- |
| `DB_DATABASE` | Nazwa bazy deweloperskiej |
| `DB_USERNAME` | Użytkownik aplikacyjny |
| `DB_PASSWORD` | Hasło użytkownika aplikacyjnego |
| `POSTGRES_PASSWORD` | Hasło użytkownika administracyjnego |
| `POSTGRES_HOST_PORT` | Port PostgreSQL na hoście |

Hasło użytkownika administracyjnego jest przekazywane
wyłącznie do kontenera PostgreSQL.

Backend i Queue Worker wykorzystują następujące parametry
połączenia zdefiniowane w Docker Compose:

- `DB_CONNECTION=pgsql`
- `DB_HOST=postgres`
- `DB_PORT=5432`

Podczas łączenia się z bazą spoza Dockera należy korzystać
z adresu `127.0.0.1` oraz portu określonego przez
`POSTGRES_HOST_PORT`.

Nazwa bazy testowej `mealmind_test` jest stała i nie jest
konfigurowalna przez zmienne środowiskowe.

Rzeczywiste pliki `.env` oraz hasła nie są commitowane.

## Inicjalizacja

Skrypt `docker/postgres/init/01-create-role-and-databases.sh`
tworzy użytkownika aplikacyjnego oraz bazę deweloperską
i testową.

Skrypt jest montowany w kontenerze w katalogu
`/docker-entrypoint-initdb.d` w trybie tylko do odczytu.

Oficjalny obraz PostgreSQL wykonuje go wyłącznie podczas
pierwszego uruchomienia z pustym katalogiem danych.

Zmiana skryptu lub danych dostępowych w `.env` nie aktualizuje
automatycznie istniejących baz i użytkowników.

Skrypt odmawia inicjalizacji, jeżeli nazwa bazy deweloperskiej
jest identyczna z nazwą bazy testowej albo użytkownik
aplikacyjny jest użytkownikiem administracyjnym.

## Uruchomienie PostgreSQL

Polecenia należy wykonywać w głównym katalogu repozytorium.

```bash
docker compose up -d --wait postgres
docker compose ps postgres
```

Podgląd logów:

```bash
docker compose logs postgres
```

## Migracje

Migracje wykonywane są za pomocą Laravel.

Podczas pierwszej inicjalizacji środowiska:

```bash
docker compose run --rm --no-deps backend php artisan migrate
```

Podczas codziennej pracy:

```bash
docker compose exec backend php artisan migrate
docker compose exec backend php artisan migrate:status
```

Schemat danych M02 obejmuje `users`, `user_profiles`, `auth_sessions`,
`auth_refresh_tokens`, `task_runs`, `password_reset_tokens`,
`user_two_factors`, `two_factor_recovery_codes` oraz `auth_challenges`.
Ograniczenia integralności, diagramy ERD oraz podział migracji na kolejne
Issues opisuje [core-data-model.md](core-data-model.md). Migracje dodające
`role`, `auth_version` i normalizację adresów e-mail przerywają się
bez zmian w bazie, jeżeli istnieją konta o kolidujących adresach —
takie konta należy rozwiązać ręcznie.

Schemat tabel modułu przepisów, katalogu produktów, jednostek miary,
danych żywieniowych, klasyfikacji dietetycznej oraz ocen i komentarzy
(M03, Issue #44) wraz z diagramem ERD, ograniczeniami integralności
i zasadami usuwania danych opisuje [recipes-data-model.md](recipes-data-model.md).
Normalizację nazw, import USDA do katalogu produktów i jego API (#45) opisuje
[ingredient-catalog.md](ingredient-catalog.md).

Weryfikacja połączenia i informacji o bazie:

```bash
docker compose exec backend php artisan db:show
```

## Testy

Testy backendu korzystają z osobnej bazy `mealmind_test`.

Plik `backend/tests/bootstrap.php` wymusza sterownik `pgsql`,
nazwę bazy testowej oraz pustą wartość `DB_URL`, niezależnie
od konfiguracji środowiska.

Host, port, użytkownik i hasło pochodzą z konfiguracji
połączenia z PostgreSQL.

Testy są uruchamiane sekwencyjnie:

```bash
docker compose exec backend php artisan test
```

Jeżeli istnieje zbuforowana konfiguracja Laravel, testy
zostaną przerwane w celu ochrony danych deweloperskich.

W takim przypadku należy wykonać:

```bash
docker compose exec backend php artisan config:clear
```

## Weryfikacja uprawnień

Poniższe polecenia wykorzystują domyślne nazwy użytkownika
oraz baz danych.

```bash
docker compose exec postgres psql -U postgres -d postgres -c "SELECT rolname, rolcanlogin, rolsuper, rolcreatedb, rolcreaterole, rolreplication, rolbypassrls FROM pg_roles WHERE rolname = 'mealmind';"

docker compose exec postgres psql -U postgres -d postgres -c "SELECT datname, pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname IN ('mealmind', 'mealmind_test');"
```

Wszystkie sprawdzane atrybuty uprawnień użytkownika,
poza `rolcanlogin`, powinny mieć wartość `f`.

## Trwałość danych

Dane PostgreSQL są przechowywane w nazwanym wolumenie
`postgres_data`.

Zatrzymanie środowiska poleceniem:

```bash
docker compose down
```

nie powoduje usunięcia danych.

Dane pozostają zachowane również po przebudowaniu
i ponownym utworzeniu kontenerów.

## Reset środowiska

**Uwaga: poniższe polecenie usuwa dane deweloperskie i testowe
przechowywane w wolumenie PostgreSQL.**

```bash
docker compose down -v
```

Po usunięciu wolumenu należy ponownie uruchomić PostgreSQL
i wykonać migracje zgodnie z instrukcją pierwszego uruchomienia
projektu.

Nie należy usuwać wolumenu podczas standardowej pracy.

## Continuous Integration

Workflow GitHub Actions uruchamia tymczasową instancję
PostgreSQL 18 za pomocą istniejącej konfiguracji Docker Compose.

Środowisko CI wykorzystuje:

| Element | Wartość |
| --- | --- |
| Projekt Docker Compose | `mealmind-ci` |
| Host PostgreSQL | `127.0.0.1` |
| Port PostgreSQL | `55432` |
| Baza testowa | `mealmind_test` |
| Użytkownik aplikacyjny | `mealmind` |

Istniejący skrypt inicjalizacyjny tworzy użytkownika
aplikacyjnego oraz obie bazy danych.

Migracje i testy Laravel wykonywane są wyłącznie
na bazie `mealmind_test`.

Środowisko CI wykorzystuje tymczasowe dane dostępowe
i nie posiada dostępu do lokalnych baz deweloperskich.

Po zakończeniu zadania kontener PostgreSQL i jego wolumen
są usuwane, również w przypadku niepowodzenia testów.

Konfiguracja procesu znajduje się w pliku
[.github/workflows/ci.yaml](../.github/workflows/ci.yaml).
