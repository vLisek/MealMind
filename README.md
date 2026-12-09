# MealMind

**MealMind — inteligentna książka kucharska i planer posiłków.**

MealMind to aplikacja internetowa wspierająca organizację przepisów kulinarnych, planowanie posiłków, zarządzanie zapasami produktów spożywczych oraz świadome odżywianie.

Projekt łączy klasyczne funkcjonalności aplikacji internetowej z uczeniem maszynowym, optymalizacją matematyczną oraz sztuczną inteligencją, wspierając użytkownika w podejmowaniu codziennych decyzji żywieniowych.

## Planowane funkcjonalności

### Książka kucharska
- Tworzenie, edytowanie i zarządzanie własnymi przepisami.
- Importowanie przepisów z zewnętrznych źródeł.
- Wyszukiwanie i filtrowanie przepisów.
- Skalowanie porcji oraz przeliczanie ilości składników.
- Oceny i komentarze.

### Planowanie posiłków
- Ręczne planowanie posiłków.
- Automatyczne generowanie planów żywieniowych.
- Uwzględnianie preferencji użytkownika i ograniczeń żywieniowych.
- Generowanie zagregowanych list zakupów.

### Wirtualna spiżarnia
- Zarządzanie posiadanymi produktami spożywczymi.
- Wyszukiwanie przepisów na podstawie dostępnych składników.
- Identyfikowanie brakujących składników.
- Rozpoznawanie produktów na podstawie paragonów.

### Inteligentne funkcjonalności
- Optymalizacja planów posiłków z wykorzystaniem programowania matematycznego.
- Rozpoznawanie tekstu na paragonach z wykorzystaniem OCR.
- Przetwarzanie danych z wykorzystaniem lokalnego modelu językowego.
- Rekomendacje oparte na uczeniu maszynowym.
- Prognozowanie z wykorzystaniem uczenia maszynowego.
- Analiza danych i statystyki użytkownika.

## Stos technologiczny

| Obszar | Technologia |
| --- | --- |
| Backend | PHP 8.5, Laravel 13.x |
| Frontend | React, TypeScript, Vite, Node.js 26 LTS |
| Baza danych | PostgreSQL 18 |
| Usługa obliczeniowa | Python 3.13, FastAPI |
| Komunikacja | REST API, HTTP, JSON |
| Uczenie maszynowe | scikit-learn |
| Optymalizacja matematyczna | MILP, HiGHS |
| Rozpoznawanie tekstu | RapidOCR |
| Lokalny model językowy | Gemma 4 E4B, llama.cpp |
| Konteneryzacja | Docker, Docker Compose |
| Lokalna poczta elektroniczna | Mailpit |
| Ciągła integracja | GitHub Actions |
| Dokumentacja API | OpenAPI, Swagger |
| Kontrola wersji | Git, GitHub |
| Zarządzanie projektem | GitHub Issues, GitHub Projects |

Technologie związane z inteligentnymi funkcjonalnościami podlegają dalszej weryfikacji podczas realizacji zadań badawczych.

## Architektura

MealMind wykorzystuje architekturę monorepo, w której poszczególne komponenty aplikacji są rozwijane w ramach jednego repozytorium.

- **Frontend** — aplikacja SPA odpowiedzialna za interfejs użytkownika oraz komunikację z backendowym API.
- **Backend** — centralne REST API odpowiedzialne za logikę biznesową, uwierzytelnianie, autoryzację, dostęp do danych oraz koordynację zadań obliczeniowych.
- **PostgreSQL** — relacyjna baza danych przechowująca dane aplikacji.
- **Python Service** — wewnętrzna usługa odpowiedzialna za uczenie maszynowe, optymalizację matematyczną, OCR oraz przetwarzanie danych z wykorzystaniem lokalnego modelu językowego.
- **Queue Worker** — mechanizm wykonywania czasochłonnych zadań asynchronicznych oraz wysyłania wiadomości resetujących hasło.
- **Mailpit** — lokalna usługa przechwytująca wiadomości e-mail na potrzeby developmentu i testowania.

Poszczególne komponenty są uruchamiane we wspólnym środowisku Docker Compose.

## Struktura repozytorium

Poniższa struktura przedstawia aktualną podstawową organizację repozytorium MealMind.

```
MealMind/
├── .github/               # GitHub Actions i konfiguracja repozytorium
├── backend/               # Backendowe REST API w Laravel
├── frontend/              # Aplikacja SPA w React
├── python-service/        # Usługa obliczeniowa w Python
├── docker/                # Dockerfile i konfiguracja kontenerów
│   ├── backend/
│   ├── frontend/
│   ├── postgres/
│   └── python-service/
├── docs/                  # Dokumentacja techniczna projektu
├── .editorconfig          # Wspólne zasady formatowania plików
├── .gitattributes         # Normalizacja zakończeń linii
├── .gitignore             # Reguły ignorowania plików przez Git
├── .env.example           # Wzorzec wspólnej konfiguracji środowiska
├── docker-compose.yaml    # Konfiguracja Docker Compose
├── CONTRIBUTING.md        # Zasady współpracy zespołowej
└── README.md              # Główna dokumentacja projektu
```

## Uruchomienie projektu

### Wymagania

- Git.
- Docker Desktop z Docker Compose lub Docker Engine z Docker Compose.
- Uruchomiony silnik Docker.

Lokalna instalacja PHP, Composer, Node.js, Python oraz PostgreSQL
nie jest wymagana podczas korzystania ze środowiska Docker.

### Pierwsze uruchomienie

Wszystkie polecenia należy wykonywać w głównym katalogu repozytorium.

1. Przygotuj lokalny plik konfiguracji środowiska.

   Windows (PowerShell):

   ```powershell
   Copy-Item .env.example .env
   ```

   Linux / macOS:

   ```bash
   cp .env.example .env
   ```

   Nie nadpisuj istniejącego pliku `.env`. Dostosuj przykładowe
   hasła przed pierwszą inicjalizacją bazy danych.

2. Zbuduj obraz backendu i wygeneruj klucz aplikacji Laravel.

   ```bash
   docker compose build backend
   docker compose run --rm --no-deps -T backend php artisan key:generate --show --no-ansi
   ```

   Wygenerowany klucz zapisz jako `APP_KEY` w głównym pliku `.env`.
   Skopiuj całą wartość klucza, łącznie z prefiksem `base64:`
   oraz końcowym znakiem `=`.

   Nie udostępniaj wygenerowanego klucza ani nie umieszczaj go
   w repozytorium. Nie generuj nowego klucza, jeśli został
   już poprawnie skonfigurowany.

3. Uruchom PostgreSQL i usługę Python.

   ```bash
   docker compose up -d --wait postgres python-service
   ```

4. Wykonaj migracje bazy danych.

   ```bash
   docker compose run --rm --no-deps backend php artisan migrate
   ```

5. Zbuduj i uruchom całe środowisko.

   ```bash
   docker compose up -d --build --wait
   docker compose ps
   ```

### Dostęp do usług

| Usługa | Adres |
| --- | --- |
| React Frontend | http://localhost:5173 |
| Laravel Backend | http://localhost:8000 |
| Laravel Health Check | http://localhost:8000/api/health |
| Swagger UI | http://localhost:5173/api-docs |
| OpenAPI JSON | http://localhost:5173/api-docs/spec |
| PostgreSQL | 127.0.0.1:5432 |
| Python Service | http://python-service:8000 — wewnątrz Docker |
| Laravel Queue Worker | Usługa wewnętrzna |
| Mailpit | http://localhost:8025 |

Port PostgreSQL na hoście można zmienić za pomocą
zmiennej `POSTGRES_HOST_PORT`.

Mailpit umożliwia lokalne testowanie wiadomości resetujących hasło
bez korzystania z rzeczywistych kont pocztowych. SMTP pozostaje
dostępne wyłącznie w wewnętrznej sieci Docker.

Konfigurację poczty i resetowania hasła opisuje
[dokumentacja backendu](backend/README.md#resetowanie-hasła-i-poczta-elektroniczna-25).

### Codzienna praca

```bash
# Uruchomienie środowiska
docker compose up -d

# Status kontenerów
docker compose ps

# Podgląd logów
docker compose logs -f

# Wykonanie migracji
docker compose exec backend php artisan migrate

# Przebudowa i uruchomienie
docker compose up -d --build

# Zatrzymanie środowiska i usunięcie kontenerów
docker compose down

# Generowanie dokumentacji OpenAPI
docker compose exec backend php artisan l5-swagger:generate
```

### Automatyczne odświeżanie kodu

Kod źródłowy jest udostępniany kontenerom za pomocą bind mounts.

- React wykorzystuje Vite Hot Module Replacement.
- Laravel korzysta z aktualnego kodu przy kolejnych żądaniach HTTP.
- Python wykorzystuje mechanizm automatycznego przeładowywania Uvicorn.
- Queue Worker uruchamia `php artisan queue:work` jako proces ciągły
  (wymagane, aby egzekwować timeout pojedynczego zadania — szczegóły
  w [backend/README.md](backend/README.md)) i **nie** ładuje kodu na
  bieżąco: po zmianie plików zamontowanych do backendu/workera należy
  wykonać `docker compose restart queue-worker`.

Zmiany w zamontowanych katalogach kodu (poza Queue Workerem) nie
wymagają przebudowy obrazów.

Zmiana zależności, Dockerfile lub plików konfiguracyjnych spoza
zamontowanych katalogów wymaga przebudowy odpowiedniego obrazu.

Zależności aplikacji są instalowane wewnątrz obrazów Docker,
nie w lokalnym systemie operacyjnym.

### Trwałość danych

Dane PostgreSQL są przechowywane w nazwanym wolumenie `postgres_data`.
Zatrzymanie i ponowne utworzenie kontenerów nie powoduje utraty danych.

Polecenie `docker compose down -v` usuwa również wolumen bazy danych.
Nie należy go wykonywać, jeśli dane mają zostać zachowane.

Szczegółowe informacje znajdują się w [dokumentacji bazy danych](docs/database.md).

### Dokumentacja komponentów

- [Laravel Backend](backend/README.md)
- [React Frontend](frontend/README.md)
- [Python Service](python-service/README.md)
- [PostgreSQL](docs/database.md)
- [Komunikacja frontend–backend](docs/service-communication.md)
- [Model danych użytkownika i profilu](docs/core-data-model.md)
- [Kontrakt bezpieczeństwa M02](docs/security-contract.md)
- [Dokumentacja OpenAPI i Swagger UI](docs/openapi.md)

## Continuous Integration

Projekt wykorzystuje GitHub Actions do automatycznej
weryfikacji poprawności kodu.

Workflow zdefiniowany w `.github/workflows/ci.yaml`
uruchamiany jest automatycznie przy Pull Requestach
do gałęzi `main` oraz zmianach na tej gałęzi.

Proces CI składa się z czterech niezależnych zadań:

| Zadanie | Zakres weryfikacji |
| --- | --- |
| Backend | Composer, migracje, PHPUnit, Laravel Pint, generowanie i walidacja OpenAPI |
| Frontend | ESLint, Prettier, Vitest, TypeScript, Vite |
| Python Service | Zależności, pytest, Ruff |
| Docker | Walidacja Docker Compose i budowanie obrazów |

Zadania wykonywane są równolegle w niezależnych
środowiskach GitHub Actions.

Testy backendu korzystają z tymczasowej instancji
PostgreSQL 18 oraz osobnej bazy `mealmind_test`.

Proces CI nie wykorzystuje lokalnych danych
deweloperskich ani rzeczywistych danych dostępowych.

Wyniki weryfikacji dostępne są w zakładce Actions
oraz bezpośrednio w Pull Requestach.

Wszystkie wymagane kontrole muszą zakończyć się
powodzeniem przed zintegrowaniem zmian z gałęzią `main`.

## Standardy pracy zespołowej

Zasady współpracy, nazewnictwa gałęzi, tworzenia commitów,
Pull Requestów oraz zarządzania zadaniami opisano w pliku
[CONTRIBUTING.md](CONTRIBUTING.md).

## Zarządzanie projektem

Planowanie, podział odpowiedzialności, zależności pomiędzy zadaniami oraz monitorowanie postępu realizacji projektu odbywają się z wykorzystaniem GitHub Issues i GitHub Projects.

Rozwój aplikacji jest podzielony na kamienie milowe oraz tygodniowe sprinty.

## Zespół projektowy

- Filip Lisowski
- Konrad Fugiel
- Oliwier Hędrzak

## Status projektu

**W trakcie rozwoju — M01: Project Foundation**

Przygotowano strukturę repozytorium, standardy pracy zespołowej,
podstawowe komponenty aplikacji, wspólne środowisko
deweloperskie oparte na Docker Compose oraz konfigurację
ciągłej integracji z wykorzystaniem GitHub Actions.

Ustanowiono komunikację pomiędzy frontendem a backendem (format
odpowiedzi API, CORS, wspólny klient HTTP), komunikację backendu
z usługą Python (`PythonServiceClient`) oraz przetwarzanie zadań
asynchronicznych przez kolejkę Laravel (`POST /api/tasks`,
`GET /api/tasks/{id}`, ponowienia i backoff) wraz z demonstracją we
frontendzie — szczegóły w
[docs/service-communication.md](docs/service-communication.md).

Przedstawione funkcjonalności biznesowe oraz inteligentne
mechanizmy aplikacji opisują docelowe założenia projektu
i będą implementowane w ramach kolejnych kamieni milowych.
