# MealMind — Backend

Backend REST API aplikacji MealMind zbudowany w Laravel 13.x. Opis całego projektu znajduje się w [README.md](../README.md) w katalogu głównym repozytorium, a zasady współpracy w [CONTRIBUTING.md](../CONTRIBUTING.md).

## Stan komponentu

Gotowy jest szkielet aplikacji Laravel, endpoint sprawdzający dostępność aplikacji (`GET /api/health`) oraz połączenie z bazą PostgreSQL wraz z konfiguracją bazy testowej. Opis konfiguracji bazy danych znajduje się w [docs/database.md](../docs/database.md).

Nie zostały jeszcze zaimplementowane: funkcjonalności biznesowe, uwierzytelnianie, modele domenowe oraz wspólne środowisko Docker Compose.

## Wymagania

- PHP `~8.5.0` — wersja przyjęta jako docelowa dla projektu (oczekuje na potwierdzenie zespołu). Composer rozwiązuje zależności dla PHP 8.5.0 (`config.platform.php` w `composer.json`).
- Rozszerzenia PHP: `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `phar`, `session`, `tokenizer`, `xml`, `xmlwriter` oraz `pdo_pgsql` (obsługa PostgreSQL).
- PostgreSQL 18, uruchomiony lokalnie w kontenerze (do czasu przygotowania Docker Compose opisano go w [docs/database.md](../docs/database.md)).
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

Backend łączy się z PostgreSQL. Uruchom bazę zgodnie z instrukcją w [docs/database.md](../docs/database.md), ustaw w `.env` hasło `DB_PASSWORD` zgodne z hasłem użytkownika w kontenerze i sprawdź połączenie oraz wykonaj migracje:

```bash
php artisan config:clear
php artisan db:show
php artisan migrate
```

## Uruchomienie aplikacji

```bash
php artisan serve
```

Aplikacja jest dostępna pod adresem `http://127.0.0.1:8000`.

## Testy

Testy korzystają z PostgreSQL i osobnej bazy `mealmind_test` (nazwa jest wymuszona w `tests/bootstrap.php`), więc kontener z bazą musi być uruchomiony. Przy zbuforowanej konfiguracji (`config:cache`) testy przerwą się z komunikatem; wtedy uruchom `php artisan config:clear`. Testy uruchamiamy sekwencyjnie.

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
