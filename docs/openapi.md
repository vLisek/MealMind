# Dokumentacja OpenAPI i Swagger UI (#27)

## Cel

Dokumentacja REST API aplikacji MealMind jest utrzymywana
w standardzie OpenAPI 3.1.0.

Jej zadaniem jest zapewnienie spójnego kontraktu komunikacji
pomiędzy backendem a frontendem, ułatwienie integracji
poszczególnych komponentów oraz umożliwienie interaktywnego
testowania endpointów.

## Technologie

| Element | Technologia |
| --- | --- |
| Standard dokumentacji | OpenAPI 3.1.0 |
| Integracja z Laravel | L5-Swagger 12.x |
| Definicje OpenAPI | swagger-php 7.x |
| Interfejs interaktywny | Swagger UI 5.x |
| Walidacja specyfikacji | openapi-spec-validator 0.9.0 |
| Automatyczna weryfikacja | GitHub Actions |

Dokumentacja jest definiowana za pomocą atrybutów PHP
z wykorzystaniem przestrzeni nazw `OpenApi\Spec`.

Zależności PHP są zarządzane przez Composer, a ich dokładne
wersje pozostają zapisane w `backend/composer.lock`.

## Organizacja kodu

Definicje dokumentacji są oddzielone od kontrolerów,
serwisów oraz pozostałej logiki biznesowej aplikacji.

```text
backend/
├── app/
│   ├── Http/
│   │   └── Middleware/
│   │       └── EnsureLocalApiDocumentation.php
│   └── OpenApi/
│       ├── Api.php
│       ├── Endpoints/
│       │   ├── AuthEndpoints.php
│       │   ├── IngredientEndpoints.php
│       │   ├── PasswordResetEndpoints.php
│       │   ├── ProfileEndpoints.php
│       │   ├── RecipeEndpoints.php
│       │   ├── SystemEndpoints.php
│       │   ├── TaskEndpoints.php
│       │   └── TwoFactorEndpoints.php
│       ├── Headers/
│       │   └── CommonHeaders.php
│       ├── Parameters/
│       │   ├── AuthParameters.php
│       │   ├── IngredientParameters.php
│       │   └── RecipeParameters.php
│       ├── Responses/
│       │   ├── CommonResponses.php
│       │   ├── IngredientResponses.php
│       │   └── TwoFactorResponses.php
│       └── Schemas/
│           ├── AuthSchemas.php
│           ├── DietarySchemas.php
│           ├── ErrorSchemas.php
│           ├── IngredientSchemas.php
│           ├── PasswordResetSchemas.php
│           ├── ProfileSchemas.php
│           ├── RecipeSchemas.php
│           ├── TaskSchemas.php
│           └── TwoFactorSchemas.php
├── config/
│   └── l5-swagger.php
├── resources/
│   └── views/
│       └── vendor/
│           └── l5-swagger/
│               └── index.blade.php
└── storage/
    └── api-docs/
        └── api-docs.json
```

Odpowiedzialność poszczególnych elementów:

- `Api.php` — metadane API, adres serwera, grupy endpointów
  oraz definicje mechanizmów uwierzytelniania.
- `Endpoints/` — operacje HTTP, parametry, wymagania
  uwierzytelniania oraz kody odpowiedzi.
- `Schemas/` — współdzielone struktury żądań, odpowiedzi
  i błędów.
- `Responses/` — współdzielone definicje odpowiedzi HTTP.
- `Headers/` — współdzielone nagłówki odpowiedzi.
- `Parameters/` — współdzielone parametry żądań.
- `EnsureLocalApiDocumentation.php` — ograniczenie dostępności
  dokumentacji do środowiska lokalnego.
- `l5-swagger.php` — konfiguracja generatora i Swagger UI.
- `index.blade.php` — konfiguracja interfejsu Swagger UI.

Plik `storage/api-docs/api-docs.json` jest generowany
automatycznie i nie jest przechowywany w repozytorium.

Źródłem dokumentacji pozostają atrybuty PHP.

## Generowanie dokumentacji

Wszystkie polecenia należy wykonywać w głównym katalogu
repozytorium MealMind.

Po pierwszym uruchomieniu środowiska lub zmianie definicji
OpenAPI należy wykonać:

```bash
docker compose exec backend php artisan l5-swagger:generate
```

Generator skanuje katalog `backend/app/OpenApi/`
i zapisuje specyfikację w pliku:

```text
backend/storage/api-docs/api-docs.json
```

W środowisku Docker plik znajduje się wewnątrz kontenera
backendu.

Dokumentacja nie jest automatycznie generowana przy każdym
żądaniu HTTP. Po zmianie definicji OpenAPI należy ponownie
uruchomić generator.

Po odtworzeniu kontenera backendu może być konieczne
ponowne wygenerowanie specyfikacji.

## Dostęp do dokumentacji

| Element | Adres lokalny |
| --- | --- |
| Swagger UI — zalecany | http://localhost:5173/api-docs |
| Specyfikacja JSON | http://localhost:5173/api-docs/spec |
| Swagger UI — bezpośrednio | http://localhost:8000/api-docs |
| Specyfikacja JSON — bezpośrednio | http://localhost:8000/api-docs/spec |
| REST API | http://localhost:8000/api |

Zalecanym adresem do interaktywnego testowania API jest
`http://localhost:5173/api-docs`.

### Proxy Vite

Swagger UI jest udostępniany przez backend Laravel,
natomiast serwer deweloperski Vite przekazuje żądania
dotyczące dokumentacji do backendu.

```text
Browser
  |
  | http://localhost:5173/api-docs
  v
Vite Dev Server
  |
  | http://backend:8000/api-docs
  v
Laravel / L5-Swagger
```

Proxy obejmuje wyłącznie ścieżkę `/api-docs`
oraz jej podścieżki.

Żądania REST API wykonywane przez Swagger UI nadal trafiają
bezpośrednio do `http://localhost:8000/api`.

Dzięki temu przeglądarka wysyła origin zgodny z istniejącą
konfiguracją CORS i CSRF.

Adres docelowy proxy jest określany przez zmienną
`MEALMIND_DOCS_PROXY_TARGET`, przekazywaną do kontenera
frontendowego przez Docker Compose.

Poza Dockerem domyślnym adresem docelowym jest
`http://127.0.0.1:8000`.

Proxy działa w trybie deweloperskim Vite i jest wyłączone
w konfiguracji trybu preview.

Zmiana konfiguracji Swagger UI nie wymaga osłabiania
mechanizmów uwierzytelniania, autoryzacji, CORS ani CSRF.

### Dostępność środowiskowa

Dokumentacja jest dostępna wyłącznie wtedy, gdy środowisko
aplikacji Laravel ma wartość `local`.

Middleware `EnsureLocalApiDocumentation` ogranicza dostęp
do interfejsu Swagger UI, specyfikacji oraz powiązanych
zasobów dokumentacji.

W pozostałych środowiskach, w tym `production` i `testing`,
żądania tych zasobów powinny zwracać HTTP 404.

Generowanie specyfikacji za pomocą polecenia Artisan
pozostaje dostępne również w CI.

Udostępnienie dokumentacji poza środowiskiem lokalnym
wymaga odrębnej decyzji architektonicznej i określenia
zasad kontroli dostępu.

## Zakres dokumentacji

Dokumentacja obejmuje 42 operacje API: 18 z M01 i M02 (16 z #27 oraz
2 operacje profilu z #30), 7 operacji katalogu produktów z #45,
12 operacji słowników, książki kucharskiej, skalowania i zdjęć z #47,
odczyt wartości odżywczych przepisu z #48, 2 operacje dietetyczne z #49
oraz 2 operacje publicznego katalogu przepisów z #50.

| Metoda | Endpoint | Uwierzytelnianie |
| --- | --- | --- |
| GET | `/health` | Publiczny |
| GET | `/status` | Publiczny |
| POST | `/tasks` | Bearer JWT |
| GET | `/tasks/{task}` | Bearer JWT, właściciel zasobu |
| POST | `/auth/register` | Publiczny |
| POST | `/auth/login` | Dane logowania, CSRF |
| POST | `/auth/refresh` | Refresh cookie, CSRF |
| POST | `/auth/logout` | Opcjonalne refresh cookie, CSRF |
| GET | `/auth/me` | Bearer JWT |
| POST | `/auth/forgot-password` | Publiczny |
| POST | `/auth/reset-password` | Token resetujący |
| POST | `/auth/2fa/setup` | Bearer JWT, aktualne hasło |
| POST | `/auth/2fa/confirm` | Bearer JWT, kod TOTP |
| DELETE | `/auth/2fa` | Bearer JWT, ponowne uwierzytelnienie |
| POST | `/auth/2fa/recovery-codes` | Bearer JWT, ponowne uwierzytelnienie |
| POST | `/auth/2fa/verify` | Challenge token, drugi składnik, CSRF |
| GET | `/profile` | Bearer JWT |
| PATCH | `/profile` | Bearer JWT |
| GET | `/ingredients` | Bearer JWT |
| GET | `/ingredients/{ingredient}` | Bearer JWT |
| GET | `/admin/ingredients` | Bearer JWT, administrator |
| GET | `/admin/ingredients/{ingredient}` | Bearer JWT, administrator |
| POST | `/admin/ingredients` | Bearer JWT, administrator |
| PATCH | `/admin/ingredients/{ingredient}` | Bearer JWT, administrator |
| DELETE | `/admin/ingredients/{ingredient}` | Bearer JWT, administrator |
| GET | `/units` | Bearer JWT |
| GET | `/recipe-categories` | Publiczny lub opcjonalny Bearer JWT |
| GET | `/recipe-tags` | Bearer JWT |
| GET | `/recipes/public` | Publiczny lub opcjonalny Bearer JWT |
| GET | `/recipes/public/tags` | Publiczny lub opcjonalny Bearer JWT |
| GET | `/recipes` | Bearer JWT |
| POST | `/recipes` | Bearer JWT |
| GET | `/recipes/{recipe}` | Publiczny lub Bearer JWT (prywatny: właściciel) |
| PATCH | `/recipes/{recipe}` | Bearer JWT, właściciel zasobu |
| DELETE | `/recipes/{recipe}` | Bearer JWT, właściciel zasobu |
| GET | `/recipes/{recipe}/scaled` | Publiczny lub Bearer JWT (prywatny: właściciel) |
| GET | `/recipes/{recipe}/nutrition` | Publiczny lub Bearer JWT (prywatny: właściciel) |
| GET | `/recipes/{recipe}/dietary-classification` | Publiczny lub Bearer JWT (prywatny: właściciel) |
| GET | `/recipes/{recipe}/compatibility` | Bearer JWT, właściciel lub publiczny, profil z JWT |
| GET | `/recipes/{recipe}/image` | Publiczny lub Bearer JWT (prywatny: właściciel) |
| POST | `/recipes/{recipe}/image` | Bearer JWT, właściciel zasobu |
| DELETE | `/recipes/{recipe}/image` | Bearer JWT, właściciel zasobu |

Wszystkie ścieżki są względne wobec adresu bazowego API:

`http://localhost:8000/api`

Szczegółowe zasady uwierzytelniania, autoryzacji,
limitowania żądań oraz obsługi błędów opisuje
[kontrakt bezpieczeństwa](security-contract.md).

Kontrakt komunikacji pomiędzy komponentami opisuje
[dokumentacja komunikacji usług](service-communication.md).

## Uwierzytelnianie w Swagger UI

### Bearer JWT

Swagger UI definiuje mechanizm bezpieczeństwa `bearerAuth`
typu HTTP Bearer.

Aby wykonać żądanie wymagające JWT:

1. Otwórz Swagger UI przez port 5173.
2. Wykonaj `POST /auth/login`.
3. Skopiuj wartość `data.access_token`.
4. Kliknij `Authorize`.
5. Wprowadź token w sekcji `bearerAuth`, bez prefiksu `Bearer`.
6. Wykonaj żądanie do chronionego endpointu.

Jeżeli konto posiada aktywne TOTP, należy najpierw zakończyć
drugi etap logowania przez `POST /auth/2fa/verify`.

Swagger UI automatycznie dodaje nagłówek:

```text
Authorization: Bearer <access_token>
```

Token nie jest zapisywany trwale przez Swagger UI.
Po odświeżeniu strony należy ponownie przeprowadzić
autoryzację.

Opcja `Logout` w oknie `Authorize` usuwa token z interfejsu,
ale nie unieważnia sesji po stronie backendu.

Do zakończenia sesji należy wykorzystać
`POST /auth/logout`.

### Refresh cookie

Mechanizm `refreshCookie` dokumentuje ciasteczko
`mealmind_refresh`.

Ciasteczko jest ustawiane i przesyłane przez przeglądarkę.
Nie należy ręcznie wprowadzać jego wartości w Swagger UI.

Interfejs wykorzystuje opcję `withCredentials: true`,
umożliwiającą przesyłanie ciasteczek podczas komunikacji
z backendem zgodnie z konfiguracją CORS.

Po wykonaniu `POST /auth/refresh` należy zaktualizować
access token w oknie `Authorize`.

Szczegółowe właściwości ciasteczka, mechanizm rotacji
i wykrywanie ponownego użycia tokena opisuje
[kontrakt bezpieczeństwa](security-contract.md).

### CSRF

Następujące operacje wymagają nagłówka
`X-MealMind-CSRF` o wartości `1`:

- `POST /auth/login`
- `POST /auth/refresh`
- `POST /auth/logout`
- `POST /auth/2fa/verify`

Żądania muszą posiadać poprawny origin oraz typ zawartości
`application/json`.

Dla operacji `refresh` i `logout` w Swagger UI należy
przekazać pusty obiekt JSON:

```json
{}
```

Nie należy zmieniać konfiguracji zabezpieczeń backendu
w celu wykonania żądań przez Swagger UI.

### Ochrona danych

Dokumentacja nie może zawierać rzeczywistych sekretów,
haseł użytkowników, tokenów JWT, refresh tokenów,
sekretów TOTP ani kodów odzyskiwania.

Przykłady zawarte w specyfikacji wykorzystują wyłącznie
fikcyjne dane.

Zapisywanie autoryzacji pomiędzy odświeżeniami strony
oraz zewnętrzny walidator Swagger UI są wyłączone.

Zasoby JavaScript i CSS Swagger UI są dostarczane lokalnie.

Podczas testowania TOTP nie należy przekazywać sekretów
ani adresów `otpauth://` do zewnętrznych generatorów QR.

## Standard dokumentowania endpointów

Każdy nowy endpoint REST API oraz każda zmiana istniejącego
kontraktu API wymaga aktualizacji definicji OpenAPI
w ramach tego samego Pull Requesta.

Definicje należy umieszczać w odpowiednich klasach
w katalogu `backend/app/OpenApi/`.

Każda operacja powinna określać:

- Metodę HTTP oraz ścieżkę względną wobec adresu bazowego API.
- Unikalny `operationId`.
- Grupę tematyczną (`tags`).
- Opis przeznaczenia i działania operacji.
- Wymagania uwierzytelniania i autoryzacji.
- Parametry ścieżki, zapytania oraz nagłówki.
- Schemat żądania i jego ograniczenia walidacyjne.
- Schematy odpowiedzi oraz właściwe kody HTTP.
- Istotne nagłówki odpowiedzi i ograniczenia liczby żądań.

Operacje publiczne powinny jawnie deklarować `security: []`.
Operacje chronione powinny wskazywać odpowiedni mechanizm
bezpieczeństwa, np. `bearerAuth`.

### Współdzielone komponenty

Powtarzające się definicje należy wydzielać do komponentów
OpenAPI i wykorzystywać za pomocą odwołań `$ref`.

Przykładowe komponenty:

| Komponent | Przeznaczenie |
| --- | --- |
| `ApiError` | Standardowy format błędu API |
| `ValidationError` | Błędy walidacji danych |
| `AuthUser` | Dane uwierzytelnionego użytkownika |
| `Unauthorized` | Brak poprawnego uwierzytelnienia JWT |
| `UnprocessableEntity` | Niepoprawne dane żądania |
| `TooManyRequests` | Przekroczenie limitu żądań |
| `AuthCsrfHeader` | Wymagany nagłówek CSRF |
| `CacheControlNoStore` | Zakaz przechowywania odpowiedzi w cache |

Nie należy tworzyć osobnych definicji dla identycznych
struktur danych i odpowiedzi.

### Przykład definicji operacji

Poniższy przykład przedstawia uproszczoną definicję
publicznego endpointu kontrolnego.

```php
use OpenApi\Spec as OA;

#[OA\Operation\Get(
    path: '/health',
    operationId: 'health',
    summary: 'Sprawdzenie dostępności API',
    tags: ['System'],
    security: [],
    responses: [
        new OA\Response(
            response: 200,
            description: 'API jest dostępne.',
            content: new OA\Schema(
                type: 'object',
                required: ['status'],
                properties: [
                    'status' => new OA\Schema(
                        type: 'string',
                        const: 'ok',
                    ),
                ],
            ),
        ),
        new OA\Response(
            ref: '#/components/responses/InternalServerError',
            response: 500,
        ),
    ],
)]
```

Przykład ma charakter instruktażowy. Kompletna definicja
endpointu znajduje się w `SystemEndpoints.php`.

Po wprowadzeniu zmian należy wygenerować specyfikację,
przeprowadzić jej walidację i sprawdzić zmodyfikowane
operacje w Swagger UI.

## Model dojrzałości Richardsona

REST API MealMind wykorzystuje założenia drugiego poziomu
modelu dojrzałości Richardsona (Richardson Maturity Model).

| Element | Zastosowanie w MealMind |
| --- | --- |
| Zasoby | Odrębne adresy reprezentujące zasoby API |
| GET | Pobieranie danych i stanu zasobów |
| POST | Tworzenie zasobów i wykonywanie operacji |
| PATCH | Częściowa aktualizacja zasobów |
| DELETE | Usuwanie zasobów lub konfiguracji |
| Statusy HTTP | Informowanie o wyniku operacji |

Metody HTTP oraz kody odpowiedzi są dobierane zgodnie
z semantyką wykonywanych operacji.

Przykładowo rejestracja użytkownika zwraca `201 Created`,
przyjęcie zadania asynchronicznego `202 Accepted`,
a niepoprawne dane żądania `422 Unprocessable Content`.

Operacje związane z uwierzytelnianiem mogą mieć charakter
operacji procesowych, np. logowanie lub odnowienie sesji.

Projekt nie wymaga implementacji HATEOAS, stanowiącego
element trzeciego poziomu modelu Richardsona.

## Walidacja specyfikacji

Do niezależnej walidacji wygenerowanej specyfikacji
wykorzystywany jest `openapi-spec-validator` w wersji `0.9.0`.

Walidacja jest wykonywana w tymczasowym kontenerze
Python 3.13, bez instalowania dodatkowych zależności
w aplikacjach MealMind.

Najpierw należy wygenerować aktualną specyfikację:

```bash
docker compose exec -T backend php artisan l5-swagger:generate
```

Następnie uruchomić walidator:

```bash
docker compose exec -T backend cat storage/api-docs/api-docs.json | docker run --rm -i python:3.13-slim-bookworm sh -c 'python -m pip install --disable-pip-version-check --root-user-action=ignore --quiet openapi-spec-validator==0.9.0 && openapi-spec-validator -'
```

Oczekiwany wynik:

```text
stdin: OK
```

## Continuous Integration

Workflow `.github/workflows/ci.yaml` zawiera w jobie
Backend dodatkowe kroki:

- `Generate OpenAPI specification`
- `Validate OpenAPI specification`

Specyfikacja jest generowana i walidowana automatycznie
przy Pull Requestach do `main` oraz zmianach na tej gałęzi.

Błąd generowania lub walidacji powoduje niepowodzenie
joba Backend.

Walidacja potwierdza zgodność struktury dokumentacji
ze standardem OpenAPI, ale nie gwarantuje zgodności
kontraktu z rzeczywistym zachowaniem aplikacji.

Za aktualność kontraktów odpowiadają autorzy zmian,
a ich poprawność podlega weryfikacji podczas code review
oraz testów aplikacji.
