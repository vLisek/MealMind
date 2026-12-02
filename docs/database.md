# Baza danych MealMind (PostgreSQL)

Dokument opisuje konfigurację PostgreSQL dla środowiska deweloperskiego i testowego oraz sposób jej weryfikacji. Docelowe wspólne środowisko będzie uruchamiane przez Docker Compose (Issue #7). Do tego czasu bazę uruchamiamy w tymczasowym kontenerze opisanym poniżej.

## Parametry

| Element | Wartość |
| --- | --- |
| Wersja PostgreSQL | 18 (obraz `postgres:18`) |
| Nazwa usługi w Docker Compose | `postgres` (docelowo, Issue #7) |
| Baza deweloperska | `mealmind` |
| Baza testowa | `mealmind_test` |
| Użytkownik aplikacyjny | `mealmind` (właściciel obu baz, bez uprawnień `SUPERUSER`, `CREATEDB`, `CREATEROLE`, `REPLICATION`) |
| Użytkownik administracyjny | `postgres` (superuser, używany wyłącznie przy inicjalizacji kontenera) |
| Port w kontenerze | `5432` |
| Port na hoście | `127.0.0.1:5432` (w Compose z możliwością zmiany zmienną `POSTGRES_HOST_PORT`) |
| Dane | wolumen nazwany montowany w `/var/lib/postgresql` (od PostgreSQL 18 katalog danych zależy od wersji) |

Baza testowa jest osobną bazą, więc dane testowe nie mieszają się z deweloperskimi. Konfiguracja nie używa procedur składowanych, funkcji ani triggerów.

## Zmienne środowiskowe

Backend (plik `backend/.env`, wzór w `backend/.env.example`):

| Zmienna | Przykład | Opis |
| --- | --- | --- |
| `DB_CONNECTION` | `pgsql` | sterownik bazy danych Laravela |
| `DB_HOST` | `127.0.0.1` | lokalnie spoza Dockera; w sieci Compose nazwa usługi `postgres` |
| `DB_PORT` | `5432` | port PostgreSQL |
| `DB_DATABASE` | `mealmind` | baza deweloperska |
| `DB_USERNAME` | `mealmind` | użytkownik aplikacyjny |
| `DB_PASSWORD` | `change_me` | hasło użytkownika aplikacyjnego (wartość przykładowa, zmień lokalnie) |

Kontener PostgreSQL (przekazywane przez `docker run` lub Docker Compose):

| Zmienna | Opis |
| --- | --- |
| `POSTGRES_PASSWORD` | hasło superusera `postgres`; trafia wyłącznie do kontenera PostgreSQL, nie do backendu |
| `DB_DATABASE` | nazwa bazy deweloperskiej tworzonej przez skrypt inicjalizacyjny |
| `DB_USERNAME` | nazwa użytkownika aplikacyjnego |
| `DB_PASSWORD` | hasło użytkownika aplikacyjnego |

Nazwa bazy testowej jest stała (`mealmind_test`) i zapisana w skrypcie inicjalizacyjnym oraz w `backend/tests/bootstrap.php`. Nie jest konfigurowalna zmienną środowiskową.

Rzeczywiste pliki `.env` oraz hasła nie są commitowane.

## Skrypt inicjalizacyjny

Plik `docker/postgres/init/01-create-role-and-databases.sh` tworzy użytkownika aplikacyjnego oraz obie bazy. Oficjalny obraz `postgres` wykonuje go tylko raz, przy pierwszym starcie z pustym katalogiem danych. Zmiana skryptu nie wpływa na już zainicjalizowany wolumen. Aby ponownie wykonać inicjalizację, trzeba usunąć wolumen (patrz sekcja o resecie środowiska).

Skrypt odmawia startu, gdy `DB_DATABASE` ma nazwę bazy testowej (`mealmind_test`) albo gdy użytkownik aplikacyjny jest tym samym co superuser.

## Tymczasowy kontener do czasu Issue #7

Uruchom z dowolnego katalogu, podając bezwzględną ścieżkę do katalogu `docker/postgres/init` w swoim repozytorium (przykład dla PowerShell). Hasła są wartościami przykładowymi, ustaw własne:

```powershell
docker run -d --name mealmind-postgres-dev `
  -e POSTGRES_PASSWORD=change_me_superuser `
  -e DB_DATABASE=mealmind `
  -e DB_USERNAME=mealmind `
  -e DB_PASSWORD=change_me `
  -p 127.0.0.1:5432:5432 `
  -v mealmind-postgres-dev-data:/var/lib/postgresql `
  -v "<sciezka-do-repozytorium>\docker\postgres\init:/docker-entrypoint-initdb.d:ro" `
  postgres:18
```

Sprawdź, że inicjalizacja zakończyła się powodzeniem:

```powershell
docker logs mealmind-postgres-dev
```

W logach powinny się pojawić komunikaty `CREATE ROLE` oraz dwa razy `CREATE DATABASE`, a na końcu informacja, że system bazy danych jest gotowy do przyjmowania połączeń.

Przed uruchomieniem Docker Compose z Issue #7 usuń ten kontener (patrz poniżej), żeby nie zajmował portu `5432`.

## Konfiguracja backendu

1. Włącz w PHP rozszerzenie `pdo_pgsql` (w systemie Windows odkomentuj `extension=pdo_pgsql` w pliku `php.ini`). Sprawdź: `php -m | Select-String pdo_pgsql`.
2. W katalogu `backend/` skopiuj plik przykładowy i ustaw w `.env` hasło zgodne z kontenerem:

```bash
cp .env.example .env
php artisan key:generate
```

3. Wyczyść konfigurację i sprawdź połączenie:

```bash
php artisan config:clear
php artisan db:show
```

Polecenie `db:show` powinno pokazać PostgreSQL 18, połączenie `pgsql` i bazę `mealmind`.

## Migracje

```bash
php artisan migrate
php artisan migrate:status
```

Migracje startowe Laravela (`users`, `cache`, `jobs`) powinny mieć status `Ran`. Schemat domenowy MealMind nie jest jeszcze częścią konfiguracji bazy.

## Testy

Testy backendu korzystają z PostgreSQL i bazy `mealmind_test`. Plik startowy `backend/tests/bootstrap.php` wymusza sterownik `pgsql`, bazę `mealmind_test` i pusty `DB_URL` niezależnie od pliku `.env` oraz zmiennych środowiskowych (także tych ustawionych w kontenerze lub w CI), więc testy nie mogą przypadkowo użyć bazy deweloperskiej. Host, port, użytkownik i hasło pochodzą z konfiguracji środowiska. Jeżeli w `backend/bootstrap/cache/config.php` istnieje zbuforowana konfiguracja (`php artisan config:cache`), testy kończą się od razu komunikatem; wystarczy wykonać `php artisan config:clear`. Kontener PostgreSQL musi być uruchomiony.

```bash
cd backend
php artisan test
```

Testy uruchamiamy sekwencyjnie (bez opcji `--parallel`).

## Weryfikacja uprawnień użytkownika aplikacyjnego

Atrybuty roli oraz właściciele baz (wszystkie atrybuty poza `rolcanlogin` powinny mieć wartość `f`):

```powershell
docker exec mealmind-postgres-dev psql -U postgres -d postgres -c "SELECT rolname, rolcanlogin, rolsuper, rolcreatedb, rolcreaterole, rolreplication, rolbypassrls FROM pg_roles WHERE rolname = 'mealmind';"
docker exec mealmind-postgres-dev psql -U postgres -d postgres -c "SELECT datname, pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname LIKE 'mealmind%' ORDER BY datname;"
```

Użytkownik aplikacyjny nie może tworzyć ról ani baz (oba polecenia powinny zwrócić `permission denied`):

```powershell
docker exec -e PGPASSWORD=change_me mealmind-postgres-dev psql -h 127.0.0.1 -U mealmind -d mealmind -c "CREATE ROLE should_fail;"
docker exec -e PGPASSWORD=change_me mealmind-postgres-dev psql -h 127.0.0.1 -U mealmind -d mealmind -c "CREATE DATABASE should_fail;"
```

## Reset środowiska deweloperskiego

Uwaga: poniższe polecenia usuwają wszystkie dane z lokalnej, deweloperskiej bazy PostgreSQL. Nie używaj ich w środowisku, w którym są dane, których nie chcesz utracić.

```powershell
docker rm -f mealmind-postgres-dev
docker volume rm mealmind-postgres-dev-data
```

## Ograniczenia

- Wspólne środowisko Docker Compose zostanie przygotowane w Issue #7. Ten dokument opisuje tymczasowy kontener.
- Uruchamianie testów w CI wymaga usługi PostgreSQL w workflow (Issue #8).
