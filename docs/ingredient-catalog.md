# Katalog produktów i dane żywieniowe (#45)

> Zaimplementowane są: normalizacja nazw, walidacja
> wartości liczbowych, kompletność, wyszukiwanie dokładnych kandydatów i import
> USDA, REST API (odczyt i zapis) i jego dokumentacja OpenAPI
> ([openapi.md](openapi.md)) oraz panel administracyjny (`/admin/ingredients`).
> Model danych:
> [recipes-data-model.md](recipes-data-model.md).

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
Ponowny import zachowuje przypisania właściwości dietetycznych produktu wraz z ich
źródłami. Dla nowo zaimportowanego produktu brak przypisania oznacza brak informacji.
Kontrolowany zapis klasyfikacji opisuje [model danych](recipes-data-model.md#16-klasyfikacja-dietetyczna-i-zgodność-z-profilem-użytkownika).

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

## 5. Import USDA

Komenda czyta lokalne, rozpakowane pliki; nie pobiera niczego z sieci i nie
jest uruchamiana automatycznie (ani przez seeder, ani przez endpoint).

### 5.1. Przygotowanie plików (PowerShell)

Pobierz archiwum z adresu z sekcji 1 poza repozytorium, sprawdź sumę i rozpakuj:

```powershell
Get-FileHash .\FoodData_Central_sr_legacy_food_csv_2018-04.zip -Algorithm SHA256
```

```powershell
Expand-Archive .\FoodData_Central_sr_legacy_food_csv_2018-04.zip -DestinationPath .
```

Skopiuj pliki do kontenera backendu (`backend/storage` nie jest montowany).
Polecenia uruchamiaj w katalogu repozytorium, podając własną ścieżkę do
rozpakowanego folderu:

```powershell
docker compose exec backend mkdir -p storage/app/private/usda
```

```powershell
docker compose cp "<folder-z-csv>/." backend:/app/storage/app/private/usda
```

Pliki znikają po odtworzeniu kontenera (np. `up --build`) — wystarczy skopiować
je ponownie. Zaimportowane dane zostają w bazie. Nie umieszczaj ich w
`backend/storage`: trafiłyby do obrazu Dockera.

### 5.2. Uruchomienie

```powershell
docker compose exec backend php artisan ingredients:import-usda --path=storage/app/private/usda --source-version=sr_legacy_2018-04 --dry-run
```

```powershell
docker compose exec backend php artisan ingredients:import-usda --path=storage/app/private/usda --source-version=sr_legacy_2018-04
```

`--dry-run` waliduje dane i przewiduje wynik bez zapisu.

Raport: `Created`, `Updated`, `Unchanged`, `Skipped` i `Invalid` są rozłączne.
`Manual nutrition protected` i `Incomplete nutrition` mogą się z nimi pokrywać.
Dla odrzuconych rekordów podawane są `fdc_id` i przyczyna (pierwsze 20).

| Kod wyjścia | Znaczenie |
| --- | --- |
| 0 | import dokończony (mógł odrzucić pojedyncze rekordy) |
| 1 | awaria w trakcie zapisu; wcześniejsze produkty są zapisane — uruchom ponownie |
| 2 | błąd opcji, plików, sumy kontrolnej, jednostek lub wersji; nic nie zapisano |
| 3 | trwa inny import |

### 5.3. Zasady zapisu

- Produkt rozpoznawany jest wyłącznie po parze (`source`, `external_id`). Nazwy
  nie łączą produktów, a źródło nie jest dopinane do produktu ręcznego.
- Produkt, źródło i żywienie zapisywane są w jednej transakcji na produkt.
- Istniejący produkt zachowuje ID, nazwę, aliasy, opis, gęstość i aktywność —
  import nie reaktywuje produktu zdezaktywowanego.
- Żywienie jest aktualizowane tylko wtedy, gdy nadal pochodzi z tego samego
  rekordu USDA. Dane `manual` (także cztery `NULL`) pozostają.
- Ponowny import bez zmian nie zmienia znaczników czasu ani `imported_at`.
- Produktu nieobecnego w nowym pliku import nie usuwa. Produkt usunięty ręcznie
  zostanie utworzony ponownie z nowym ID — dlatego zalecana jest dezaktywacja.
- Kolejność wydań wyznacza pole `released` w
  `backend/config/ingredients.php`. Dane z nowszego albo nieznanego wydania nie
  są nadpisywane starszym (`Skipped`). Nieobsługiwane wydanie jest odrzucane.
- Równoległe importy blokuje blokada doradcza PostgreSQL. Kolejność blokad
  wierszy: `ingredients`, potem źródło i żywienie — ręczna edycja katalogu musi
  zachować tę samą.

Odrzucenie całego rekordu: błędna wartość odżywcza, sprzeczne powtórzenie,
pusta nazwa lub dłuższa niż 255 znaków. Brak wartości nie jest błędem.

## 6. Kontrakt API

Wszystkie
endpointy wymagają Bearer JWT i korzystają z limitu `authenticated-api`.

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

Parametry:

- `q` — do 100 znaków; puste (także z samych niewidocznych znaków) nie filtruje;
- `page` — 1–1 000 000; strona za ostatnią ma puste `items`;
- `sort=name` porządkuje po nazwie znormalizowanej (bez względu na wielkość
  liter i polskie znaki); przy równych wartościach zawsze rosnąco po ID;
- `is_active` — `true`, `false`, `1` lub `0`;
- `source` — `usda_fdc` lub `manual`;
- parametr pusty jest traktowany jak pominięty, nieznany daje 422.

Element listy:

```json
{
  "id": 12,
  "name": "Butter, salted",
  "aliases": [{"name": "Masło solone", "locale": "pl"}],
  "is_active": true,
  "origin": "usda_fdc",
  "nutrition_source": "manual",
  "nutrition": {"energy_kcal": "717.0000", "protein_g": "0.8500", "carbohydrates_g": "0.0600", "fat_g": null},
  "nutrition_status": "partial"
}
```

Produkt może mieć wiele źródeł. `origin` i `nutrition_source` opisują różne
rzeczy:

- `origin` — pierwsze źródło zewnętrzne produktu według ID albo `manual`, gdy
  produkt nie ma źródeł. Nie oznacza, że źródło jest tylko jedno; pełną listę
  (`sources`) zwracają szczegóły administratora.
- `nutrition_source` — bieżące źródło wartości odżywczych (`null`, gdy brak
  rekordu; wtedy `nutrition` też jest `null`).

Katalog zapisuje identyfikatory `usda_fdc` i `manual`, ale dane zapisane poza
nim (np. przez `RecipesDataTestSeeder`) mogą mieć inne. API zwraca je bez zmian,
więc klient nie może zakładać zamkniętej listy.

Szczegóły (`/{ingredient}`) dodają `description`, `density_g_per_ml`
(ciąg z 6 miejscami lub `null`), `created_at` i `updated_at`. Szczegóły
administratora dodają `sources`: `source`, `external_id`, `source_name`,
`source_version`, `source_updated_at`, `imported_at`.

Kody: `401` bez tokenu, `403` dla użytkownika na ścieżkach `/api/admin/*`
(przed walidacją parametrów), `404` dla nieznanego lub niepoprawnego ID,
`422` dla błędnych parametrów, `429` po przekroczeniu limitu.

Alias może mieć `locale` `pl`, `en` albo `null`. Schemat z #44 dopuszcza jeden
alias o danej znormalizowanej formie na produkt, niezależnie od `locale`.

### 6.1. Zapis (administrator)

Treść żądania to obiekt JSON (`Content-Type: application/json`). Dozwolone są
wyłącznie pola z tabeli; inne (np. `id`, `normalized_name`, `origin`,
`sources`) dają 422.

| Pole | Reguła |
| --- | --- |
| `name` | 1–255 znaków, bez znaków sterujących; wymagane przy POST, nie może być `null` |
| `description` | do 2000 znaków albo `null`; dozwolone tabulatory i nowe linie |
| `density_g_per_ml` | ciąg dziesiętny większy od zera (do 6 miejsc) albo `null` |
| `is_active` | `true` lub `false`; domyślnie `true` |
| `aliases` | do 30 obiektów `{name, locale}`; nazwy różne po normalizacji |
| `nutrition` | obiekt z czterema opcjonalnymi polami (ciąg albo `null`) lub `null` |

`POST` tworzy produkt ręczny (`201`); bez `nutrition` (lub z `null`) nie
powstaje rekord żywienia.

`PATCH` (`200`) zmienia tylko przekazane pola. Tablica `aliases` zastępuje cały
zestaw, `[]` go czyści. Obiekt `nutrition` zmienia przekazane wartości, `{}`
niczego nie zmienia, a `nutrition: null` zapisuje ręczny rekord z czterema
`NULL` (ponowny import nie przywróci wartości). Wysłanie tych samych danych nie
zmienia znaczników czasu ani źródła żywienia.

`DELETE` (`200`, `{"data":{"success":true}}`) usuwa produkt wraz z aliasami,
źródłami i żywieniem. Produkt użyty w przepisie daje
`409 ingredient_in_use`; można go zdezaktywować przez
`PATCH {"is_active": false}`.

### 6.2. Ustalenia dla #46–#52

- Wartości dziesiętne w żądaniach i odpowiedziach to tekst z kropką, w
  precyzji modelu #44: 4 miejsca dla wartości odżywczych, 6 dla gęstości.
  Dodatkowe końcowe zera są dozwolone (`"1.500000"` przy skali 4), przekroczenie
  rzeczywistej precyzji (`"1.12345"`) daje 422 — nic nie jest zaokrąglane.
  `"0"` to zero, `null` to brak danych. Nie dotyczy to identyfikatorów,
  liczników ani paginacji.
- Źródło żywienia zmienia się na `manual` tylko przy rzeczywistej zmianie
  wartości, porównywanej liczbowo (`12.5` = `12.5000`; `null` i `0` to różne
  wartości). Wtedy `ingredient_source_id = null`, a wpis w `ingredient_sources`
  zostaje.
- Filtr `source` dotyczy powiązanych źródeł, niezależnie od bieżącego źródła
  żywienia: `usda_fdc` znajduje każdy produkt powiązany z USDA (także taki,
  którego `origin` wskazuje inne źródło), a `manual` — produkty bez źródeł
  zewnętrznych. API i interfejs pokazują pochodzenie i źródło żywienia osobno.
- `q`: wszystkie słowa muszą wystąpić w jednej znormalizowanej nazwie głównej
  albo w jednym aliasie. Bez duplikatów i bez utożsamiania produktów.
- Nieznane parametry listy: 422.
- Nazwa identyczna po polsku i angielsku: alias z `locale = null`.
- Preferowana jest dezaktywacja; usunięcie jest dopuszczalne, jeśli pozwala na
  to integralność danych.

## 7. Wynik rzeczywistego importu

Wykonany 2026-12-16 na lokalnym środowisku deweloperskim (Docker Compose na
Windows 11, PHP 8.5.13, PostgreSQL 18.7), na pustym katalogu. Sumy SHA-256
trzech plików CSV w kontenerze były zgodne z sekcją 1.1.

| Przebieg | Wynik | Czas importu |
| --- | --- | --- |
| `--dry-run` | 7793 nowe, 0 błędnych, nic nie zapisano | 3,1 s |
| pierwszy import | 7793 nowe, 0 błędnych, 0 niekompletnych | 26,3 s |
| ponowny import | 7793 niezmienione | 23,8 s |

Po obu importach: po 7793 wiersze w `ingredients`, `ingredient_sources`
i `ingredient_nutrition`, 7793 różne pary (`source`, `external_id`), a żaden
produkt nie miał zmienionego `updated_at`.

Na jednym produkcie (`fdc_id` 173410) sprawdzono też warstwą serwisu, bez HTTP:

- po dodaniu aliasu „Masło solone” i ręcznej zmianie tłuszczu import zgłosił
  `Manual nutrition protected: 1` i zachował oba wpisy;
- produkt był wyszukiwany przez `masło solone`, `maslo` i `SOLONE masło`;
- po usunięciu kolejny import utworzył go ponownie z nowym ID i danymi USDA.

### 7.1. Zapytania listy

`IngredientSearch` na 7793 produktach, pojedynczy pomiar:

| Przypadek | Wyników | Zapytań | Czas SQL |
| --- | --- | --- | --- |
| domyślna lista | 7793 | 5 | 2,6 ms |
| ostatnia strona (390) | 7793 | 5 | 14,8 ms |
| `q=butter` | 155 | 5 | 3,8 ms |
| `q=chicken raw` | 51 | 5 | 6,1 ms |
| brak wyników | 0 | 1 | 1,2 ms |
| `nutrition_status=complete` | 7793 | 5 | 3,6 ms |
| sortowanie po `updated_at`, 100 na stronę | 7793 | 5 | 3,5 ms |

Liczba zapytań nie zależy od rozmiaru strony, więc nie ma N+1. Dodatkowe
indeksy nie są potrzebne przy tym rozmiarze katalogu.

### 7.2. Panel z prawdziwym backendem

W przeglądarce, na koncie `admin@mealmind.local`, przeszły: lista, błąd
walidacji formularza, dodanie produktu z polskim aliasem, wyszukanie go bez
polskich znaków, edycja z dezaktywacją i usunięcie. Sprawdzono motyw ciemny
na desktopie i jasny w widoku 375 px (bez poziomego przewijania). Odpowiedzi
`409 ingredient_in_use` nie sprawdzono w przeglądarce (brak przepisów w bazie);
obejmują ją testy backendu i frontendu.

### 7.3. Znane ograniczenia

- Nazwy z USDA są tylko angielskie; polskie aliasy dodaje się ręcznie, więc
  zaraz po imporcie polskie wyszukiwanie nie znajduje produktów.
- W tym wydaniu każdy produkt ma komplet czterech wartości; dane częściowe
  i brakujące pojawiają się dopiero przy produktach ręcznych.
