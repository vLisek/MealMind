# Katalog produktów i dane żywieniowe (#45)

> **Status: wersja robocza.** Zaimplementowane są: normalizacja nazw, walidacja
> wartości liczbowych, wyznaczanie kompletności i wyszukiwanie dokładnych
> kandydatów. Import USDA, endpointy i panel administracyjny jeszcze nie
> istnieją — sekcje o nich opisują planowany kontrakt do uzgodnienia z
> #46–#52. Model danych: [recipes-data-model.md](recipes-data-model.md).

## 1. Źródło danych

| Element | Wartość |
| --- | --- |
| Zbiór | USDA FoodData Central, **SR Legacy** |
| Wydanie | kwiecień 2018 — ostateczne, USDA nie będzie go aktualizować |
| Oznaczenie w MealMind (`source_version`) | `sr_legacy_2018-04` |
| Identyfikator źródła (`source`) | `usda_fdc` |
| Adres | <https://fdc.nal.usda.gov/fdc-datasets/FoodData_Central_sr_legacy_food_csv_2018-04.zip> |
| Strona pobierania | <https://fdc.nal.usda.gov/download-datasets/> |
| Licencja | CC0 1.0 (domena publiczna); USDA prosi o wskazanie FoodData Central jako źródła |

SR Legacy to historyczny zbiór produktów ogólnych, nie katalog artykułów
handlowych. Aplikacja nie korzysta z API USDA w czasie działania. Archiwum
ani pliki CSV nie trafiają do repozytorium.

### 1.1. Weryfikacja plików

USDA nie publikuje na stronach pobierania sum kontrolnych. Poniższe SHA-256
policzono dla plików pobranych z powyższego adresu 2026-12-16.

| Plik | SHA-256 |
| --- | --- |
| `FoodData_Central_sr_legacy_food_csv_2018-04.zip` | `b80817294b8850530aaedf2e515c02593b1824f763a0ff356e5c2081643e6fd0` |
| `food.csv` | `de8b0390058db4f102368c9fbdfde144790b480ff4cb0507c0e060ef99805dee` |
| `food_nutrient.csv` | `6d07e6fc062b09750c4d95112be5a5cdb56a2346efcfd0c96b7a7d705812d4bd` |
| `nutrient.csv` | `466ab9d011094cc1ad8d939b246693988b56817c42d0e40a98820723695c6084` |

Archiwum ma ok. 6,1 MB i zawiera jeden katalog z plikami (ok. 40 MB po
rozpakowaniu, z czego `food_nutrient.csv` ok. 36 MB). Pliki CSV mają
zakończenia LF, nie mają BOM, a wszystkie pola są w cudzysłowach.

### 1.2. Struktura i zawartość

| Plik | Używane kolumny |
| --- | --- |
| `food.csv` | `fdc_id`, `data_type`, `description`, `food_category_id`, `publication_date` |
| `food_nutrient.csv` | `id`, `fdc_id`, `nutrient_id`, `amount`, `data_points`, `derivation_id`, `min`, `max`, `median`, `footnote`, `min_year_acquired` |
| `nutrient.csv` | `id`, `name`, `unit_name`, `nutrient_nbr`, `rank` |

Import potrzebuje tylko części tych kolumn (patrz mapowanie).

Sprawdzone na tym wydaniu:

- 7793 produkty (`data_type = sr_legacy_food`), unikalne `fdc_id` i opisy;
- opisy są w ASCII, niepuste, najdłuższy ma 134 znaki;
- każdy produkt ma wszystkie cztery wartości odżywcze, bez powtórzeń;
- zakresy na 100 g: energia 0–902 kcal, białko 0–88,32 g, węglowodany
  0–100 g, tłuszcz 0–100 g;
- wartości mają najwyżej 4 miejsca po przecinku.

Według opisu pól USDA `food_nutrient.amount` to ilość składnika **na 100 g**
produktu w jednostce z `nutrient.unit_name`. Import niczego nie przelicza
przez wielkość porcji.

## 2. Mapowanie

| Dane FDC | MealMind |
| --- | --- |
| `food.fdc_id` | `ingredient_sources.external_id` (tekst) |
| `food.description` | `ingredients.name` (przy tworzeniu) i `ingredient_sources.source_name` |
| stała `usda_fdc` | `ingredient_sources.source`, `ingredient_nutrition.source` |
| wydanie zbioru | `ingredient_sources.source_version` |
| czas importu | `ingredient_sources.imported_at` |

`food.publication_date` (w tym wydaniu zawsze `2019-04-01`) to data publikacji
w FoodData Central, a nie data aktualizacji rekordu, więc `source_updated_at`
pozostaje `NULL`.

| `nutrient.id` | Nazwa w FDC | Pole | Jednostka |
| --- | --- | --- | --- |
| 1008 | Energy | `energy_kcal` | `KCAL` |
| 1003 | Protein | `protein_g` | `G` |
| 1005 | Carbohydrate, by difference | `carbohydrates_g` | `G` |
| 1004 | Total lipid (fat) | `fat_g` | `G` |

Energia w kJ (1062) i energie Atwatera (2047, 2048) nie są używane. Brakującej
energii nie wylicza się z makroskładników. Import nie przenosi gęstości,
porcji, alergenów ani klasyfikacji dietetycznej i nie tłumaczy nazw.

## 3. Wartości liczbowe i kompletność

- `NULL` oznacza brak informacji, `0` — rzeczywiste zero.
- Wartość to zapis dziesiętny z kropką, np. `12.5`. Odrzucane są: tekst,
  `NaN`, nieskończoność, notacja wykładnicza, przecinek, znak `+` lub `-`,
  więcej niż 4 miejsca po przecinku (bez zaokrąglania; końcowe zera się nie
  liczą). Parsowanie nie używa `float`.
- Zakres na 100 g: makroskładnik 0–100 g, energia 0–1000 kcal. Nie wymaga się
  zgodności sumy makroskładników ani energii z przelicznikami 4/4/9.
- Kompletność wyznaczana jest z wartości, bez flagi w bazie: `complete`
  (cztery), `partial` (od jednej do trzech), `missing` (żadna albo brak
  rekordu).

## 4. Normalizacja i dopasowywanie nazw

`App\Services\Ingredients\IngredientNameNormalizer` jest jedynym źródłem pola
`normalized_name`. Kolejne kroki:

1. Unicode NFKC;
2. usunięcie znaków sterujących i formatujących (np. NUL, spacja zerowej
   szerokości, BOM, miękki dywiz);
3. zamiana każdego ciągu białych znaków (także NBSP) na jedną spację
   i obcięcie skrajnych;
4. małe litery;
5. zamiana polskich liter `ą ć ę ł ń ó ś ź ż` na `a c e l n o s z z`.

Pozostałe znaki diakrytyczne, interpunkcja i określenia wariantu (np. „surowy”)
zostają. Pole `name` przechowuje nazwę do prezentacji. Wynik może być pusty
(nazwa z samych białych znaków) — taka nazwa musi zostać odrzucona.

`IngredientCandidateFinder::findExact()` zwraca wszystkie produkty, których
nazwa główna lub alias po normalizacji są identyczne z szukaną nazwą (domyślnie
tylko aktywne, bez duplikatów, po ID). Nigdy nie wybiera jednego z nich. Także
pojedynczy wynik nie potwierdza tożsamości produktu (#52).

## 5. Planowany kontrakt API (niezaimplementowany)

| Metoda | Ścieżka | Dostęp |
| --- | --- | --- |
| GET | `/api/ingredients` | zalogowany, tylko aktywne |
| GET | `/api/ingredients/{ingredient}` | zalogowany, także nieaktywny po ID |
| GET | `/api/admin/ingredients` | administrator |
| GET | `/api/admin/ingredients/{ingredient}` | administrator |
| POST | `/api/admin/ingredients` | administrator |
| PATCH | `/api/admin/ingredients/{ingredient}` | administrator |
| DELETE | `/api/admin/ingredients/{ingredient}` | administrator |

Parametry listy: `q`, `page`, `per_page` (domyślnie 20, maks. 100), `sort`
(`name`, `created_at`, `updated_at`), `direction` (`asc`, `desc`),
`nutrition_status` (`complete`, `partial`, `missing`), a dla administratora
także `is_active` i `source`.

Odpowiedź listy:

```json
{"data":{"items":[],"pagination":{"page":1,"per_page":20,"total":0,"last_page":1}}}
```

Identyfikatory są liczbami, a wartości dziesiętne ciągami lub `null`. Brak
danych żywieniowych nie jest przedstawiany jako zera. Usunięcie produktu
użytego w przepisie zwraca `409 ingredient_in_use`.

Alias może mieć `locale` `pl`, `en` albo `null`. Schemat z #44 dopuszcza jeden
alias o danej znormalizowanej formie na produkt, niezależnie od `locale`.
