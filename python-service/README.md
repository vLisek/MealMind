# MealMind — Python Service

Niezależna usługa obliczeniowa projektu MealMind zbudowana w oparciu o **Python 3.13** oraz **FastAPI**, przeznaczona do obsługi modułów planowania posiłków, skanowania paragonów (OCR), rekomendacji oraz prognozowania (ML).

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

* `app/modules/meal_planner/` — moduł planowania posiłków i optymalizacji

* `app/modules/receipt_scanner/` — moduł OCR i parsowania paragonów

* `app/modules/ml_recommendations/` — moduł rekomendacji przepisów

* `app/modules/ml_forecasting/` — moduł prognozowania zapotrzebowania

* `tests/` — testy automatyczne (`pytest`)
