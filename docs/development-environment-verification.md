# Weryfikacja środowiska deweloperskiego MealMind (Issue #10)

## Metadane weryfikacji

* **Data weryfikacji:** 2026-12-03 – 2026-12-04
* **Zweryfikowany commit (`main` po PR #19):** `e03f7f49bed6e5a923df657b39789bbf7d61ff34`
* **Osoba odpowiedzialna:** Konrad Fugiel
* **Uczestnicy weryfikacji:** Konrad Fugiel, Filip Lisowski, Oliwier Hędrzak
* **Zakończony sukcesem przebieg CI (GitHub Actions):** [Workflow Run #47203352588](https://github.com/vLisek/MealMind/actions/runs/47203352588)

## Środowiska uczestników

| Uczestnik | System operacyjny | Architektura | Git | Docker | Docker Compose |
| --- | --- | --- | --- | --- | --- |
| Konrad Fugiel | Windows 10 Pro 22H2 (build 19045.7058, WSL 2 Ubuntu) | AMD64 (`windows/amd64`, Engine `linux/amd64`) | `2.47.1.windows.1` | Docker Desktop `4.101.0` (Engine `29.10.1`) | `v5.8.1` |
| Filip Lisowski | Windows 11 Home 25H2 (build 26200) | AMD64 (`desktop-linux`) | `2.56.0.windows.4` | Docker Desktop `4.101.0` (247714, Engine `29.10.1`) | `v5.8.1` |
| Oliwier Hędrzak | Windows 11 Pro (build 26300) | AMD64 | `2.45.1.windows.1` | Docker `29.10.1` (build `c48360f`) | `v5.8.1` |

Wszyscy uczestnicy zweryfikowali ten sam commit `e03f7f49bed6e5a923df657b39789bbf7d61ff34` na świeżo sklonowanym repozytorium.

## Macierz wyników

| Weryfikacja | Konrad | Filip | Oliwier |
| --- | --- | --- | --- |
| Świeże klonowanie | PASS | PASS | PASS |
| Konfiguracja .env | PASS | PASS | PASS |
| Budowanie obrazów | PASS | PASS | PASS |
| Uruchomienie kontenerów | PASS | PASS | PASS |
| Endpointy kontrolne | PASS | PASS | PASS |
| Komunikacja React–Laravel | PASS | PASS | PASS |
| Komunikacja Laravel–Python | PASS | PASS | PASS |
| Połączenie PostgreSQL | PASS | PASS | PASS |
| Zadania asynchroniczne | PASS | PASS | PASS |
| Obsługa awarii i retry | PASS | PASS | PASS |
| Migracje | PASS | PASS | PASS |
| Trwałość danych | PASS | PASS | PASS |
| Testy backendu | PASS | PASS | PASS |
| Testy frontendu | PASS | PASS | PASS |
| Testy Python | PASS | PASS | PASS |
| Kompletność dokumentacji | PASS | PASS | PASS |

## Wyniki weryfikacji scenariuszy

### 1. Świeże klonowanie, izolacja i konfiguracja środowiska

* Repozytorium sklonowano do osobnych katalogów na commicie `e03f7f49bed6e5a923df657b39789bbf7d61ff34`.
* Użyto odizolowanej nazwy projektu Docker Compose (`COMPOSE_PROJECT_NAME=mealmind-verification`), bez kopiowania plików `.env`, zależności ani danych z wcześniejszych środowisk — oryginalne wolumeny deweloperskie pozostały nienaruszone.
* Konfigurację `.env` przygotowano na podstawie `.env.example`, uzupełniono lokalne hasła przed inicjalizacją PostgreSQL oraz wygenerowano klucz `APP_KEY` poleceniem `php artisan key:generate --show --no-ansi`.
* Wszystkie kroki pierwszego uruchomienia wykonano bezpośrednio na podstawie głównego `README.md`, bez konieczności lokalnej instalacji PHP, Node.js, Pythona i PostgreSQL.

### 2. Uruchomienie kontenerów i komunikacja usług

* Wszystkie usługi uruchomiły się zgodnie z oczekiwaniami: `backend`, `frontend`, `postgres` oraz `python-service` osiągnęły stan `healthy`, a `queue-worker` przeszedł w stan `running` (`php artisan queue:work`).
* **Endpointy kontrolne Laravel:**
  * `GET http://localhost:8000/api/health` → `HTTP 200`, `{"status":"ok"}`.
  * `GET http://localhost:8000/api/status` → `HTTP 200`, `{"data":{"status":"ok"}}`.
* **React → Laravel (`http://localhost:5173`):** strona główna załadowała się poprawnie, sprawdzenie połączenia z backendem zwróciło sukces (`status: ok`), bez błędów komunikacji i CORS w konsoli przeglądarki.
* **Laravel → Python:** wywołanie `http://python-service:8000/health` z kontenera `backend` zwróciło `HTTP 200` (`status: ok`). Port usługi `python-service` nie jest wystawiony na hoście (`8000/tcp` wyłącznie w sieci Docker).
* **Laravel → PostgreSQL:** `php artisan db:show` potwierdziło połączenie `pgsql` z bazą `mealmind` na PostgreSQL `18.7` (bez przełączenia na SQLite), a `php artisan migrate:status` potwierdziło wykonanie wszystkich 4 migracji, w tym `2026_12_03_200000_create_task_runs_table`.

### 3. Kolejka zadań asynchronicznych, obsługa awarii i timeout

* **Scenariusz podstawowy:** zadania demonstracyjne (m.in. UUID `01a23e0b-12bf-7733-8735-e2602f3aed85` u Konrada oraz `01a23e5b-ee7d-7ebc-85ef-98a0c564828e` u Filipa) zostały przyjęte (`HTTP 202`), przetworzone przez `queue-worker`, zakończone statusem `succeeded` z poprawnym wynikiem echo i automatycznym zatrzymaniem pollingu.
* **Zatrzymanie i wznowienie workera:** po `docker compose stop queue-worker` nowe zadanie pozostało w stanie `queued`, a po `docker compose start queue-worker` zostało wykonane i przeszło do `succeeded`.
* **Awaria usługi Python (`retry` i `backoff`):** po `docker compose stop python-service` zadanie (np. UUID `01a23e10-50a9-745a-938a-7a08827947f6`) wykonało 3 próby z odstępami backoff ~5 s i ~15 s, po czym przeszło w stan `failed` z `attempts: 3` oraz bezpiecznym kodem błędu `upstream_timeout` bez ujawniania stack trace'ów użytkownikowi. Po przywróceniu usługi kolejne zadania kończyły się statusem `succeeded`.
* **Niedostępność backendu:** zatrzymanie `backend` obsłużono czystym błędem sieciowym po stronie frontendu, a po przywróceniu usługi komunikacja wróciła do normy (zweryfikowano u Konrada).
* **Kontrolowany test twardego timeoutu 30 s:** zweryfikowano przerwanie długotrwałego zadania po limicie 30 s oraz automatyczny restart kontenera `queue-worker` na stanowisku Konrada przy użyciu tymczasowej zmiany lokalnej, która została całkowicie wycofana po teście (zgodnie z procedurą nie powtarzano tego testu u pozostałych uczestników).

### 4. Migracje, trwałość danych i bind mounts

* Po wykonaniu pełnego cyklu `docker compose down` i `docker compose up -d --build --wait` (bez flagi `-v`) odczyt zapisanych zadań kontrolnych (`01a23e0b-12bf-7733-8735-e2602f3aed85` u Konrada, `01a23e5b-ee7d-7ebc-85ef-98a0c564828e` u Filipa) zwrócił identyczne rekordy (`status: succeeded`).
* Ponowne uruchomienie `php artisan migrate` zakończyło się czysto (`Nothing to migrate`) bez utraty danych.
* Potwierdzono poprawne działanie bind mounts i automatycznego odświeżania kodu na Windows (Vite HMR, Laravel, Uvicorn reload — zweryfikowano u Konrada).

## Testy automatyczne i kontrola jakości

**Łącznie: 98/98 testów automatycznych zaliczonych** (potwierdzone m.in. u Konrada i Filipa).

| Komponent | Wykonane polecenia | Wynik |
| --- | --- | --- |
| **Backend** | `composer check-platform-reqs`, `php artisan test`, `php vendor/bin/pint --test` | PASS — **46 passed** (141 assertions), Pint OK (45 plików); testy użyły izolowanej bazy `mealmind_test` bez naruszenia danych deweloperskich |
| **Frontend** | `npm run lint`, `npm run format:check`, `npm test`, `npm run build` | PASS — **39 passed** (4 pliki testowe), ESLint i Prettier OK, build produkcyjny (`tsc -b && vite build`) OK |
| **Python Service** | Jednorazowy kontener (`--rm`): instalacja `requirements-dev.txt`, `python -m pip check`, `pytest -v`, `ruff check .`, `ruff format --check .` | PASS — **13 passed**, brak konfliktów zależności, Ruff lint i format (15 plików) OK |
| **Docker** | `docker compose config --quiet`, `docker compose build backend frontend python-service` | PASS — konfiguracja poprawna, wszystkie 3 obrazy zbudowane bez błędów |

## Wykryte problemy i uwagi

* **Problemy blokujące:** brak. Nie wykryto błędów konfiguracyjnych ani problemów z uruchomieniem, migracjami, komunikacją usług, kolejką czy CI.
* **Drobne uwagi nieblokujące:**
  * Ostrzeżenie `pip` dotyczące instalacji pakietów jako `root` występuje w jednorazowym kontenerze testowym Python Service (`--rm`) i nie wpływa na wynik weryfikacji.
  * Obraz kontenera `queue-worker` jest odchudzony i nie zawiera narzędzia `ps`, więc proces workera (`php artisan queue:work`) weryfikuje się z poziomu hosta przez `docker inspect`.
  * W głównym `README.md` w sekcji *Dokumentacja komponentów* etykieta linku `Komunikacja frontend–backend` wskazuje na `docs/service-communication.md`, który opisuje już również komunikację z usługą Python i kolejkę zadań — warta drobnego doprecyzowania przy kolejnych aktualizacjach dokumentacji.

## Potwierdzenie gotowości środowiska

Wszystkie 11 kryteriów akceptacji **Issue #10** zostało spełnionych: środowisko deweloperskie uruchamia się powtarzalnie ze świeżego klona na podstawie `README.md` na stanowiskach wszystkich członków zespołu, wszystkie kontenery i kanały komunikacji działają poprawnie, kolejka obsługuje ponowienia i awarie, dane PostgreSQL są zachowywane między restartami, a wszystkie testy lokalne (98/98) i kontrole GitHub Actions przechodzą pomyślnie. Środowisko MealMind jest gotowe do rozpoczęcia implementacji funkcjonalności biznesowych oraz zamknięcia kamienia milowego **M01: Project Foundation**.