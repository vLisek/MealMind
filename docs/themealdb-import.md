# Import przepisów z TheMealDB (#52)

Backend pobiera przepisy z [TheMealDB](https://www.themealdb.com/), zapisuje je
w publicznym katalogu jako przepisy systemowe i tworzy z nich prywatne kopie
użytkowników. Frontend rozmawia wyłącznie z API MealMind.

## Konfiguracja

| Zmienna | Domyślnie | Znaczenie |
| :--- | :--- | :--- |
| `THEMEALDB_BASE_URL` | `https://www.themealdb.com/api/json/v1` | Adres API |
| `THEMEALDB_API_KEY` | `1` | Klucz; `1` to darmowy klucz deweloperski |
| `THEMEALDB_IMPORT_IMAGES` | `true` | `false` wyłącza pobieranie zdjęć |

Import wymaga słownika jednostek. Po migracjach (pierwsze uruchomienie i
aktualizacja) wykonaj:

```bash
docker compose exec backend php artisan db:seed --class=UnitSeeder --force
```

Zmienne są przekazywane do `backend` i `queue-worker` w `docker-compose.yaml`.
Po ich zmianie: `docker compose up -d`.

## Warunki korzystania z danych

Stan na 2026-12-31 (regulamin serwisu z 2025-07-01):

- wolno kopiować i modyfikować treść pobraną przez oficjalne endpointy,
- darmowe użycie obejmuje projekty deweloperskie (dane i grafiki),
- publikacja aplikacji w sklepach wymaga płatnej subskrypcji,
- nie wolno przedstawiać grafik jako własnych; należy linkować do źródła.

**Ograniczenia zdjęć.** Źródło nie potwierdza licencji Creative Commons dla
poszczególnych zdjęć (pole `strCreativeCommonsConfirmed` było puste we wszystkich
792 sprawdzonych rekordach). Zapisujemy wtedy `license = null`, atrybucję
`TheMealDB (https://www.themealdb.com/)` i adres pliku, a interfejs pisze wprost,
że licencja nie jest potwierdzona. Przed publicznym lub komercyjnym wdrożeniem
trzeba to zweryfikować albo ustawić `THEMEALDB_IMPORT_IMAGES=false`.

Zdjęcia są pobierane tylko przez HTTPS z `themealdb.com/images/media/meals/`,
bez przekierowań, do 5 MB, i przechodzą tę samą kontrolę co wgrane przez
użytkownika. Błąd zdjęcia nie przerywa importu przepisu.

## Model danych

| | Przepis katalogowy | Kopia użytkownika |
| :--- | :--- | :--- |
| `owner_type` / `user_id` | `system` / `NULL` | `user` / właściciel |
| `source` / `external_id` | `themealdb` / id źródła | te same |
| `source_recipe_id` | `NULL` | id przepisu katalogowego |
| `visibility` | `public` | `private` |

- Kopia ma własne wiersze składników, kroków i tagów oraz własny plik zdjęcia.
  Zmiana lub usunięcie przepisu katalogowego jej nie dotyka
  (`source_recipe_id` staje się `NULL`).
- Indeksy unikalne pilnują jednego przepisu katalogowego na `external_id` i
  jednej kopii na użytkownika. Ponowny import zwraca istniejący rekord.
- Minimum do zapisania: tytuł, co najmniej jeden nazwany składnik i jeden krok.
  Rekord bez tego jest odrzucany (`invalid_source_data`). Instrukcje dłuższe niż
  2000 znaków są dzielone na kroki.
- `source_metadata` przechowuje oryginalną kategorię, kuchnię, tagi, adresy
  źródłowe i czas pobrania.

## Import katalogu (operacja techniczna)

```bash
docker compose exec backend php artisan recipes:import-themealdb --limit=25
```

| Opcja | Znaczenie |
| :--- | :--- |
| `--all` | wszystkie przepisy (litery `a`–`z` i cyfry) |
| `--letter=b` | przepisy na daną literę lub cyfrę (można powtarzać) |
| `--id=52772` | konkretne przepisy (można powtarzać) |
| `--limit=N` | zakończ po N przepisach |
| `--dry-run` | tylko analiza, bez zapisu |
| `--refresh` | nadpisz istniejące przepisy **katalogowe** danymi ze źródła |
| `--no-images` | bez zdjęć |
| `--delay=500` | przerwa między żądaniami w ms |

Trzeba podać `--all`, `--letter`, `--id` albo `--limit`. Kody wyjścia: `0` koniec
(odrzucone rekordy są wypisane), `1` błąd pobrania lub zapisu (reszta została
zaimportowana), `2` błędne opcje, `3` trwa inny import. Polecenie samo uzupełnia
słowniki jednostek i kategorii.

**Aktualizacje.** Zwykły import nigdy nie zmienia istniejącego przepisu.
`--refresh` to świadoma operacja: zastępuje składniki, kroki i tagi przepisu
katalogowego (także ręczne poprawki w nim) i pobiera zdjęcie ponownie. Kopie
użytkowników pozostają bez zmian.

## Składniki

Produkt z katalogu (#45) jest przypisywany tylko wtedy, gdy:

1. nazwa jest w ręcznie sprawdzonej mapie
   `backend/app/Services/ThemealDb/IngredientNameMap.php` (nazwa → `fdc_id`
   USDA) i ten produkt jest zaimportowany oraz aktywny, albo
2. dokładnie jeden aktywny produkt ma taką nazwę lub alias.

W pozostałych przypadkach pozycja zostaje nierozpoznana, z oryginalną nazwą i
miarą. Import nie tworzy produktów. Nazwy wieloznaczne (`pepper`, `coriander`,
`thyme`, `vegetable oil`) celowo nie są w mapie. Bez katalogu USDA (patrz
[ingredient-catalog.md](ingredient-catalog.md)) mapa nie działa.

## Parser ilości

Klasa `MeasureParser`. Niejasny zapis daje brak ilości i jednostki; tekst
źródłowy zawsze zostaje w `source_quantity_text`.

| Zapis | Wynik |
| :--- | :--- |
| `1 tsp`, `2 tbs`, `1 cup` | łyżeczka 5 ml, łyżka 15 ml, szklanka 250 ml (konwencja tego źródła) |
| `100g`, `1 L`, `2 cloves minced` | liczba + jednostka ze słownika (#46) |
| `2`, `2 large`, `1 finely chopped` | sztuki, tylko dla policzalnych składników (krótka lista w `CountableIngredients`, np. `eggs`, albo produkt z przelicznikiem `piece`); inaczej brak |
| `8 oz (225g)` | 225 g |
| `1/2`, `1 ½`, `2-1/2` | ułamki i liczby mieszane |
| `75g/3oz` | 75 g (wariant metryczny) |
| `Pinch`, `To taste`, `Juice of 1`, `1 knob` | brak |
| `2-3 tbsp`, `1 clove to 2 cloves`, `2 x 400g`, `1,5 kg`, `3lb 5oz` | brak (kilka możliwych odczytów) |
| `0 g`, `1/0` | brak |

Brak danych nie jest zerem: porcje i czas przygotowania pozostają `NULL`, bo
źródło ich nie podaje. Wartości odżywcze (#48) i klasyfikacja dietetyczna (#49)
traktują nierozpoznane pozycje jako niekompletne.

## Kategorie

| TheMealDB | MealMind | Rola dla planera |
| :--- | :--- | :--- |
| Breakfast | `sniadania` | breakfast |
| Dessert | `desery` | snack |
| Starter, Side | `przekaski` | snack |
| Beef, Chicken, Goat, Lamb, Pasta, Pork, Seafood, Vegan, Vegetarian, Miscellaneous | `obiady` | main |

Każda inna niepusta kategoria też daje `obiady` i rolę main; nazwa ze źródła
zostaje w `source_metadata`. Brak kategorii daje `category_id = NULL`.

## Import przez użytkownika

`/recipes/import` → wyszukiwanie (`GET /api/themealdb/meals`) → `POST
/api/recipe-imports` → odpytywanie `GET /api/tasks/{id}` co 2 s → przejście do
przepisu i uzupełnienie braków w edytorze. Zalogowany użytkownik może też dodać
kopię ze strony przepisu katalogowego. Kontrakt:
[service-communication.md](service-communication.md#import-przepisów-themealdb-52).

Zadanie ma 3 próby (odstępy 5 i 20 s) i limit 60 s. Każdy krok można bezpiecznie
powtórzyć. Po zmianie kodu: `docker compose restart queue-worker`.

## Rozbudowa o model językowy

Normalizację wykonują `IngredientMatcher` i `MeasureParser`. Lokalny model można
dołożyć jako kolejny krok po nich, dla pozycji nierozpoznanych; oryginalne teksty
są zachowane. Nie jest to częścią #52.
