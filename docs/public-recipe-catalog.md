# Publiczny katalog przepisów (#50)

Dokument opisuje wdrożony moduł publicznego katalogu przepisów w aplikacji MealMind,
udostępniający przeglądanie, wyszukiwanie, filtrowanie, sortowanie, paginację oraz
szczegóły publicznych przepisów zarówno niezalogowanym gościom, jak i zalogowanym
użytkownikom.

Powiązane dokumenty:
- model danych przepisów: [recipes-data-model.md](recipes-data-model.md);
- książka kucharska i zarządzanie zdjęciami: [cookbook.md](cookbook.md);
- konwersja jednostek i skalowanie: [unit-conversion.md](unit-conversion.md);
- wartości odżywcze: [recipe-nutrition.md](recipe-nutrition.md);
- kontrakt OpenAPI: [openapi.md](openapi.md);
- kontrakt bezpieczeństwa: [security-contract.md](security-contract.md).

## 1. Zakres REST API i model dostępu

Publiczny katalog współdzieli zasoby i logikę domeny z modułami #46, #47, #48 i #49
bez duplikowania modeli danych ani równoległych endpointów.

| Metoda | Ścieżka | Dostęp | Limit |
| --- | --- | --- | --- |
| GET | `/api/recipes/public` | Publiczny lub Bearer JWT (wyłącznie `visibility = 'public'`) | `public-catalog` (60/min) |
| GET | `/api/recipes/public/tags` | Publiczny lub Bearer JWT (wyłącznie tagi publicznych przepisów) | `public-catalog` (60/min) |
| GET | `/api/recipe-categories` | Publiczny lub Bearer JWT | `public-catalog` (60/min) |
| GET | `/api/recipes/{recipe}` | Publiczny zasób lub właściciel prywatnego (`404` inaczej) | `public-catalog` (60/min) |
| GET | `/api/recipes/{recipe}/scaled` | Publiczny zasób lub właściciel prywatnego (`404` inaczej) | `public-catalog` (60/min) |
| GET | `/api/recipes/{recipe}/nutrition` | Publiczny zasób lub właściciel prywatnego (`404` inaczej) | `public-catalog` (60/min) |
| GET | `/api/recipes/{recipe}/dietary-classification` | Publiczny zasób lub właściciel prywatnego (`404` inaczej) | `public-catalog` (60/min) |
| GET | `/api/recipes/{recipe}/image` | Publiczny zasób lub właściciel prywatnego (`404` inaczej) | `recipe-image` (60/min) |
| GET | `/api/recipes/{recipe}/compatibility` | Wyłącznie Bearer JWT (profil z tokenu, zasób wg `RecipePolicy::view`) | `authenticated-api` (60/min) |

Zasady uwierzytelniania opcjonalnego (`AuthenticateJwtOptional`):
- brak nagłówka `Authorization` uruchamia żądanie w trybie gościa (`$request->user() === null`);
- przesłanie niepoprawnego, wygasłego lub unieważnionego tokenu Bearer **zawsze zwraca `401`**,
  bez cichego przechodzenia w tryb anonimowy;
- wszystkie odpowiedzi publicznego katalogu, szczegółów, skalowania, wartości odżywczych
  i klasyfikacji zwracają `Cache-Control: no-store` (z wyjątkiem publicznych zdjęć
  obsługujących `no-cache` + `ETag` po uprzedniej autoryzacji `RecipePolicy::view`).

## 2. Zasady widoczności, spójność migawki i ochrona danych

- `GET /api/recipes/public` zawsze ogranicza wyniki w SQL do `visibility = 'public'`
  (zarówno przepisów użytkowników, jak i systemowych). Parametr `visibility` jest
  niedozwolony i zwraca `422 validation_failed`.
- Odczyty listy publicznej (`RecipeSearch`), szczegółów (`RecipeController::show`),
  skalowania (`ScaleRecipeRequest`), wartości odżywczych (#48), klasyfikacji (#49)
  oraz zdjęcia (`RecipeImageController::show`) wykonują autoryzację, liczenie paginacji
  i ładowanie powiązanych relacji w jednej transakcji PostgreSQL
  `REPEATABLE READ, READ ONLY` (`ReadSnapshot`), dzięki czemu równoległe przełączenie
  przepisu na prywatny z aktualizacją treści lub zdjęcia nie może ujawnić prywatnych
  zmian w odpowiedzi odczytu autoryzowanego na wcześniejszej wersji.
- Zmiana widoczności przepisu (`PATCH /api/recipes/{recipe}`) natychmiast odzwierciedla
  się w wynikach listy publicznej, licznikach paginacji, `GET /api/recipes/public/tags`,
  szczegółach, skalowaniu, wartościach odżywczych, klasyfikacji oraz dostępie do zdjęcia.
- Cudzy przepis prywatny zwraca `404 not_found` gościom, innym użytkownikom oraz
  administratorom.
- Publiczne zasoby (`RecipeResource`, `RecipeDetailResource`) nie ujawniają danych
  osobowych właściciela (`user_id`, adresu e-mail ani obiektu `user`). Szczegóły przepisu
  zwracają wyłącznie logiczne pole `is_owner` wyznaczane względem bieżącego tokenu JWT
  (dla gościa zawsze `false`).
- Chroniony słownik `GET /api/recipe-tags` pozostaje dostępny wyłącznie dla zalogowanych
  użytkowników w formularzu edycji własnych przepisów. Publiczny endpoint
  `GET /api/recipes/public/tags` zwraca wyłącznie tagi przypisane do co najmniej jednego
  publicznie widocznego przepisu.

## 3. Sortowanie, filtrowanie, wyszukiwanie i paginacja (SFWP)

Wszystkie operacje wykonują się w PostgreSQL (`RecipeSearch::paginateForPublic()`)
przed paginacją, z deterministycznym porządkiem dodatkowym według `id`:

| Parametr | Typ / zakres | Zachowanie |
| --- | --- | --- |
| `q` | tekst, maks. 100 znaków | Każde słowo musi wystąpić w `title` (`ILIKE`) lub w pojedynczym przypisanym tagu (`name` / `slug`). |
| `category_id` | liczba całkowita `>= 1` | Dokładne dopasowanie kategorii przepisu. |
| `tag` | tekst, maks. 100 znaków | Dokładne dopasowanie slugu tagu. |
| `max_preparation_time` | liczba całkowita `0..10080` | Wyłącznie przepisy ze znanym czasem `<=` podanej wartości. |
| `diet` | `vegan \| vegetarian \| pescatarian` | Wyłącznie przepisy z potwierdzoną zgodnością (`status = present`) wg reguł #49. |
| `sort` | `created_at \| title \| preparation_time_minutes` | Domyślnie `created_at`. Przygotowane do rozszerzenia o zagregowaną ocenę w #53. |
| `direction` | `asc \| desc` | Domyślnie `asc` dla `title` i `preparation_time_minutes`, `desc` dla `created_at`. |
| `page` | `1..1000000` | Domyślnie `1`. |
| `per_page` | `1..50` | Domyślnie `12`. |

Nieznane lub niepoprawne parametry zwracają `422 validation_failed`.

### Semantyka filtrowania dietetycznego (`PublicRecipeDietaryFilter`)

Filtr `diet` działa w SQL w pełnej zgodności z `RecipeDietaryClassifier` oraz
`IngredientDietaryClassifier` (#49), bez utrwalanych flag i bez wczytywania całego
katalogu do pamięci PHP:

- przepis spełnia filtr `vegan`, `vegetarian` lub `pescatarian` wyłącznie wtedy, gdy
  zawiera co najmniej jeden składnik i **każdy** jego wiersz `recipe_ingredients`
  klasyfikuje się jako `present` dla wybranej diety;
- puste przepisy, składniki opisowe (`ingredient_id IS NULL`), brakujące oceny,
  oceny o statusie `unknown`, oceny historyczne bez wiarygodnego źródła (`source`)
  oraz sprzeczne dowody dietetyczne (w tym ograniczenia mięsne `beef`/`pork`)
  nie mogą potwierdzić zgodności; podobnie historyczne oceny wykluczające bez
  wiarygodnego źródła są traktowane jako `unknown` i nie obalają udokumentowanej
  zgodności;
- uwzględniana jest hierarchia diet (`vegan` implikuje `vegetarian` i `pescatarian`,
  `vegetarian` implikuje `pescatarian`), o ile nie zachodzi konflikt z oceną `absent`
  na luźniejszej diecie lub z obecnością mięsa — dlatego udokumentowane `vegan=present`
  przy bezpośrednim `vegetarian=unknown` daje wynik `status = present` dla `vegetarian`
  (nawet przy `incomplete = true`) i jest uwzględniane przez filtr `diet=vegetarian`;
- `omnivore` i `flexitarian` nie są obsługiwane jako filtr twardy (`422`);
- nazwy i tagi przepisów nigdy nie stanowią dowodu zgodności z dietą.

## 4. Prezentacja niekompletnych danych żywieniowych i klasyfikacyjnych

Widok szczegółów przepisu (`/catalog/:recipeId` oraz `/recipes/:recipeId`) integruje
moduły #46, #48 i #49 bez powielania obliczeń po stronie frontendu:

- **Skalowanie i wartości odżywcze:** zmiana liczby porcji (zakres `1–100`) wspólnie
  aktualizuje żądania `GET /api/recipes/{recipe}/scaled?servings=N` oraz
  `GET /api/recipes/{recipe}/nutrition?servings=N`. Oryginalny przepis w bazie nie ulega
  modyfikacji. Podczas przeliczania obie sekcje prezentują stan ładowania, a w przypadku
  błędu skalowania spójnie pozostają na bazowej liczbie porcji.
- **Statusy odżywcze:**
  - `complete` — pełny wkład wszystkich składników;
  - `partial` — wartości oznaczone jako częściowe wraz z listą przyczyn niekompletności
    (`issues`), nigdy nieprzedstawiane jako kompletne;
  - `unavailable` — prezentowane jako „Brak danych”, nigdy zastępowane zerem
    (rzeczywiste zero `"0.0000"` jest prezentowane jawnie jako `0`).
- **Klasyfikacja dietetyczna:** rozróżnia statusy `present`, `absent`, `may_contain`
  oraz `unknown` odpowiednio do typu właściwości (dieta vs alergen/nietolerancja/ograniczenie)
  oraz wyświetla komunikat, że klasyfikacja nie stanowi gwarancji bezpieczeństwa zdrowotnego.
- **Zgodność z profilem:** dostępna wyłącznie dla zalogowanego użytkownika JWT
  (`GET /api/recipes/{recipe}/compatibility`, `Cache-Control: no-store`). W interfejsie
  stan zgodności jest powiązany z identyfikatorem użytkownika i epoką sesji, dzięki czemu
  po wylogowaniu lub zmianie konta zostaje natychmiast wyczyszczony.

## 5. Interfejs użytkownika

- Publiczny katalog jest dostępny pod trasą `/catalog` (pozycja **Katalog** w głównej
  nawigacji dla gości i zalogowanych użytkowników), a szczegóły pod `/catalog/:recipeId`.
- Książka kucharska użytkownika pozostaje rozdzielona pod `/recipes` i `/recipes/:recipeId`.
- Stan wyszukiwania, filtrów, sortowania i paginacji jest przechowywany w parametrach
  adresu URL, dzięki czemu powrót ze szczegółów przepisu przywraca poprzedni widok katalogu.
  Wejście na stronę przekraczającą aktualne `last_page` przy `total > 0` wyświetla dedykowany
  komunikat z możliwością przejścia na ostatnią dostępną stronę przy zachowaniu filtrów.
- Katalog i książka kucharska współdzielą komponenty `RecipeCard`, `RecipeImage`,
  `RecipeNutritionPanel`, `RecipeDietaryPanel`, `RecipeCompatibilityPanel` oraz wspólny
  widok `RecipeDetailView` (z przygotowanym slotem `reviewsSlot` pod #53).
