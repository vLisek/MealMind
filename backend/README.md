# MealMind — Backend

Backend REST API aplikacji MealMind zbudowany w Laravel 13.x. Opis całego projektu znajduje się w [README.md](../README.md) w katalogu głównym repozytorium, a zasady współpracy w [CONTRIBUTING.md](../CONTRIBUTING.md).

## Stan komponentu

Gotowy jest szkielet aplikacji Laravel, endpoint sprawdzający dostępność aplikacji (`GET /api/health`) oraz test tego endpointu.

Nie zostały jeszcze zaimplementowane: funkcjonalności biznesowe, uwierzytelnianie, modele domenowe oraz konfiguracja PostgreSQL. Do czasu realizacji konfiguracji bazy danych wykorzystywana jest domyślna baza SQLite ze szkieletu Laravela.

## Wymagania

- PHP `~8.5.0` — wersja przyjęta jako docelowa dla projektu (oczekuje na potwierdzenie zespołu). Composer rozwiązuje zależności dla PHP 8.5.0 (`config.platform.php` w `composer.json`).
- Rozszerzenia PHP: `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `phar`, `session`, `tokenizer`, `xml`, `xmlwriter` oraz `pdo_sqlite` (SQLite jest tymczasową bazą lokalną i testową).
- Composer 2.x.

Node.js i npm nie są potrzebne do uruchomienia API ani testów.

## Instalacja zależności

```bash
cd backend
composer install
```

## Przygotowanie lokalnego środowiska

Skopiuj plik przykładowej konfiguracji i wygeneruj klucz aplikacji:

```bash
cp .env.example .env
php artisan key:generate
```

W PowerShell zamiast `cp` użyj `Copy-Item .env.example .env`.

Plik `.env` jest lokalny i nie może być commitowany. Plik `.env.example` zawiera wyłącznie przykładowe wartości.

Domyślna konfiguracja korzysta z SQLite. Utwórz plik bazy danych i wykonaj migracje:

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate
```

## Uruchomienie aplikacji

```bash
php artisan serve
```

Aplikacja jest dostępna pod adresem `http://127.0.0.1:8000`.

## Testy

```bash
php artisan test
```

Sprawdzenie formatowania kodu PHP bez wprowadzania zmian:

```bash
php vendor/bin/pint --test
```

## Endpoint `GET /api/health`

Endpoint jest dostępny bez uwierzytelniania i sprawdza wyłącznie dostępność aplikacji. Nie weryfikuje stanu bazy danych ani innych usług.

```bash
curl -i http://127.0.0.1:8000/api/health
```

W systemie Windows użyj `curl.exe`.

Oczekiwana odpowiedź: kod HTTP `200`, nagłówek `Content-Type: application/json` oraz treść:

```json
{"status":"ok"}
```
