# MealMind — Model danych przepisów, produktów i żywienia (M03)

Dokument stanowi wspólny kontrakt danych dla kamienia milowego **M03 — Recipes & Data**
(Issue #44) i jest punktem odniesienia dla równoległej implementacji zadań #45–#54.
Model rozszerza fundament użytkownika i bezpieczeństwa opisany w
[core-data-model.md](core-data-model.md), [security-contract.md](security-contract.md)
oraz [database.md](database.md).

> **Status dokumentu:** zaimplementowany i zweryfikowany model danych M03 (Issue #44).
> Struktura odpowiada migracjom PostgreSQL 18, modelom Eloquent, fabrykom i testom
> automatycznym na bazie `mealmind_test`.

---

## 1. Cel i zakres modelu

Model zapewnia wspólny, relacyjny fundament w PostgreSQL 18 dla:

- centralnego katalogu produktów spożywczych wraz z aliasami i mapowaniem źródeł zewnętrznych;
- znormalizowanych danych żywieniowych (na 100 g produktu) z rozróżnieniem braku danych od zera;
- centralnego słownika jednostek miary (masa, objętość, ilość), aliasów oraz przeliczników produktowych;
- książki kucharskiej, publicznego katalogu przepisów, składników, kroków, kategorii, tagów i metadanych zdjęć;
- modelu własności (`user` / `system`), widoczności (`private` / `public`) i niezależnych kopii przepisów importowanych;
- właściwości dietetycznych produktów (`present` / `absent` / `may_contain` / `unknown`) zgodnych z kodami `user_profiles`;
- ocen i komentarzy użytkowników.

Model przygotowuje strukturę możliwą do wykorzystania przez przyszłe moduły
(wirtualna spiżarnia, automatyczny planer posiłków, listy zakupów, OCR paragonów, ML)
bez przedwczesnego implementowania tabel i mechanizmów tych modułów.

**Poza zakresem #44:** endpointy CRUD, kontrolery, formularze frontendowe, import USDA i TheMealDB,
algorytmy konwersji jednostek, obliczanie wartości odżywczych przepisów, algorytmy klasyfikacji
dietetycznej, zarządzanie plikami zdjęć oraz przygotowanie pełnego zestawu 20+ przepisów.

---

## 2. Przegląd encji, modeli Eloquent i enumów

### 2.1. Encje i modele

| Tabela | Model Eloquent | Przeznaczenie |
| --- | --- | --- |
| `ingredients` | `App\Models\Ingredient` | Centralny katalog produktów spożywczych |
| `ingredient_aliases` | `App\Models\IngredientAlias` | Alternatywne nazwy produktów |
| `ingredient_sources` | `App\Models\IngredientSource` | Powiązania produktów ze źródłami zewnętrznymi |
| `ingredient_nutrition` | `App\Models\IngredientNutrition` | Znormalizowane dane żywieniowe (1:1, na 100 g) |
| `units` | `App\Models\Unit` | Centralny słownik jednostek miary |
| `unit_aliases` | `App\Models\UnitAlias` | Alternatywne oznaczenia jednostek (PL/EN) |
| `ingredient_unit_conversions` | `App\Models\IngredientUnitConversion` | Przeliczniki jednostek zależne od produktu |
| `dietary_properties` | `App\Models\DietaryProperty` | Słownik właściwości dietetycznych |
| `ingredient_dietary_properties` | `App\Models\IngredientDietaryProperty` | Przypisanie właściwości do produktu wraz ze stanem i źródłem |
| `recipes` | `App\Models\Recipe` | Przepisy użytkowników i systemowe przepisy katalogowe |
| `recipe_ingredients` | `App\Models\RecipeIngredient` | Składniki konkretnego przepisu (katalogowe i opisowe) |
| `recipe_steps` | `App\Models\RecipeStep` | Uporządkowane kroki przygotowania |
| `recipe_categories` | `App\Models\RecipeCategory` | Wspólny słownik kategorii przepisów |
| `recipe_tags` | `App\Models\RecipeTag` | Słownik tagów przepisów |
| `recipe_tag` | *(tabela pośrednia)* | Relacja M:N przepisów i tagów |
| `recipe_images` | `App\Models\RecipeImage` | Metadane zdjęcia przepisu (maks. 1 na przepis) |
| `recipe_ratings` | `App\Models\RecipeRating` | Oceny przepisów (1–5, maks. 1 na użytkownika i przepis) |
| `recipe_comments` | `App\Models\RecipeComment` | Komentarze użytkowników do przepisów |

Model `IngredientNutrition` jawnie deklaruje `protected $table = 'ingredient_nutrition';`
oraz klucz główny `ingredient_id` (`$incrementing = false`).

### 2.2. Enumy PHP (`backend/app/Enums/`)

| Enum | Wartości | Wykorzystanie |
| --- | --- | --- |
| `UnitDimension` | `mass`, `volume`, `count` | `units.dimension` |
| `RecipeOwnerType` | `user`, `system` | `recipes.owner_type` |
| `RecipeVisibility` | `private`, `public` | `recipes.visibility` |
| `RecipeSource` | `manual`, `themealdb` | `recipes.source` |
| `DietaryPropertyType` | `diet`, `allergen`, `intolerance`, `restriction` | `dietary_properties.type` |
| `DietaryPropertyStatus` | `present`, `absent`, `may_contain`, `unknown` | `ingredient_dietary_properties.status` |

Istniejące enumy M02 (`DietType`, `NutritionGoal`, `UserRole`) pozostają bez zmian.
Pola z założenia rozszerzalne (np. `ingredient_sources.source`, `ingredient_nutrition.source`)
nie są zamykane w enumach PHP ani ograniczeniach `IN (...)` — używają konwencjonalnych
identyfikatorów tekstowych (np. `manual`, `usda_fdc`).

---

## 3. Szczegółowa struktura tabel i kolumn

Wszystkie znaczniki czasu w nowych tabelach używają typu `TIMESTAMPTZ` (UTC).

### 3.1. `ingredients`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `name` | `VARCHAR(255)` | NIE | — | Czytelna nazwa produktu katalogowego |
| `normalized_name` | `VARCHAR(255)` | NIE | — | Znormalizowana nazwa na potrzeby wyszukiwania (#45) |
| `description` | `TEXT` | TAK | `NULL` | Opcjonalny opis produktu |
| `density_g_per_ml` | `NUMERIC(12,6)` | TAK | `NULL` | Gęstość produktu (g/ml), `> 0`; `NULL` = nieznana |
| `is_active` | `BOOLEAN` | NIE | `TRUE` | Czy produkt jest aktywny w katalogu |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

Nazwa produktu nie jest globalnie unikalna — różne warianty produktu (np. surowy vs ugotowany)
lub różne źródła mogą współistnieć w katalogu.

### 3.2. `ingredient_aliases`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `ingredient_id` | `BIGINT` | NIE | — | FK → `ingredients.id` (`ON DELETE CASCADE`) |
| `name` | `VARCHAR(255)` | NIE | — | Alternatywna nazwa produktu |
| `normalized_name` | `VARCHAR(255)` | NIE | — | Znormalizowana forma aliasu |
| `locale` | `VARCHAR(16)` | TAK | `NULL` | Opcjonalny kod języka (np. `pl`, `en`) |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.3. `ingredient_sources`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `ingredient_id` | `BIGINT` | NIE | — | FK → `ingredients.id` (`ON DELETE CASCADE`) |
| `source` | `VARCHAR(64)` | NIE | — | Identyfikator źródła (np. `usda_fdc`) |
| `external_id` | `VARCHAR(255)` | NIE | — | Identyfikator rekordu w źródle (zawsze jako tekst) |
| `source_name` | `VARCHAR(255)` | TAK | `NULL` | Oryginalna nazwa produktu w źródle |
| `source_version` | `VARCHAR(255)` | TAK | `NULL` | Wersja zbioru / wydania danych źródłowych |
| `source_updated_at` | `TIMESTAMPTZ` | TAK | `NULL` | Data aktualizacji rekordu po stronie źródła |
| `imported_at` | `TIMESTAMPTZ` | TAK | `NULL` | Data importu do MealMind |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.4. `ingredient_nutrition`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `ingredient_id` | `BIGINT` | NIE | — | PK, FK → `ingredients.id` (`ON DELETE CASCADE`) |
| `energy_kcal` | `NUMERIC(12,4)` | TAK | `NULL` | Energia w kcal / 100 g (`>= 0`) |
| `protein_g` | `NUMERIC(12,4)` | TAK | `NULL` | Białko w g / 100 g (`>= 0`) |
| `carbohydrates_g` | `NUMERIC(12,4)` | TAK | `NULL` | Węglowodany w g / 100 g (`>= 0`) |
| `fat_g` | `NUMERIC(12,4)` | TAK | `NULL` | Tłuszcz w g / 100 g (`>= 0`) |
| `source` | `VARCHAR(64)` | NIE | — | Pochodzenie danych (np. `manual`, `usda_fdc`) |
| `ingredient_source_id` | `BIGINT` | TAK | `NULL` | Złożony FK `(ingredient_id, ingredient_source_id, source)` → `ingredient_sources(ingredient_id, id, source)` |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.5. `units`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `code` | `VARCHAR(64)` | NIE | — | Unikalny kod techniczny jednostki (np. `g`, `ml`, `piece`) |
| `name` | `VARCHAR(100)` | NIE | — | Nazwa jednostki |
| `symbol` | `VARCHAR(32)` | NIE | — | Skrócony symbol wyświetlany (np. `g`, `ml`, `szt.`) |
| `dimension` | `VARCHAR(32)` | NIE | — | Grupa jednostki (`mass`, `volume`, `count`) |
| `conversion_factor` | `NUMERIC(18,9)` | TAK | `NULL` | Przelicznik na jednostkę bazową tej samej grupy (`> 0`) |
| `is_base` | `BOOLEAN` | NIE | `FALSE` | Czy jednostka jest bazowa dla swojej grupy |
| `is_active` | `BOOLEAN` | NIE | `TRUE` | Czy jednostka jest aktywna |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.6. `unit_aliases`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `unit_id` | `BIGINT` | NIE | — | FK → `units.id` (`ON DELETE CASCADE`) |
| `alias` | `VARCHAR(100)` | NIE | — | Oznaczenie tekstowe jednostki |
| `normalized_alias` | `VARCHAR(100)` | NIE | — | Znormalizowana forma oznaczenia |
| `locale` | `VARCHAR(16)` | TAK | `NULL` | Opcjonalny kod języka (`pl`, `en`) |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.7. `ingredient_unit_conversions`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `ingredient_id` | `BIGINT` | NIE | — | FK → `ingredients.id` (`ON DELETE CASCADE`) |
| `unit_id` | `BIGINT` | NIE | — | FK → `units.id` (`ON DELETE RESTRICT`) |
| `grams_per_unit` | `NUMERIC(14,6)` | TAK | `NULL` | Masa jednej jednostki produktu w gramach (`> 0`) |
| `milliliters_per_unit` | `NUMERIC(14,6)` | TAK | `NULL` | Objętość jednej jednostki produktu w ml (`> 0`) |
| `source` | `VARCHAR(255)` | TAK | `NULL` | Pochodzenie przelicznika |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.8. `dietary_properties`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `type` | `VARCHAR(32)` | NIE | — | `diet`, `allergen`, `intolerance`, `restriction` |
| `code` | `VARCHAR(100)` | NIE | — | Kod zgodny z kontraktem `UserProfile` (np. `vegan`, `peanuts`) |
| `name` | `VARCHAR(150)` | NIE | — | Czytelna nazwa właściwości |
| `description` | `TEXT` | TAK | `NULL` | Opcjonalny opis |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.9. `ingredient_dietary_properties`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `ingredient_id` | `BIGINT` | NIE | — | FK → `ingredients.id` (`ON DELETE CASCADE`) |
| `dietary_property_id` | `BIGINT` | NIE | — | FK → `dietary_properties.id` (`ON DELETE RESTRICT`) |
| `status` | `VARCHAR(32)` | NIE | — | `present`, `absent`, `may_contain`, `unknown` |
| `source` | `VARCHAR(255)` | TAK | `NULL` | Pochodzenie oceny klasyfikacyjnej |
| `notes` | `TEXT` | TAK | `NULL` | Dodatkowe uwagi klasyfikacyjne |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.10. `recipe_categories`, `recipe_tags`, `recipe_tag`

**`recipe_categories`:** `id` (`BIGINT` PK), `name` (`VARCHAR(100)`), `slug` (`VARCHAR(100)` UNIQUE), `description` (`TEXT` NULL), `created_at`, `updated_at`.

**`recipe_tags`:** `id` (`BIGINT` PK), `name` (`VARCHAR(100)`), `slug` (`VARCHAR(100)` UNIQUE), `created_at`, `updated_at`.

**`recipe_tag`:** `recipe_id` (`BIGINT` FK → `recipes.id` CASCADE), `recipe_tag_id` (`BIGINT` FK → `recipe_tags.id` CASCADE), `PRIMARY KEY (recipe_id, recipe_tag_id)`.

### 3.11. `recipes`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `user_id` | `BIGINT` | TAK | `NULL` | FK → `users.id` (`ON DELETE CASCADE`); `NULL` wyłącznie dla `system` |
| `owner_type` | `VARCHAR(32)` | NIE | `'user'` | `user` lub `system` |
| `title` | `VARCHAR(255)` | NIE | — | Nazwa przepisu |
| `description` | `TEXT` | TAK | `NULL` | Opis przepisu |
| `preparation_time_minutes` | `INTEGER` | TAK | `NULL` | Czas przygotowania w minutach (`>= 0`; `NULL` = nieznany) |
| `servings` | `INTEGER` | TAK | `NULL` | Bazowa liczba porcji (`> 0`; `NULL` = nieznana) |
| `category_id` | `BIGINT` | TAK | `NULL` | FK → `recipe_categories.id` (`ON DELETE RESTRICT`) |
| `visibility` | `VARCHAR(32)` | NIE | `'private'` | `private` lub `public` |
| `source` | `VARCHAR(64)` | NIE | `'manual'` | `manual` lub `themealdb` |
| `external_id` | `VARCHAR(255)` | TAK | `NULL` | Identyfikator zewnętrzny (wymagany dla źródeł importowanych) |
| `source_recipe_id` | `BIGINT` | TAK | `NULL` | FK → `recipes.id` (`ON DELETE SET NULL`), źródło kopii |
| `source_metadata` | `JSONB` | TAK | `NULL` | Dodatkowe metadane importu (wyłącznie obiekt JSON) |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.12. `recipe_ingredients`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `recipe_id` | `BIGINT` | NIE | — | FK → `recipes.id` (`ON DELETE CASCADE`) |
| `ingredient_id` | `BIGINT` | TAK | `NULL` | FK → `ingredients.id` (`ON DELETE RESTRICT`) |
| `unit_id` | `BIGINT` | TAK | `NULL` | FK → `units.id` (`ON DELETE RESTRICT`) |
| `quantity` | `NUMERIC(14,6)` | TAK | `NULL` | Ilość źródłowa (`> 0`; `NULL` = nieznana) |
| `normalized_quantity` | `NUMERIC(14,6)` | TAK | `NULL` | Ilość znormalizowana (`> 0`, w parze z `normalized_unit_id`) |
| `normalized_unit_id` | `BIGINT` | TAK | `NULL` | FK → `units.id` (`ON DELETE RESTRICT`) |
| `source_ingredient_name` | `VARCHAR(255)` | TAK | `NULL` | Nazwa opisowa spoza katalogu lub oryginalna z importu |
| `source_quantity_text` | `TEXT` | TAK | `NULL` | Oryginalny tekst ilości z importu (np. `"To taste"`) |
| `notes` | `TEXT` | TAK | `NULL` | Uwagi przygotowania (np. „drobno posiekane”) |
| `position` | `INTEGER` | NIE | — | Dodatnia pozycja porządkowa w przepisie (`> 0`) |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.13. `recipe_steps`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `recipe_id` | `BIGINT` | NIE | — | FK → `recipes.id` (`ON DELETE CASCADE`) |
| `position` | `INTEGER` | NIE | — | Numer porządkowy kroku (`> 0`) |
| `instruction` | `TEXT` | NIE | — | Niepusta treść kroku przygotowania |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.14. `recipe_images`

| Kolumna | Typ | NULL | Domyślna | Opis |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT` | NIE | auto | Klucz główny |
| `recipe_id` | `BIGINT` | NIE | — | FK → `recipes.id` (`ON DELETE CASCADE`), `UNIQUE` |
| `disk` | `VARCHAR(64)` | NIE | — | Nazwa dysku Laravel Storage |
| `path` | `VARCHAR(512)` | NIE | — | Ścieżka pliku na dysku (nie dowolny URL) |
| `mime_type` | `VARCHAR(100)` | NIE | — | Typ MIME (np. `image/jpeg`, `image/webp`) |
| `size_bytes` | `BIGINT` | NIE | — | Rozmiar pliku w bajtach (`> 0`) |
| `width` | `INTEGER` | NIE | — | Szerokość w pikselach (`> 0`) |
| `height` | `INTEGER` | NIE | — | Wysokość w pikselach (`> 0`) |
| `source_url` | `TEXT` | TAK | `NULL` | Opcjonalny adres źródłowy (dla importów) |
| `license` | `VARCHAR(255)` | TAK | `NULL` | Informacja o licencji zdjęcia |
| `attribution` | `TEXT` | TAK | `NULL` | Wymagane przypisanie autorstwa |
| `created_at` | `TIMESTAMPTZ` | NIE | — | Czas utworzenia |
| `updated_at` | `TIMESTAMPTZ` | NIE | — | Czas aktualizacji |

### 3.15. `recipe_ratings` i `recipe_comments`

**`recipe_ratings`:** `id` (`BIGINT` PK), `recipe_id` (`BIGINT` FK CASCADE), `user_id` (`BIGINT` FK CASCADE), `rating` (`SMALLINT`, `1..5`), `created_at`, `updated_at`.

**`recipe_comments`:** `id` (`BIGINT` PK), `recipe_id` (`BIGINT` FK CASCADE), `user_id` (`BIGINT` FK CASCADE), `content` (`TEXT`, niepusty), `created_at`, `updated_at`.

---

## 4. Typy danych i precyzja numeryczna

Nie stosujemy typów zmiennoprzecinkowych (`FLOAT`, `REAL`, `DOUBLE PRECISION`) dla ilości,
gęstości, przeliczników ani wartości odżywczych. W modelach Eloquent używane są casty
`decimal:<skala>`, zachowujące precyzję bez konwersji do `float`.

| Rodzaj wartości | Typ PostgreSQL | Cast Eloquent | Reguła zakresu |
| --- | --- | --- | --- |
| Ilości składników | `NUMERIC(14,6)` | `decimal:6` | `> 0`, bez `NaN` / `±Infinity` |
| Przeliczniki produktowe (`grams_per_unit`, `milliliters_per_unit`) | `NUMERIC(14,6)` | `decimal:6` | `> 0`, bez `NaN` / `±Infinity` |
| Wartości odżywcze (na 100 g) | `NUMERIC(12,4)` | `decimal:4` | `>= 0`, bez `NaN` / `±Infinity` |
| Gęstość produktu (`density_g_per_ml`) | `NUMERIC(12,6)` | `decimal:6` | `> 0`, bez `NaN` / `±Infinity` |
| Przelicznik jednostki (`conversion_factor`) | `NUMERIC(18,9)` | `decimal:9` | `> 0`, bez `NaN` / `±Infinity` |
| Liczba porcji, pozycja, wymiary zdjęcia | `INTEGER` | `integer` | `> 0` |
| Czas przygotowania (minuty) | `INTEGER` | `integer` | `>= 0` |
| Rozmiar pliku (`size_bytes`) | `BIGINT` | `integer` | `> 0` |
| Ocena przepisu (`rating`) | `SMALLINT` | `integer` | `1..5` |

---

## 5. Relacje, kardynalności i diagram ERD

### 5.1. Relacje Eloquent

- **`User`** (rozszerzenie istniejącego modelu): `recipes()` (`HasMany`), `recipeRatings()` (`HasMany`), `recipeComments()` (`HasMany`).
- **`Ingredient`**: `aliases()` (`HasMany`), `sources()` (`HasMany`), `nutrition()` (`HasOne`), `unitConversions()` (`HasMany`), `dietaryProperties()` (`HasMany` → `IngredientDietaryProperty`), `recipeIngredients()` (`HasMany`).
- **`IngredientAlias`**: `ingredient()` (`BelongsTo`).
- **`IngredientSource`**: `ingredient()` (`BelongsTo`), `nutrition()` (`HasOne`).
- **`IngredientNutrition`**: `ingredient()` (`BelongsTo`), `ingredientSource()` (`BelongsTo`).
- **`Unit`**: `aliases()` (`HasMany`), `ingredientUnitConversions()` (`HasMany`), `recipeIngredients()` (`HasMany` po `unit_id`), `normalizedRecipeIngredients()` (`HasMany` po `normalized_unit_id`).
- **`UnitAlias`**: `unit()` (`BelongsTo`).
- **`IngredientUnitConversion`**: `ingredient()` (`BelongsTo`), `unit()` (`BelongsTo`).
- **`DietaryProperty`**: `ingredientDietaryProperties()` (`HasMany`).
- **`IngredientDietaryProperty`**: `ingredient()` (`BelongsTo`), `dietaryProperty()` (`BelongsTo`).
- **`RecipeCategory`**: `recipes()` (`HasMany`).
- **`RecipeTag`**: `recipes()` (`BelongsToMany` przez `recipe_tag`).
- **`Recipe`**: `user()` (`BelongsTo`), `category()` (`BelongsTo`), `ingredients()` (`HasMany`, `orderBy('position')`), `steps()` (`HasMany`, `orderBy('position')`), `tags()` (`BelongsToMany`), `image()` (`HasOne`), `ratings()` (`HasMany`), `comments()` (`HasMany`), `sourceRecipe()` (`BelongsTo`), `copies()` (`HasMany`).
- **`RecipeIngredient`**: `recipe()` (`BelongsTo`), `ingredient()` (`BelongsTo`), `unit()` (`BelongsTo`), `normalizedUnit()` (`BelongsTo`).
- **`RecipeStep`**: `recipe()` (`BelongsTo`).
- **`RecipeImage`**: `recipe()` (`BelongsTo`).
- **`RecipeRating`**: `recipe()` (`BelongsTo`), `user()` (`BelongsTo`).
- **`RecipeComment`**: `recipe()` (`BelongsTo`), `user()` (`BelongsTo`).

### 5.2. Diagram ERD (Recipes & Data + powiązania z M02)

```mermaid
erDiagram
    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar role
    }
    USER_PROFILES {
        bigint user_id PK,FK
        varchar diet_type
        jsonb allergies
        jsonb intolerances
        jsonb food_restrictions
    }
    INGREDIENTS {
        bigint id PK
        varchar name
        varchar normalized_name
        numeric density_g_per_ml
        boolean is_active
    }
    INGREDIENT_ALIASES {
        bigint id PK
        bigint ingredient_id FK
        varchar name
        varchar normalized_name
        varchar locale
    }
    INGREDIENT_SOURCES {
        bigint id PK
        bigint ingredient_id FK
        varchar source
        varchar external_id
        varchar source_name
    }
    INGREDIENT_NUTRITION {
        bigint ingredient_id PK,FK
        numeric energy_kcal
        numeric protein_g
        numeric carbohydrates_g
        numeric fat_g
        varchar source
        bigint ingredient_source_id FK
    }
    UNITS {
        bigint id PK
        varchar code UK
        varchar name
        varchar symbol
        varchar dimension
        numeric conversion_factor
        boolean is_base
        boolean is_active
    }
    UNIT_ALIASES {
        bigint id PK
        bigint unit_id FK
        varchar alias
        varchar normalized_alias
        varchar locale
    }
    INGREDIENT_UNIT_CONVERSIONS {
        bigint id PK
        bigint ingredient_id FK
        bigint unit_id FK
        numeric grams_per_unit
        numeric milliliters_per_unit
        varchar source
    }
    DIETARY_PROPERTIES {
        bigint id PK
        varchar type
        varchar code
        varchar name
    }
    INGREDIENT_DIETARY_PROPERTIES {
        bigint id PK
        bigint ingredient_id FK
        bigint dietary_property_id FK
        varchar status
        varchar source
    }
    RECIPE_CATEGORIES {
        bigint id PK
        varchar name
        varchar slug UK
    }
    RECIPE_TAGS {
        bigint id PK
        varchar name
        varchar slug UK
    }
    RECIPE_TAG {
        bigint recipe_id PK,FK
        bigint recipe_tag_id PK,FK
    }
    RECIPES {
        bigint id PK
        bigint user_id FK
        varchar owner_type
        varchar title
        integer preparation_time_minutes
        integer servings
        bigint category_id FK
        varchar visibility
        varchar source
        varchar external_id
        bigint source_recipe_id FK
        jsonb source_metadata
    }
    RECIPE_INGREDIENTS {
        bigint id PK
        bigint recipe_id FK
        bigint ingredient_id FK
        bigint unit_id FK
        numeric quantity
        numeric normalized_quantity
        bigint normalized_unit_id FK
        varchar source_ingredient_name
        text source_quantity_text
        integer position
    }
    RECIPE_STEPS {
        bigint id PK
        bigint recipe_id FK
        integer position
        text instruction
    }
    RECIPE_IMAGES {
        bigint id PK
        bigint recipe_id UK,FK
        varchar disk
        varchar path
        varchar mime_type
        bigint size_bytes
        integer width
        integer height
    }
    RECIPE_RATINGS {
        bigint id PK
        bigint recipe_id FK
        bigint user_id FK
        smallint rating
    }
    RECIPE_COMMENTS {
        bigint id PK
        bigint recipe_id FK
        bigint user_id FK
        text content
    }

    USERS ||--o| USER_PROFILES : "has"
    USERS o|--o{ RECIPES : "owns"
    USERS ||--o{ RECIPE_RATINGS : "rates"
    USERS ||--o{ RECIPE_COMMENTS : "writes"

    INGREDIENTS ||--o{ INGREDIENT_ALIASES : "has"
    INGREDIENTS ||--o{ INGREDIENT_SOURCES : "originates"
    INGREDIENTS ||--o| INGREDIENT_NUTRITION : "contains"
    INGREDIENT_SOURCES o|--o| INGREDIENT_NUTRITION : "provides"

    INGREDIENTS ||--o{ INGREDIENT_UNIT_CONVERSIONS : "supports"
    UNITS ||--o{ INGREDIENT_UNIT_CONVERSIONS : "defines"
    UNITS ||--o{ UNIT_ALIASES : "has"

    INGREDIENTS ||--o{ INGREDIENT_DIETARY_PROPERTIES : "has"
    DIETARY_PROPERTIES ||--o{ INGREDIENT_DIETARY_PROPERTIES : "defines"

    RECIPE_CATEGORIES o|--o{ RECIPES : "categorizes"
    RECIPES ||--o{ RECIPE_INGREDIENTS : "contains"
    INGREDIENTS o|--o{ RECIPE_INGREDIENTS : "references"
    UNITS o|--o{ RECIPE_INGREDIENTS : "measures"
    UNITS o|--o{ RECIPE_INGREDIENTS : "normalizes"

    RECIPES ||--o{ RECIPE_STEPS : "contains"
    RECIPES ||--o| RECIPE_IMAGES : "has"
    RECIPES ||--o{ RECIPE_TAG : "tagged"
    RECIPE_TAGS ||--o{ RECIPE_TAG : "assigns"

    RECIPES ||--o{ RECIPE_RATINGS : "receives"
    RECIPES ||--o{ RECIPE_COMMENTS : "receives"
    RECIPES o|--o{ RECIPES : "source_recipe"
```

---

## 6. Ograniczenia integralności PostgreSQL

Baza nie wykorzystuje procedur składowanych, własnych funkcji ani triggerów — cała
integralność jest wyrażona deklaratywnie przez `PRIMARY KEY`, `FOREIGN KEY`, `NOT NULL`,
`UNIQUE`, `CHECK` oraz częściowe indeksy unikalne.

### Najważniejsze ograniczenia domenowe i techniczne

- **Ochrona `NUMERIC` przed wartościami specjalnymi:** każda kolumna `NUMERIC` ma `CHECK`
  odrzucający wartości spoza zakresu oraz `'NaN'::numeric` (`SQLSTATE 23514`), natomiast
  `'Infinity'` i `'-Infinity'` są dodatkowo odrzucane przez ograniczenie precyzji typu
  `NUMERIC(p, s)` (`SQLSTATE 22003`).
- **Niepuste teksty:** pola nazw, kodów, slugów, aliasów, źródeł, treści kroków i komentarzy
  mają ograniczenia `CHECK (<kolumna> ~ '[^[:space:]]')`, wymagające co najmniej jednego znaku
  spoza klasy POSIX `[:space:]` (odrzucają puste ciągi, spacje, tabulatory i znaki nowej linii,
  zachowując wielowierszowe treści oraz `NULL` dla kolumn opcjonalnych; bez deklarowania pełnego
  wsparcia wszystkich białych znaków Unicode niezależnie od kolacji).
- **Spójność źródła danych żywieniowych:** tabela `ingredient_sources` posiada
  `UNIQUE (ingredient_id, id, source)` (obok `UNIQUE (source, external_id)`), a `ingredient_nutrition`
  złożony klucz obcy
  `FOREIGN KEY (ingredient_id, ingredient_source_id, source) REFERENCES ingredient_sources (ingredient_id, id, source) ON DELETE NO ACTION`
  (w trybie domyślnym `MATCH SIMPLE`) oraz ograniczenie
  `CHECK ((source = 'manual' AND ingredient_source_id IS NULL) OR (source <> 'manual' AND ingredient_source_id IS NOT NULL))`.
  Dzięki temu:
  - dane ręczne (`source = 'manual'`) nie mogą wskazywać rekordu w `ingredient_sources`;
  - każde źródło zewnętrzne (`source <> 'manual'`) wymaga referencji wskazującej rekord należący
    do **tego samego produktu** i mający **taki sam rodzaj `source`**;
  - bezpośrednie usunięcie używanego rekordu `ingredient_sources` jest blokowane (`23503`),
    natomiast usunięcie nieużywanego produktu z `ingredients` kaskadowo usuwa oba powiązane rekordy
    bez naruszenia FK.
- **Jednostki bazowe:** `CHECK (NOT is_base OR (conversion_factor IS NOT NULL AND conversion_factor = 1))`
  (odrzuca zarówno wartości różne od `1`, jak i `NULL`) oraz częściowy indeks unikalny
  `UNIQUE (dimension) WHERE is_base = TRUE` (maksymalnie jedna jednostka bazowa w grupie).
- **Przeliczniki produktowe:** `UNIQUE (ingredient_id, unit_id)` oraz
  `CHECK (grams_per_unit IS NOT NULL OR milliliters_per_unit IS NOT NULL)`.
- **Własność i widoczność przepisów:**
  `CHECK ((owner_type = 'user' AND user_id IS NOT NULL) OR (owner_type = 'system' AND user_id IS NULL AND visibility = 'public'))`.
- **Pochodzenie i kopie przepisów:**
  - `CHECK (source_recipe_id IS NULL OR source_recipe_id <> id)` (brak samoodwołania);
  - `CHECK ((source = 'manual' AND external_id IS NULL AND source_recipe_id IS NULL) OR (source <> 'manual' AND external_id IS NOT NULL))`;
  - `CHECK (owner_type <> 'system' OR source_recipe_id IS NULL)`;
  - `CHECK (source_metadata IS NULL OR jsonb_typeof(source_metadata) = 'object')`.
- **Składniki przepisu:**
  - `UNIQUE (recipe_id, position)` i `CHECK (position > 0)`;
  - brak `UNIQUE (recipe_id, ingredient_id)` (ten sam produkt może wystąpić w przepisie wielokrotnie);
  - `CHECK (ingredient_id IS NOT NULL OR (source_ingredient_name IS NOT NULL AND source_ingredient_name ~ '[^[:space:]]'))`;
  - `CHECK ((normalized_quantity IS NULL AND normalized_unit_id IS NULL) OR (normalized_quantity IS NOT NULL AND normalized_unit_id IS NOT NULL))`.
- **Kroki, zdjęcia, oceny, komentarze:**
  - `recipe_steps`: `UNIQUE (recipe_id, position)`, `CHECK (position > 0)`, `CHECK (instruction ~ '[^[:space:]]')`;
  - `recipe_images`: `UNIQUE (recipe_id)`, `UNIQUE (disk, path)`, `size_bytes > 0`, `width > 0`, `height > 0`;
  - `recipe_ratings`: `UNIQUE (recipe_id, user_id)`, `CHECK (rating BETWEEN 1 AND 5)`;
  - `recipe_comments`: `CHECK (content ~ '[^[:space:]]')`.

---

## 7. Indeksy i częściowe indeksy unikalne

Poza indeksami tworzonymi automatycznie przez `PRIMARY KEY` i `UNIQUE`:

| Tabela | Indeks | Typ | Przeznaczenie |
| --- | --- | --- | --- |
| `ingredients` | `(normalized_name)` | B-tree | Wyszukiwanie i dopasowywanie produktów (#45) |
| `ingredient_aliases` | `(normalized_name)` | B-tree | Wyszukiwanie po aliasach |
| `ingredient_sources` | `(ingredient_id)` | B-tree (pokryty przez `UNIQUE (ingredient_id, id, source)`) | Pobieranie źródeł produktu |
| `ingredient_nutrition` | `(ingredient_source_id)` | B-tree | Powiązanie wartości odżywczych ze źródłem zewnętrznym |
| `units` | `(dimension)` | B-tree | Filtrowanie po grupie jednostek |
| `units` | `(dimension) WHERE is_base = TRUE` | Partial UNIQUE | Maks. jedna jednostka bazowa w grupie |
| `unit_aliases` | `(normalized_alias)` | B-tree | Rozpoznawanie oznaczeń jednostek (#46) |
| `ingredient_unit_conversions` | `(unit_id)` | B-tree | Weryfikacja wykorzystania jednostki |
| `ingredient_dietary_properties` | `(dietary_property_id, status)` | B-tree | Filtrowanie produktów/przepisów wg diety i alergenów (#49) |
| `recipes` | `(source, external_id) WHERE owner_type = 'system' AND external_id IS NOT NULL` | Partial UNIQUE | Unikalność przepisów katalogowych |
| `recipes` | `(user_id, source, external_id) WHERE owner_type = 'user' AND external_id IS NOT NULL` | Partial UNIQUE | Maks. 1 kopia danego importu na użytkownika |
| `recipes` | `(user_id)` | B-tree | Książka kucharska użytkownika |
| `recipes` | `(category_id)` | B-tree | Filtrowanie po kategorii |
| `recipes` | `(source_recipe_id)` | B-tree | Relacja `copies()` i `ON DELETE SET NULL` |
| `recipes` | `(visibility, created_at)` | B-tree | Katalog publiczny sortowany po dacie (#50) |
| `recipes` | `(visibility, preparation_time_minutes)` | B-tree | Filtrowanie katalogu po czasie przygotowania (#50) |
| `recipe_ingredients` | `(ingredient_id)`, `(unit_id)`, `(normalized_unit_id)` | B-tree | Złączenia żywieniowe, klasyfikacyjne i ochrona `RESTRICT` |
| `recipe_tag` | `(recipe_tag_id)` | B-tree | Wyszukiwanie przepisów po tagu |
| `recipe_ratings` | `(user_id)` | B-tree | Oceny użytkownika |
| `recipe_comments` | `(recipe_id, created_at)`, `(user_id)` | B-tree | Komentarze przepisu chronologicznie oraz komentarze autora |

---

## 8. Zasady usuwania danych

| Powiązanie | Reguła FK | Uzasadnienie |
| --- | --- | --- |
| `users` → `recipes` | `CASCADE` | Usunięcie użytkownika usuwa jego przepisy (nigdy `SET NULL`, aby przepis użytkownika nie stał się bez właściciela) |
| `users` → `recipe_ratings`, `recipe_comments` | `CASCADE` | Usunięcie konta usuwa jego oceny i komentarze |
| `recipes` → `recipe_ingredients`, `recipe_steps`, `recipe_images`, `recipe_ratings`, `recipe_comments`, `recipe_tag` | `CASCADE` | Zależne elementy przepisu znikają razem z przepisem |
| `recipes` (źródło) → `recipes` (`source_recipe_id`) | `SET NULL` | Kopie użytkowników pozostają niezależne i zachowują `source` oraz `external_id` |
| `ingredients` → `ingredient_aliases`, `ingredient_sources`, `ingredient_nutrition`, `ingredient_unit_conversions`, `ingredient_dietary_properties` | `CASCADE` | Usunięcie nieużywanego produktu czyści jego dane zależne |
| `ingredient_sources` → `ingredient_nutrition` (złożony FK) | `NO ACTION` | Blokuje usunięcie używanego źródła bezpośrednio, ale pozwala na kaskadowe usunięcie całego produktu |
| `ingredients` → `recipe_ingredients` | `RESTRICT` | Chroni istniejące przepisy przed utratą składników (zamiast usuwania stosuje się `is_active = false`) |
| `units` → `recipe_ingredients` (`unit_id`, `normalized_unit_id`), `ingredient_unit_conversions` | `RESTRICT` | Blokuje usunięcie wykorzystywanej jednostki |
| `units` → `unit_aliases` | `CASCADE` | Aliasy jednostki znikają z jednostką |
| `recipe_categories` → `recipes` | `RESTRICT` | Blokuje usunięcie używanej kategorii |
| `recipe_tags` → `recipe_tag` | `CASCADE` | Usunięcie tagu odpina go od przepisów |
| `dietary_properties` → `ingredient_dietary_properties` | `RESTRICT` | Chroni używane definicje właściwości |

Fizyczne usuwanie plików z dysku dla `recipe_images` jest odpowiedzialnością warstwy aplikacyjnej (#47).

---

## 9. Kontrakt jednostek miary i ilości

- Trzy grupy (`UnitDimension`): `mass` (bazowa `g`), `volume` (bazowa `ml`), `count` (bazowa `piece`).
- Jednostka bazowa ma `is_base = true` i `conversion_factor = 1`.
- `conversion_factor` określa liczbę jednostek bazowych tej samej grupy odpowiadających 1 jednostce
  (np. `kg = 1000`, `mg = 0.001`, `l = 1000`, `dozen = 12`).
- Jednostki niejednoznaczne bez uniwersalnego przelicznika mają `conversion_factor = NULL` —
  przeliczenie wymaga wówczas wpisu w `ingredient_unit_conversions`.
- Przeliczenie między `volume` a `mass` może wykorzystywać **bezpośredni przelicznik produktowy**
  z `ingredient_unit_conversions` (np. `grams_per_unit` dla łyżki stołowej konkretnego produktu)
  albo gęstość produktu `ingredients.density_g_per_ml` (nigdy nie zakładamy domyślnej gęstości `1`).
- Źródłem prawdy w `recipe_ingredients` są `quantity` i `unit_id`; `normalized_quantity` oraz
  `normalized_unit_id` są wartościami pochodnymi (albo oba wypełnione, albo oba `NULL`).
  Zawierają ilość w jednostce bazowej tej samej grupy, liczoną tylko ze standardowych przeliczników.

Słownik jednostek, konwersję, normalizację i skalowanie (#46) opisuje
[unit-conversion.md](unit-conversion.md).

---

## 10. Zasady normalizacji danych żywieniowych

- Wszystkie wartości w `ingredient_nutrition` są przechowywane wyłącznie w przeliczeniu na **100 g** produktu.
- Jeden produkt posiada maksymalnie jeden aktualny rekord `ingredient_nutrition` (relacja 1:1).
- Brak równoległych kolumn „na 100 ml” lub „na porcję” — przeliczenia dla przepisów wykonuje moduł #48
  z użyciem konwersji jednostek (#46).
- Pole `source` odróżnia dane ręczne (`manual`) od zewnętrznych (`usda_fdc` itp.), a dane zewnętrzne
  wskazują rekord w `ingredient_sources` tego samego produktu.

---

## 11. Reprezentowanie danych niekompletnych i nieznanych

- **`NULL`** oznacza brak wiarygodnej informacji; **`0`** oznacza potwierdzoną wartość zerową
  (dotyczy `energy_kcal`, `protein_g`, `carbohydrates_g`, `fat_g` oraz `preparation_time_minutes`).
- Brak rekordu `ingredient_nutrition` oznacza produkt bez danych żywieniowych.
- Nie istnieje osobna flaga `is_complete` — kompletność wyznacza się dynamicznie na podstawie
  dostępności wymaganych pól i możliwości znormalizowania wszystkich składników przepisu (#48).
- `recipes.servings` i `recipes.preparation_time_minutes` dopuszczają `NULL` (np. dla niekompletnych
  importów z TheMealDB).
- `ingredients.density_g_per_ml` dopuszcza `NULL` (brak wiarygodnej gęstości).

---

## 12. Obsługa składników spoza centralnego katalogu i danych importowanych

- Składnik może wskazywać produkt katalogowy (`ingredient_id`) **albo** mieć charakter opisowy
  (`ingredient_id = NULL` + niepuste `source_ingredient_name`).
- Zapis składnika spoza katalogu **nie tworzy** nowego rekordu w `ingredients` — chroni to katalog
  przed zaśmiecaniem przy jednoczesnym nieblokowaniu użytkowników.
- Dla niejednoznacznych danych importowanych dopuszczalne są `quantity = NULL`, `unit_id = NULL`,
  `normalized_quantity = NULL`, `normalized_unit_id = NULL` przy zachowaniu oryginalnego tekstu
  w `source_ingredient_name` i `source_quantity_text`.

---

## 13. Własność, widoczność i bezpieczeństwo (mass assignment)

- **Przepis użytkownika:** `owner_type = 'user'`, `user_id NOT NULL`, domyślnie `visibility = 'private'` (może być `public`).
- **Przepis systemowy:** `owner_type = 'system'`, `user_id = NULL`, zawsze `visibility = 'public'`.
  Nie jest przypisywany do konta administratora i nie może zostać przejęty przez użytkownika.
- **Zabezpieczenie mass assignment:** pola `user_id`, `owner_type`, `recipe_id`, `source`,
  `external_id`, `source_recipe_id` nie są umieszczane w `#[Fillable]` w modelach, w których
  chronią własność, powiązanie lub pochodzenie zasobu — ustawia je wyłącznie zaufany kod serwerowy
  lub relacje Eloquent. Żaden nowy model nie używa `protected $guarded = []`.
- **Kontrakt autoryzacji (do implementacji w #45, #47, #50, #52, #53):**
  - odczyt przepisu `public`: każdy (w tym gość);
  - odczyt/edycja/usunięcie przepisu `private` i edycja/usunięcie przepisu użytkownika: wyłącznie właściciel
    (cudzy prywatny zasób → HTTP 404 zgodnie z `security-contract.md`);
  - katalog produktów i przepisy systemowe: wyłącznie jawnie zdefiniowane uprawnienia administracyjne / proces importu
    (brak globalnego `Gate::before` dla administratora).

---

## 14. Pochodzenie i unikalność importowanych przepisów

- Przepisy ręczne (`source = 'manual'`) nie posiadają `external_id` ani `source_recipe_id`.
- Przepisy importowane (`source = 'themealdb'`) zawsze zachowują `external_id`.
- Zamiast globalnego `UNIQUE (source, external_id)` działają dwa częściowe indeksy unikalne:
  - `recipes_system_external_unique` — dokładnie jeden przepis systemowy na parę `(source, external_id)`;
  - `recipes_user_external_unique` — maksymalnie jedna kopia na trójkę `(user_id, source, external_id)`.

---

## 15. Strategia niezależnych kopii i zdjęć

- Gdy użytkownik zapisuje importowany przepis z katalogu do własnej książki kucharskiej (#52),
  powstaje niezależny rekord `recipes` (`owner_type = 'user'`, `user_id = <użytkownik>`,
  `source = 'themealdb'`, ten sam `external_id`, `source_recipe_id = <id przepisu systemowego>`)
  wraz z niezależnymi rekordami `recipe_ingredients`, `recipe_steps`, powiązaniami `recipe_tag`
  i opcjonalnym niezależnym plikiem w `recipe_images`.
- Edycja kopii nigdy nie modyfikuje przepisu systemowego ani kopii innych użytkowników.
- Usunięcie przepisu systemowego ustawia w kopiach `source_recipe_id = NULL`, zachowując
  same kopie oraz ich `source` i `external_id` (ochrona przed duplikatami nadal działa).
- Unikalność `(disk, path)` w `recipe_images` gwarantuje, że przepisy nie współdzielą tego samego pliku.

---

## 16. Klasyfikacja dietetyczna i zgodność z profilem użytkownika

- Słownik `dietary_properties` dzieli właściwości na 4 grupy (`DietaryPropertyType`):
  `diet`, `allergen`, `intolerance`, `restriction` z unikalnością `(type, code)`.
- Kody są spójne z kontraktem `UserProfile` (`App\Enums\DietType` oraz kolekcjami `allergies`,
  `intolerances`, `food_restrictions`), np.:
  - `diet`: `omnivore`, `vegetarian`, `vegan`, `pescatarian`, `flexitarian`;
  - `allergen`: `peanuts`, `tree_nuts`, `gluten`, `milk`, `eggs`, `soy`, `fish`, `crustaceans`, `sesame`, `celery`, `mustard`, `molluscs`, `lupin`, `sulphites`;
  - `intolerance`: `lactose`, `fructose`, `gluten`, `sorbitol`;
  - `restriction`: `pork`, `beef`, `alcohol`, `added_sugar`, `processed_food`.
- Semantyka `DietaryPropertyStatus` w `ingredient_dietary_properties`:
  - dla `allergen`, `intolerance`, `restriction`: `present` = potwierdzona obecność, `absent` = potwierdzony brak, `unknown` = brak danych;
  - dla `diet`: `present` = potwierdzona zgodność z dietą, `absent` = potwierdzona niezgodność, `unknown` = brak danych.
  - `may_contain` oznacza udokumentowaną możliwość obecności i jest dostępny dla `allergen` oraz `intolerance`.
- **Brak rekordu w `ingredient_dietary_properties` jest równoznaczny ze stanem `unknown`** —
  nigdy nie oznacza potwierdzonego braku alergenu ani potwierdzonej zgodności z dietą.
- **Historyczny status bez identyfikowalnego źródła ma efektywną wartość `unknown`.**
  Klasyfikator produktów i przepisów używa
  `IngredientDietaryProperty::effectiveStatus()`. Zapisany status pozostaje dostępny
  do weryfikacji. Zgłoszenie ze źródłem może uzupełnić taką ocenę.
- Tagi (`recipe_tags`) i kategorie (`recipe_categories`) mają charakter organizacyjny i nie są
  źródłem wiarygodnej klasyfikacji dietetycznej.

`DietaryPropertySeeder` dodaje brakujące definicje słownika podczas domyślnego seedowania.
Na istniejącej bazie można uruchomić go osobno poleceniem
`php artisan db:seed --class=DietaryPropertySeeder`. Definicje odpowiadają podpowiedziom profilu,
który nadal przyjmuje własne wpisy. Słownik zawiera definicje właściwości, a przykładowe
przypisania do produktów tworzy osobny `RecipesDataTestSeeder` w środowisku lokalnym i testowym.

Kontrolowany zapis produktu odbywa się przez `IngredientDietaryPropertyWriter`, który
waliduje typ i status. Dla `present`, `absent` i `may_contain` wymaga identyfikatora dowodu
w `source`, np. referencji do etykiety lub przeglądu. `notes` może uzupełniać dowód.
Czytelność i wiarygodność referencji ocenia dostawca danych. Zapis używa blokady produktu
`FOR NO KEY UPDATE`, która szereguje operacje serwisu i współdziała z blokadą klucza
obcego przy bezpośrednim insercie. Jeśli taki insert wygra, serwis odczytuje zapisany
rekord i stosuje reguły konfliktów. Ocena ze źródłem może uzupełnić zwykłe `unknown`.
Kolejne `unknown` zachowuje ocenę
udokumentowaną. Przy tym samym statusie i źródle można doprecyzować notatkę, a przy
tym samym statusie można też uzupełnić brakujące źródło historycznego rekordu.
Jeżeli zwykły zapis pomija `notes`, istniejąca notatka pozostaje w rekordzie przy tym
samym statusie. Przy zmianie statusu oceny bez źródła zapisywana jest wyłącznie notatka
przekazana w nowym zgłoszeniu.
Zgodna ocena z innego źródła zachowuje istniejący wpis. Sprzeczne udokumentowane statusy,
również zgłoszone z tego samego źródła, zgłaszają `DietaryClassificationConflict`.
Wyjątek udostępnia identyfikatory produktu i właściwości oraz status i źródło obu ocen.

Świadoma korekta korzysta z `readForCorrection()` i `correct()`. Wymaga źródła i uzasadnienia,
także przy unieważnieniu oceny przez ustawienie `unknown`. Serwis blokuje produkt i przypisanie,
a wersje odczytane do przeglądu porównuje z bieżącymi wersjami przypisania i definicji
właściwości w PostgreSQL (`xmin` i `ctid`). Zmiana któregokolwiek wiersza, w tym kodu
właściwości, wymaga ponownego odczytu. Zmiana oceny i zapis stanu przed i po
korekcie, uzasadnienia oraz czasu w `ingredient_dietary_property_corrections` są atomowe.
Historia jest powiązana z przypisaniem i usuwana razem z nim.
Po świadomym unieważnieniu kolejne zwykłe zgłoszenie oceny wywołuje konflikt.
Ocena oparta na nowych dowodach wymaga wówczas kolejnej jawnej korekty.

PostgreSQL wymaga źródła dla nowych lub aktualizowanych ocen innych niż `unknown`.
Ograniczenie `CHECK ... NOT VALID` zachowuje historyczne rekordy bez źródła. Przy ich aktualizacji
trzeba uzupełnić źródło albo zmienić status na `unknown`. Generowane kolumny oraz złożony klucz
obcy wymuszają dozwolone typy `may_contain`, również przy zmianie typu właściwości.
PHP i PostgreSQL stosują ten sam zestaw białych znaków Unicode przy sprawdzaniu źródła,
w tym U+00A0 przy kolacji `C`.
Historyczna migracja tworzy wyłącznie stany `present`, `absent` i `unknown`. Stan `may_contain`
dodaje osobna migracja. Przy `migrate:rollback --step=3` pierwsza cofana migracja
sprawdza przypisania `may_contain` i historię korekt. Gdy którekolwiek z nich istnieją,
blokuje rollback przed usunięciem tabeli lub ograniczeń.
Cofanie obejmujące migracje klasyfikacji działa w jednej transakcji PostgreSQL.
Blokada tabeli przypisań pozostaje aktywna między krokami, a zmiany schematu i wpisów
w tabeli migracji są zatwierdzane razem.

### Reguły klasyfikacji produktów i przepisów

`IngredientDietaryClassifier` interpretuje przypisania produktu w granicach przekazanego
słownika. Brak przypisania, brak identyfikowalnego źródła i zapisane `unknown`, także po
unieważnieniu, nie są przesłankami do potwierdzenia właściwości. W produkcie złożonym
każda właściwość jest oceniana osobno według dostępnych danych o produkcie.

Wegańska, wegetariańska i peskatariańska tworzą kolejność od najbardziej do najmniej
restrykcyjnej. Udokumentowana obecność wołowiny lub wieprzowiny (`restriction:beef` lub
`restriction:pork` ze statusem `present`) jest przesłanką niezgodności z każdą z tych
trzech diet. Potwierdzona zgodność przechodzi w stronę mniej restrykcyjną, a potwierdzona
niezgodność w stronę bardziej restrykcyjną. Sprzeczne przesłanki dają `unknown` i zachowują
kody, statusy oraz źródła obu ocen. Ocena uczestnicząca w sprzeczności sama nie rozstrzyga
wyniku innej diety. Niezależna, niesprzeczna przesłanka może go rozstrzygnąć, a informacja
o sprzeczności pozostaje w powodach. `omnivore` zwraca `unknown` z powodem
`unrestricted_diet`, a `flexitarian` z powodem `soft_preference`.

`RecipeDietaryClassifier` stosuje następujące priorytety do statusów pozycji przepisu:

| Typ | Statusy od najwyższego priorytetu |
| --- | --- |
| Dieta | `absent` → `unknown` → `present` |
| Alergen lub nietolerancja | `present` → `may_contain` → `unknown` → `absent` |
| Pozostałe ograniczenia | `present` → `unknown` → `absent` |

Pusty przepis ma status `unknown` dla każdej właściwości. Pozycja opisowa bez referencji
katalogowej daje `unknown`. Referencja katalogowa wskazuje dane również dla produktu
nieaktywnego i pozycji z dodatkową nazwą źródłową. Powtórzenia produktu zachowują
osobne identyfikatory pozycji. Ilość, kolejność i liczba porcji nie wpływają na wynik.

Oba serwisy przyjmują wcześniej pobrany słownik (`DietaryProperty`) i przypisania
(`IngredientDietaryProperty`). Klasyfikator przepisu przyjmuje dodatkowo pozycje
(`RecipeIngredient`) oraz przypisania pogrupowane po ID produktu. Przekazywany słownik
powinien zawierać wszystkie diety służące do wnioskowania. Serwisy wykonują obliczenia
w pamięci, bez zapytań i bez przechowywania wyników pomiędzy wywołaniami. Odczyt aktualnego,
spójnego zestawu danych należy do wywołującego.

Wyniki są indeksowane po `type:code`. Każdy wynik zawiera status, powody oraz
`decisiveRecipeIngredientIds` dla pozycji o statusie rozstrzygającym agregację.
Powody zachowują także dane z pozostałych pozycji. Rozróżniają ocenę bezpośrednią,
wniosek, sprzeczność i brak danych, a dla dowodu podają jego kod i źródło.
Na przykład `may_contain` dla mleka może współistnieć z powodem `missing_ingredient`
dla nieznanej pozycji. `may_contain` opisuje udokumentowaną możliwość obecności,
a `absent` wymaga udokumentowanej nieobecności we wszystkich pozycjach.

---

### Zgodność z profilem użytkownika

`RecipeCompatibilityEvaluator` przyjmuje aktualny profil, słownik, wynik
`RecipeDietaryClassifier`, pozycje przepisu oraz wcześniej pobrane produkty i aliasy.
Serwis domenowy wyznacza ocenę przy każdym wywołaniu na podstawie przekazanych danych.
Profil zachowuje dotychczasowe listy tekstowe i przyjmuje własne wpisy.

- Alergie, nietolerancje i ograniczenia są mapowane w ramach odpowiedniego typu.
  Dokładny kod ma pierwszeństwo i kończy mapowanie wpisu. Przykładowo `alcohol`
  oznacza wyłącznie `restriction:alcohol`, nawet gdy istnieje taki alias produktu.
  Znormalizowana nazwa ze słownika lub kod zapisany ze spacjami zamiast podkreśleń
  musi dawać jednoznaczne dopasowanie.
- `food_restrictions` obsługuje również dokładną nazwę lub alias produktu i zapis
  `ingredient:<id>`. Wywołujący przekazuje wszystkie dokładne dopasowania z katalogu,
  także nieaktywne i niewystępujące w przepisie. Własny wpis, np. `alkohol`, pasujący
  po nazwie do właściwości i do produktu jest oceniany w obu znaczeniach.
  Przy `ingredient:<id>` pasująca pozycja
  sama potwierdza obecność produktu. Pozycje opisowe i pusty przepis nie potwierdzają
  nieobecności. Ocena dotyczy referencji katalogowych w pozycjach przepisu.
- `vegan`, `vegetarian` i `pescatarian` są wymaganiami twardymi. `omnivore` nie
  dodaje ograniczenia. Dla `flexitarian` zgodność wegetariańska jest miękką
  preferencją. `food_preferences` korzysta z opcjonalnych faktów przekazanych
  przez wywołującego. Dla preferencji `false` oznacza niespełnienie, a `null` brak
  podstaw do oceny. Preferencje nie zmieniają statusu zgodności.

Priorytet to `incompatible` → `unknown` → `compatible`. Potwierdzona i potencjalna
obecność alergenu lub czynnika nietolerancji powoduje niezgodność, z odrębnymi
powodami. Nierozpoznane, niejednoznaczne i nierozstrzygnięte wymagania dają
`unknown`, chyba że inne wymaganie jest naruszone. Wynik zachowuje oceny źródłowe
i identyfikatory pozycji. Jest oceną na podstawie dostępnych danych, bez gwarancji
bezpieczeństwa zdrowotnego.

### Odczyt przez REST

Oba odczyty wymagają JWT i stosują `RecipePolicy::view`. Zalogowany użytkownik może
odczytać własny przepis oraz przepis publiczny lub systemowy. Cudzy prywatny przepis
zwraca `404`. Klasyfikacja ogólna jest taka sama dla wszystkich uprawnionych
użytkowników. Zgodność korzysta wyłącznie z profilu wskazanego przez JWT. Obie
odpowiedzi zwracają `Cache-Control: no-store`.

- `GET /api/recipes/{recipe}/dietary-classification` zwraca `data.recipe_id` oraz
  `data.properties`, ze statusem, powodami, flagami `incomplete` i `has_conflict`
  oraz identyfikatorami pozycji rozstrzygających wynik.
- `GET /api/recipes/{recipe}/compatibility` zwraca `data.recipe_id`, `data.status`,
  `data.requirements` oraz `data.preferences`. Wymagania zawierają przyczynę,
  powiązaną klasyfikację lub identyfikator produktu oraz identyfikatory pozycji.
  Dla zwykłych preferencji żywieniowych ten odczyt zwraca `fulfilled: null`,
  ponieważ nie dostarcza dodatkowych faktów o nich.

Widoczność, skład, właściwości, profil oraz dopasowania katalogowe są czytane
w jednej transakcji tylko do odczytu z izolacją PostgreSQL `REPEATABLE READ`.
Zapytania o przypisania, produkty i aliasy są zbiorcze. Zasoby książki kucharskiej
zachowują dotychczasowe reprezentacje. Publiczne przepisy są już dostępne przez
te odczyty po uwierzytelnieniu. Lista publicznego katalogu należy do #50.

## 17. Wartości pochodne i przygotowanie pod planer posiłków

Tabela `recipes` **nie przechowuje** kolumn pochodnych (`total_calories`, `total_protein`,
`calories_per_serving`, `average_rating`, `ratings_count`, `is_vegan` itp.) ani indywidualnej
zgodności z profilem użytkownika. Wartości odżywcze i klasyfikacje są wyznaczane
dynamicznie. Wartości pochodne korzystają z danych źródłowych:

- `ingredient_nutrition` + `recipe_ingredients` + `units` / `ingredient_unit_conversions` + `recipes.servings` (#46, #48);
- `ingredient_dietary_properties` (#49);
- `recipe_ratings` (#53 — dla braku ocen: `average_rating: null`, `ratings_count: 0`).

Indeksy na `recipes`, `recipe_ingredients` i `ingredient_dietary_properties` wspierają
zbiorcze pobieranie kandydatów oraz filtrowanie w SQL na potrzeby przyszłego planera posiłków
bez ładowania wszystkich przepisów do pamięci PHP.

---

## 18. Fabryki i podstawowe seedery

- Wszystkie 17 modeli biznesowych posiada fabryki Eloquent w `backend/database/factories/`
  generujące poprawne rekordy zgodne z ograniczeniami PostgreSQL (w tym stany `public()`,
  `private()`, `system()`, `imported()`, `incomplete()`, `withoutNutrition()`, `withNutrition()`,
  `base()`, `descriptive()`, `unparsed()`, `normalized()`). Fabryki nigdy nie tworzą kont
  z rolą administratora.
- **`UnitSeeder`** (#46) wpisuje słownik jednostek i aliasów w każdym środowisku; wywołują go
  `DatabaseSeeder` i `RecipesDataTestSeeder`.
- Podstawowy seeder testowy **`RecipesDataTestSeeder`** (dozwolony wyłącznie w środowiskach
  `local` i `testing`, nie wywoływany przez `DatabaseSeeder`) uruchamia się jawnie:

  ```bash
  docker compose exec backend php artisan db:seed --class=RecipesDataTestSeeder
  ```

  Seeder jest odporny na ponowne uruchomienie, nie modyfikuje `DevelopmentUserSeeder` ani
  istniejących kont użytkowników, a wszystkie wartości odżywcze są w nim jawnie oznaczone jako
  syntetyczne dane testowe (niezweryfikowane względem USDA).

---

## 19. Granice odpowiedzialności pozostałych Issues M03

| Issue | Odpowiedzialność budowana na tym modelu |
| --- | --- |
| #45 | Panel/API katalogu produktów, filtrowanie `is_active`, wyszukiwanie po `normalized_name`, import USDA FDC |
| #46 | `UnitConversionService`, przeliczenia masa↔objętość z gęstością, skalowanie porcji, rozpoznawanie niejednoznacznych aliasów |
| #47 | CRUD książki kucharskiej, walidacja ręcznych przepisów, zarządzanie kolejnością kroków/składników, upload/usuwanie plików `recipe_images` |
| #48 | Obliczanie kalorii i makroskładników przepisu oraz porcji, detekcja niekompletności |
| #49 | Reguły i zapytania klasyfikacji dietetycznej przepisów, ocena zgodności z `UserProfile` |
| #50 | Publiczny katalog przepisów, wyszukiwanie i filtrowanie |
| #51 | Ręcznie opracowane 20+ przepisów demonstracyjnych i docelowe kategorie |
| #52 | Integracja TheMealDB, parser ilości, tworzenie niezależnych kopii i sprawdzanie zgodności `source_recipe_id` |
| #53 | CRUD ocen i komentarzy, zakaz oceniania własnego przepisu, agregacja ocen i kontrola widoczności |
| #54 | Końcowa weryfikacja M03 |

---

## 20. Znane ograniczenia modelu (egzekwowane w warstwie aplikacyjnej)

Ponieważ PostgreSQL nie korzysta w tym projekcie z triggerów ani funkcji bazodanowych,
poniższe reguły międzyrekordowe należą do logiki biznesowej kolejnych zadań:

1. **Zgodność źródła i `external_id` dla `source_recipe_id` (#52):** baza gwarantuje istnienie
   rekordu `source_recipe_id` i brak samoodwołania; warstwa importu weryfikuje, że wskazywany
   rekord jest przepisem `system` o tym samym `source` i `external_id`.
2. **Zakaz oceniania własnego przepisu i widoczność ocen/komentarzy (#53):** baza pilnuje
   `rating BETWEEN 1 AND 5` oraz `UNIQUE (recipe_id, user_id)`; kontrola `recipe.user_id !== user.id`
   i widoczności `public` należy do #53.
3. **Aktualność `normalized_quantity` (#46, #48):** wartości znormalizowane w `recipe_ingredients`
   są pochodne i nie zależą od danych produktu (tylko od standardowych przeliczników), więc zmiana
   gęstości lub przelicznika ich nie dezaktualizuje. Po zmianie `quantity` lub `unit_id` wypełnia je
   `RecipeIngredientNormalizer` ([unit-conversion.md](unit-conversion.md)); baza nie ogranicza
   `normalized_unit_id` wyłącznie do jednostek bazowych.
4. **Ciągłość numeracji `position` (#47):** baza wymusza `position > 0` i unikalność w obrębie
   przepisu, nie wymusza braku luk po usunięciu elementu.
5. **Fizyczne pliki zdjęć (#47, #52):** kaskadowe usunięcie rekordu `recipe_images` nie usuwa
   pliku z Laravel Storage — musi to wykonać serwis aplikacyjny.
6. **Brak konfliktów `ingredient_unit_conversions` z jednostkami bazowymi (#46):** przelicznik
   produktowy nie może zastępować standardowego. Pilnuje tego model `IngredientUnitConversion`
   przy zapisie; zapis z pominięciem zdarzeń modelu serwis konwersji ignoruje.
