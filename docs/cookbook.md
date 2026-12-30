# Zarządzanie przepisami i książka kucharska (#47)

Dokument opisuje wdrożony moduł zarządzania własnymi przepisami użytkownika
(książka kucharska), zarządzania zdjęciami oraz integracji z katalogiem
produktów (#45) i konwersją/skalowaniem jednostek (#46).

Model danych: [recipes-data-model.md](recipes-data-model.md).
Publiczny katalog przepisów: [public-recipe-catalog.md](public-recipe-catalog.md).
Kontrakt OpenAPI: [openapi.md](openapi.md).

## 1. Zakres REST API

Operacje modyfikujące, lista własnych przepisów (`/api/recipes`), słowniki
edytora (`/api/units`, `/api/recipe-tags`) oraz ocena zgodności z profilem
(`/compatibility`) wymagają Bearer JWT (limit `authenticated-api`: 60 żądań / minutę).
Współdzielone endpointy odczytu przepisów i słowników publicznych używają
opcjonalnego Bearer JWT (`AuthenticateJwtOptional`) — szczegółowy kontrakt
dostępu gości opisuje [public-recipe-catalog.md](public-recipe-catalog.md).

| Metoda | Ścieżka | Przeznaczenie |
| --- | --- | --- |
| GET | `/api/units` | Słownik aktywnych jednostek miary (opcjonalnie `?dimension=mass\|volume\|count`) |
| GET | `/api/recipe-categories` | Wspólny słownik kategorii przepisów (`RecipeCategorySeeder`, dostępny także gościom) |
| GET | `/api/recipe-tags` | Wyszukiwanie współdzielonych tagów do formularza książki kucharskiej (`?q=...&limit=...`) |
| GET | `/api/recipes` | Lista własnych przepisów z wyszukiwaniem (`q`), filtrami, sortowaniem i paginacją |
| POST | `/api/recipes` | Transakcyjne utworzenie przepisu ze składnikami, krokami i tagami |
| GET | `/api/recipes/{recipe}` | Szczegóły przepisu (publicznego także dla gościa; prywatnego tylko dla właściciela, inaczej `404`) |
| PATCH | `/api/recipes/{recipe}` | Częściowa, transakcyjna aktualizacja własnego przepisu |
| DELETE | `/api/recipes/{recipe}` | Usunięcie własnego przepisu wraz z plikiem zdjęcia |
| GET | `/api/recipes/{recipe}/scaled` | Skalowanie ilości składników (`?servings=1..100`) bez zapisu (także dla gości dla przepisów publicznych) |
| GET | `/api/recipes/{recipe}/nutrition` | [Wartości odżywcze](recipe-nutrition.md) dla całego przepisu, jednej porcji i opcjonalnego `?servings=1..100` |
| GET | `/api/recipes/{recipe}/dietary-classification` | Ogólna klasyfikacja dietetyczna (także dla gości dla przepisów publicznych) |
| GET | `/api/recipes/{recipe}/compatibility` | Ocena zgodności przepisu z profilem zalogowanego użytkownika (wyłącznie JWT) |
| GET | `/api/recipes/{recipe}/image` | Pobranie zdjęcia przepisu zgodnie z własnością i widocznością |
| POST | `/api/recipes/{recipe}/image` | Przesłanie lub bezpieczne zastąpienie zdjęcia (`multipart/form-data`) |
| DELETE | `/api/recipes/{recipe}/image` | Usunięcie zdjęcia przepisu (idempotentne) |

## 2. Własność, widoczność i bezpieczeństwo

- Właściciel przepisu (`owner_type = 'user'`, `user_id`) jest zawsze ustalany
  z uwierzytelnionego tokenu JWT; próba przesłania pól własności lub pochodzenia
  zwraca `422 validation_failed`.
- `RecipePolicy` (bez globalnego `Gate::before`):
  - cudzy przepis `private` (także dla administratora oraz gościa) zwraca `404 not_found`
    na wszystkich operacjach, w tym odczytach odżywiania, klasyfikacji, zgodności i zdjęcia;
  - cudzy przepis `public` lub systemowy (`owner_type = 'system'`) jest dostępny
    do odczytu, skalowania, wartości odżywczych i ogólnej klasyfikacji, natomiast
    modyfikacja/usunięcie zwraca `403 forbidden`.
- Zapis i aktualizacja przepisu odbywają się w jednej transakcji PostgreSQL
  (`RecipeService`), a tworzenie tagów korzysta z `INSERT ... ON CONFLICT DO NOTHING`
  (`RecipeTagResolver`) w kolejności posortowanej po slugu.

## 3. Integracja z #45 i #46

- Nowe składniki wymagają aktywnego produktu z centralnego katalogu (`#45`),
  aktywnej jednostki ze słownika (`#46`) oraz dodatniej ilości dziesiętnej
  (tekst z kropką, do 6 miejsc po przecinku).
- Przy edycji istniejącego przepisu (`PATCH`) zachowanie nieaktywnego produktu,
  nieaktywnej jednostki lub składnika opisowego jest dozwolone wyłącznie dla
  istniejącego wiersza wskazanego własnym `id` (bez obejścia walidacji nowych wierszy).
- Każdy zapisany składnik jest normalizowany przez `RecipeIngredientNormalizer::apply()`
  (jednostki bez standardowego przelicznika, np. szczypta, czyszczą `normalized_*`
  bez blokowania zapisu).
- Skalowanie porcji (`GET /api/recipes/{recipe}/scaled?servings=N`) wywołuje
  wyłącznie `RecipeScaler::scale()` i nie modyfikuje danych przepisu.

## 4. Zarządzanie zdjęciami i trwały magazyn

- Zdjęcia są przechowywane wyłącznie na prywatnym dysku Laravel Storage
  `recipe_images` (`storage/app/recipe-images`), zamontowanym w `docker-compose.yaml`
  na nazwanym wolumenie `recipe_images_data` (zachowywanym po `docker compose down` / `up`).
- Obrazy nigdy nie są zapisywane jako Base64 w bazie ani udostępniane pod
  publicznym katalogiem `public/storage`.
- Walidacja zawartości (`RecipeImageInspector`, `finfo` + `getimagesize()`):
  - dozwolone formaty: `image/jpeg`, `image/png`, `image/webp` (bez SVG);
  - maksymalny rozmiar: **5 MB** (`5 242 880` bajtów; limit PHP w obrazie Dockera podniesiony do `8M`/`12M`);
  - wymiary: **100×100** – **4096×4096 px**;
  - nazwy plików generowane wyłącznie po stronie serwera (UUID + rozszerzenie ze zweryfikowanego MIME).
- Współbieżność i bezpieczeństwo operacji (`RecipeImageService`):
  - zastępowanie i usuwanie blokuje wiersz `recipes` (`lockForUpdate()`);
  - nowy plik jest zapisywany przed transakcją DB, a stary usuwany dopiero po jej commicie
    (błąd DB usuwa nowy plik i zachowuje dotychczasowe zdjęcie);
  - w `GET /api/recipes/{recipe}/image` autoryzacja `RecipePolicy::view` działa zawsze
    **przed** obsługą `ETag`/`304`, a odpowiedzi zawierają `X-Content-Type-Options: nosniff`
    oraz `Cache-Control: private, no-store` dla przepisów prywatnych (`no-cache` + `ETag` dla publicznych).
