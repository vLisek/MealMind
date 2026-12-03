# MealMind — Python Service

Niezależna usługa obliczeniowa projektu MealMind zbudowana w oparciu o **Python 3.13** oraz **FastAPI**, przeznaczona do obsługi modułów planowania posiłków, skanowania paragonów (OCR), rekomendacji oraz prognozowania (ML).

## Uruchomienie w Dockerze

Usługa Python jest częścią wspólnego środowiska Docker Compose.

Instrukcja pierwszego uruchomienia projektu znajduje się
w głównym [README.md](../README.md).

```bash
docker compose up -d
```

Usługa jest dostępna wewnątrz sieci Docker pod adresem:

`http://python-service:8000`

Port usługi nie jest publikowany na hoście.

Weryfikacja endpointu kontrolnego z kontenera Laravel:

```bash
docker compose exec backend curl --fail http://python-service:8000/health
```

Podgląd logów:

```bash
docker compose logs -f python-service
```

Docker Compose przekazuje konfigurację usługi z głównego
pliku `.env`, wykorzystując zmienne z prefiksem `PYTHON_`.

Katalogi `app/` i `tests/` są montowane w kontenerze
za pomocą bind mounts. Uvicorn automatycznie przeładowuje
aplikację po zmianie kodu.

Obraz Docker instaluje zależności uruchomieniowe
z pliku `requirements.txt`.

Testy i kontrolę jakości kodu można wykonać w tymczasowym
kontenerze z dodatkowymi zależnościami deweloperskimi:

```bash
docker compose run --rm --no-deps python-service sh -c "pip install --no-cache-dir -r requirements-dev.txt && pytest -v && ruff check . && ruff format --check ."
```

Po zmianie zależności lub Dockerfile należy wykonać:

```bash
docker compose up -d --build python-service
```

Poniższe sekcje opisują również możliwość instalacji
i uruchamiania usługi poza Dockerem.

## Wymagania

* Python `3.13` (zweryfikowano na `3.13.5`)

* `pip`

## Konfiguracja środowiska

Skopiuj przykładowy plik ze zmiennymi środowiskowymi:

```
cp .env.example .env

```

Plik `.env.example` zawiera wyłącznie bezpieczne wartości domyślne — rzeczywisty plik `.env` nie jest wersjonowany w Git i nie należy umieszczać w repozytorium żadnych sekretów ani kluczy API.

### Zmienne środowiskowe

| Zmienna | Domyślna wartość | Opis | 
| ----- | ----- | ----- | 
| `APP_NAME` | `MealMind Python Service` | Nazwa usługi wyświetlana w logach i `/health` | 
| `APP_ENV` | `development` | Środowisko uruchomieniowe | 
| `APP_VERSION` | `0.1.0` | Wersja usługi | 
| `LOG_LEVEL` | `INFO` | Poziom logowania (`DEBUG`, `INFO`, `WARNING`, `ERROR`) | 
| `HOST` | `0.0.0.0` | Adres nasłuchiwania serwera | 
| `PORT` | `8000` | Port wewnętrzny usługi | 

## Instalacja lokalna

### Windows (PowerShell)

```
py -3.13 -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements-dev.txt

```

### Linux / macOS

```
python3.13 -m venv .venv
source .venv/bin/activate
pip install -r requirements-dev.txt

```

Dla środowiska uruchomieniowego (bez narzędzi testowych i lintera) wystarczy zainstalować zależności z pliku `requirements.txt`:

```
pip install -r requirements.txt

```

## Uruchomienie usługi

```
uvicorn app.main:app --host 0.0.0.0 --port 8000

```

W trybie lokalnego developmentu z automatycznym przeładowywaniem kodu:

```
uvicorn app.main:app --host 0.0.0.0 --port 8000 --reload

```

### Endpoint echo (demo, zadanie #9)

`POST /echo` przyjmuje `{"message": "..."}` (string, 1–1000 znaków, nie
samą białą przestrzeń) i zwraca `200 {"message": "..."}` z dokładnie tą
samą treścią, bez modyfikacji. Nie ma efektów ubocznych — bezpieczny do
ponawiania. Pełny kontrakt i sposób wywołania z Laravel opisano w
[../docs/service-communication.md](../docs/service-communication.md).

### Endpoint kontrolny

`GET /health` zwraca status HTTP `200` oraz przykładową odpowiedź JSON:

```
{
  "status": "ok",
  "service": "MealMind Python Service",
  "environment": "development",
  "version": "0.1.0"
}

```

## Testy i jakość kodu

```
pytest -v
ruff check .
ruff format --check .

```

Automatyczne formatowanie kodu:

```
ruff format .

```

## Struktura katalogów

* `app/main.py` — inicjalizacja aplikacji FastAPI, obsługa błędów i endpoint `GET /health`

* `app/config.py` — konfiguracja zmiennych środowiskowych (`pydantic-settings`)

* `app/logging_config.py` — konfiguracja logowania zdarzeń

* `app/modules/echo/` — demonstracyjny endpoint `POST /echo` (zadanie #9),
  wykorzystywany przez `PythonServiceClient` backendu do weryfikacji
  komunikacji Laravel–Python; bez efektów ubocznych i logiki biznesowej

* `app/modules/meal_planner/` — moduł planowania posiłków i optymalizacji

* `app/modules/receipt_scanner/` — moduł OCR i parsowania paragonów

* `app/modules/ml_recommendations/` — moduł rekomendacji przepisów

* `app/modules/ml_forecasting/` — moduł prognozowania zapotrzebowania

* `tests/` — testy automatyczne (`pytest`)
