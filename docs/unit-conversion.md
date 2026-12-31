# Jednostki miary, konwersja i skalowanie porcji (#46)

Wspólny kontrakt backendu dla książki kucharskiej (#47), obliczeń żywieniowych
(#48), importu przepisów (#52) oraz późniejszych modułów. #46 nie dodaje
endpointów HTTP ani interfejsu. Moduły korzystają z klas opisanych niżej i nie
powielają logiki konwersji.

Model danych: [recipes-data-model.md](recipes-data-model.md). Katalog
produktów: [ingredient-catalog.md](ingredient-catalog.md).

## 1. Przegląd

| Klasa (`backend/app/Services/`) | Zadanie |
| --- | --- |
| `Units\UnitResolver` | rozpoznanie jednostki z oznaczenia tekstowego |
| `Units\UnitConversionService` | konwersja ilości i przeliczanie na gramy |
| `Units\RecipeIngredientNormalizer` | pola `normalized_quantity` i `normalized_unit_id` |
| `Recipes\RecipeScaler` | skalowanie składników względem liczby porcji |

Klasy pobiera się z kontenera Laravela (wstrzyknięcie w konstruktorze albo
`app(...)`).

## 2. Słownik jednostek

Źródłem słownika jest `App\Services\Units\UnitDictionary`, a do bazy wpisuje go
`UnitSeeder`:

```powershell
docker compose exec backend php artisan db:seed --class=UnitSeeder
```

`UnitSeeder` wywołują też `DatabaseSeeder` i `RecipesDataTestSeeder`.
Uruchamiany ponownie dodaje tylko brakujące jednostki i aliasy. Nie zmienia
nazw, symboli ani `is_active`. Jeżeli jednostka o tym samym kodzie ma inną
grupę, przelicznik lub flagę bazową, seeder przerywa i niczego nie zapisuje.

Jednostki bazowe: `g` (masa), `ml` (objętość), `piece` (ilość).
Przelicznik to liczba jednostek bazowych w jednej jednostce.

### 2.1. Masa

| Kod | Przelicznik (g) | Oznaczenia | Pochodzenie wartości |
| --- | --- | --- | --- |
| `g` | 1 | g, gram, gramy, gramów, grams | SI |
| `mg` | 0,001 | mg, miligram(y/ów), milligram(s) | SI |
| `dag` | 10 | dag, dkg, deko, dekagram(y/ów), decagram(s) | SI |
| `kg` | 1000 | kg, kilo, kilogram(y/ów), kilograms | SI |
| `oz` | 28,349523125 | oz, uncja, uncje, uncji, ounce(s) | funt avoirdupois / 16 |
| `lb` | 453,59237 | lb, lbs, funt(y/ów), pound(s) | międzynarodowy funt avoirdupois |
| `pinch` | brak | szczypta, szczypty, szczypt, pinch(es) | — |

Samo `oz` oznacza uncję masy, nie uncję płynu.

### 2.2. Objętość

| Kod | Przelicznik (ml) | Oznaczenia | Pochodzenie wartości |
| --- | --- | --- | --- |
| `ml` | 1 | ml, mililitr(y/ów), milliliter(s), millilitre(s) | SI |
| `cl` | 10 | cl, centylitr(y/ów), centiliter(s), centilitre(s) | SI |
| `dl` | 100 | dl, decylitr(y/ów), deciliter(s), decilitre(s) | SI |
| `l` | 1000 | l, litr(y/ów), liter(s), litre(s) | SI |
| `tsp` | 5 | łyżeczka, łyżeczki, łyżeczek; tsp, teaspoon(s)* | konwencja MealMind |
| `tbsp` | 15 | łyżka, łyżki, łyżek, łyżka stołowa; tbsp, tbs, tbls, tblsp, tablespoon(s)* | konwencja MealMind |
| `cup_metric` | 250 | szkl, szklanka, szklanki, szklanek; cup(s)*, metric cup | konwencja MealMind |
| `tsp_us` | 4,928921594 | tsp, teaspoon(s)*, us tsp, us teaspoon | galon US (231 in³) / 768 |
| `tbsp_us` | 14,786764781 | tbsp, tbs, tbls, tblsp, tablespoon(s)*, us tbsp, us tablespoon | galon US / 256 |
| `cup_us` | 236,5882365 | cup(s)*, us cup | galon US / 16 |
| `fl_oz_us` | 29,573529563 | fl oz*, fluid ounce(s)*, us fl oz | galon US / 128 |
| `fl_oz_imp` | 28,4130625 | fl oz*, fluid ounce(s)*, imperial fl oz | galon imperialny (4546,09 ml) / 160 |
| `teacup` | brak | filiż, filiżanka, filiżanki, filiżanek, teacup(s) | — |

\* oznaczenie niejednoznaczne (sekcja 3).

**Miary kuchenne (łyżeczka 5 ml, łyżka 15 ml, szklanka 250 ml) to przyjęta
konwencja MealMind, a nie uniwersalne odpowiedniki** wszystkich miar
stosowanych na świecie. Filiżanka nie ma uniwersalnego przelicznika.

Wartości `tsp_us`, `tbsp_us` i `fl_oz_us` są zaokrąglone do 9 miejsc po
przecinku (skala kolumny `conversion_factor`).

### 2.3. Ilość

| Kod | Przelicznik (szt.) | Oznaczenia |
| --- | --- | --- |
| `piece` | 1 | szt, sztuka, sztuki, sztuk, pc, pcs, piece(s) |
| `dozen` | 12 | tuzin(y/ów), dozen(s) |
| `clove` | brak | ząbek, ząbki, ząbków, clove(s) |
| `slice` | brak | plaster, plasterek, plasterki, plasterków, plastry, plastrów, slice(s) |
| `package` | brak | op, opak, opakowanie, opakowania, opakowań, package(s), pack(s) |
| `can` | brak | puszka, puszki, puszek, can(s), tin(s) |
| `bunch` | brak | pęczek, pęczki, pęczków, bunch(es) |
| `handful` | brak | garść, garście, garści, handful(s) |

### 2.4. Rozszerzanie słownika

1. Dodaj jednostkę lub alias w `UnitDictionary` i uruchom `UnitSeeder`.
2. Grupa i przelicznik istniejącego kodu są niezmienne, bo zależą od nich
   zapisane ilości. Inny rozmiar to nowy kod.
3. Nie nadawaj przelicznika jednostce, której rozmiar zależy od produktu.
4. Jednostka bez aliasu nie zostanie rozpoznana z tekstu. Kody nie są
   oznaczeniami: `tsp` to kod łyżeczki metrycznej, a w tekście `tsp` jest
   niejednoznaczne.

## 3. Rozpoznawanie oznaczeń

`UnitResolver::resolve(string $label, ?MeasurementSystem $system = null)`
szuka wśród aktywnych jednostek po `unit_aliases.normalized_alias`.
Normalizacja jest taka jak dla nazw katalogu (NFKC, małe litery, polskie litery
bez znaków, pojedyncze spacje), a kropki są pomijane, więc `Szt.` = `szt`,
a `lyzka` = `łyżka`.

| Wynik | `unit` | `candidates` |
| --- | --- | --- |
| rozpoznana (`isResolved()`) | jednostka | — |
| niejednoznaczna (`isAmbiguous()`) | `null` | wszystkie pasujące, według ID |
| nieznana (`isUnknown()`) | `null` | pusta lista |

Dla `tsp`, `teaspoon(s)`, `tbsp`, `tablespoon(s)`, `cup(s)`, `fl oz` i
`fluid ounce(s)` kontekstem jest system miar: `Metric`, `UsCustomary` albo
`Imperial`. Bez niego, lub gdy system nie ma takiej jednostki (np. `cup` +
`Imperial`), wynik pozostaje niejednoznaczny. Resolver nigdy sam nie wybiera. Dezaktywacja jednej z jednostek też nie rozstrzyga
oznaczenia.
Parsowanie całych opisów („2 cups flour”) nie należy do #46.

## 4. Konwersja

```php
convert(string|BigRational|null $quantity, ?Unit $unit, Unit $target, ?Ingredient $ingredient = null): ConversionResult
toGrams(string|BigRational|null $quantity, ?Unit $unit, ?Ingredient $ingredient = null): ConversionResult
```

`$quantity` to tekst dziesiętny z kropką (najwyżej 6 miejsc, poniżej
100 000 000) albo dokładna wartość z wcześniejszego obliczenia.

### 4.1. Wynik

| Pole `ConversionResult` | Konwersja udana | Nieudana |
| --- | --- | --- |
| `status` | `converted` | `unconvertible` |
| `quantity` | tekst, 6 miejsc | `null` |
| `exact` | `Brick\Math\BigRational` bez zaokrągleń | `null` |
| `failure` | `null` | kod z tabeli niżej |
| `sourceQuantity`, `sourceUnit`, `targetUnit` | zawsze zachowane | zawsze zachowane |
| `factors` | użyte przeliczniki (`type`, `value`, `unitCode`, `source`) | pusta lista |

Zero na wejściu daje prawdziwe `"0.000000"`. Brak danych nigdy nie jest zerem.

| `failure` | Znaczenie |
| --- | --- |
| `missing_quantity` | nie podano ilości |
| `missing_unit` | nie podano jednostki |
| `incompatible_units` | różne grupy jednostek i nie podano produktu |
| `missing_ingredient` | jednostka bez standardowego przelicznika i nie podano produktu |
| `missing_density` | dane produktu są w innej grupie, a produkt nie ma gęstości |
| `missing_unit_conversion` | produkt nie ma danych dla tej jednostki |
| `result_out_of_range` | niezerowy wynik zaokrągliłby się do 0 albo nie mieści się w `NUMERIC(14,6)` |

**Błędne żądanie to wyjątek, nie wynik.** Ilość ujemna, niebędąca liczbą
dziesiętną, zbyt dokładna lub zbyt duża rzuca
`App\Exceptions\Ingredients\InvalidDecimalValue` (pole `reason`). Endpoint,
który przyjmuje ilość od klienta, zamienia go na `422 validation_failed`.

### 4.2. Kolejność przeliczników

1. Ta sama jednostka: ilość bez zmian.
2. Ta sama grupa i obie jednostki mają przelicznik: wyłącznie
   `units.conversion_factor`. Dane produktu go nie zastępują.
3. W pozostałych przypadkach potrzebny jest produkt. Rozmiar każdej jednostki
   (w gramach lub mililitrach) ustalany jest kolejno z:
   1. standardowego przelicznika albo wpisu produktu dla tej jednostki
      (`grams_per_unit`, `milliliters_per_unit`);
   2. gęstości `ingredients.density_g_per_ml` i rozmiaru w drugiej grupie;
   3. dla standardowych jednostek ilościowych (np. tuzin): danych `piece`
      tego produktu pomnożonych przez przelicznik.
4. Konwersja idzie przez masę albo objętość. Ścieżka bez gęstości ma
   pierwszeństwo przed ścieżką z gęstością, a przy równych warunkach wygrywa
   masa.

Gęstość ani masa sztuki nigdy nie są zakładane, a dane jednego produktu nie
są używane dla innego. Zdezaktywowany produkt i jednostka konwertują się jak
aktywne.

Przykład sprzeczności: oliwa o gęstości 0,92 z wpisem `tbsp` = 14 g. Łyżka to
14 g (nie 13,8 g), łyżka w mililitrach to nadal 15 ml, a 3 łyżeczki (bez
własnego wpisu) to 13,8 g.

### 4.3. Definicje przeliczników produktowych

Przelicznik produktowy nie może zastępować standardowego: niedozwolone jest
`grams_per_unit` dla jednostki masy z przelicznikiem (np. `kg`) oraz
`milliliters_per_unit` dla jednostki objętości z przelicznikiem (np. `ml`,
`cup_us`). Dane z drugiej grupy są dozwolone (np. ile ml zajmuje 1 kg
produktu).

- Zapis przez model `IngredientUnitConversion` rzuca
  `InvalidUnitConversionDefinition` (pola `field`, `unitCode`). Przyszły
  endpoint edycji przeliczników zamienia go na `422`.
- Zapis z pominięciem zdarzeń modelu (query builder, `withoutEvents`) nie jest
  sprawdzany. Serwis ignoruje wtedy sprzeczną wartość i zapisuje ostrzeżenie w
  logu.

### 4.4. Precyzja

- Obliczenia na ułamkach (`brick/math`), bez `float` i bez zaokrągleń
  pośrednich.
- Zaokrąglane jest tylko pole `quantity`: 6 miejsc, połówki w górę, jak
  `NUMERIC` w PostgreSQL.
- Do dalszych obliczeń i sumowania używaj `exact`.

## 5. Normalizacja składników przepisu

```php
$failure = app(RecipeIngredientNormalizer::class)->apply($recipeIngredient);
$recipeIngredient->save();
```

`normalized_quantity` i `normalized_unit_id` to ilość w jednostce bazowej tej
samej grupy (kg → g, łyżka → ml, tuzin → szt.), liczona **tylko ze
standardowych przeliczników**. Zmiana gęstości ani przelicznika produktu nie
dezaktualizuje więc zapisanych wartości.

- `apply()` ustawia oba pola i niczego nie zapisuje; zwraca `null`.
- Gdy normalizacja jest niemożliwa, czyści oba pola i zwraca powód.
  Dla jednostki bez standardowego przelicznika (np. szczypta, ząbek) jest to
  `missing_ingredient`, także gdy składnik ma produkt.
- Ilość, jednostka i teksty źródłowe nie są zmieniane.
- Ilość zerowa, ujemna, z więcej niż 6 miejscami lub typu `float` rzuca
  `InvalidDecimalValue`, także gdy brakuje jednostki lub jej przelicznika.
  Sam `UnitConversionService` przyjmuje 0; wymóg dodatniej ilości dotyczy
  składników przepisu.

#47 i #52 wywołują `apply()` przy każdej zmianie ilości lub jednostki. Klient
API nie przesyła tych pól. #48 wylicza gramy na bieżąco z `quantity` i `unit`,
przekazując do `convert()` jednostkę bazową masy z tego samego odczytu co przepis.

## 6. Skalowanie porcji

```php
$scaled = app(RecipeScaler::class)->scale($recipe, 6);
```

- Współczynnik to `docelowa / bazowa` liczba porcji (`factor()`), dokładny
  ułamek.
- `ScaledRecipe` zawiera `baseServings`, `targetServings`, `factor`,
  `ingredients` (w kolejności przepisu) i `failure`.
- `ScaledIngredient` zawiera `source` (niezmieniony `RecipeIngredient`, z niego
  produkt i jednostka), `exact`, `quantity` i `failure`.
- Nic nie jest zapisywane. Jednostka nie jest zamieniana na inną.

| Przypadek | Zachowanie |
| --- | --- |
| docelowa lub bazowa liczba porcji < 1 | wyjątek `InvalidServings` |
| przepis bez `servings` | `failure = missing_servings`, pusta lista |
| zerowa lub błędna ilość składnika (np. w niezapisanym obiekcie) | wyjątek `InvalidDecimalValue` |
| składnik bez ilości | `failure = missing_quantity`, reszta się skaluje |
| wynik zaokrągla się do 0 lub jest zbyt duży | `failure = result_out_of_range` |

## 7. Przykłady

Przykład działa w `php artisan tinker` po uruchomieniu `UnitSeeder`. Transakcja
jest na końcu wycofywana, więc dane nie zostają w bazie.

```powershell
docker compose exec backend php artisan tinker
```

```php
\Illuminate\Support\Facades\DB::beginTransaction();

$oil = \App\Models\Ingredient::create(['name' => 'Example oil', 'normalized_name' => 'example oil', 'density_g_per_ml' => '0.92']);
$unit = fn (string $code) => \App\Models\Unit::where('code', $code)->firstOrFail();
$service = app(\App\Services\Units\UnitConversionService::class);

$service->convert('1.5', $unit('kg'), $unit('g'))->quantity;           // "1500.000000"
$service->toGrams('2', $unit('tbsp'), $oil)->quantity;                 // "27.600000"
$service->toGrams('1', $unit('piece'), $oil)->failure->value;          // "missing_unit_conversion"
app(\App\Services\Units\UnitResolver::class)->resolve('cup')->isAmbiguous();   // true

\Illuminate\Support\Facades\DB::rollBack();
```

## 8. Znane ograniczenia

- Katalog zaimportowany z USDA nie ma gęstości ani przeliczników produktowych.
  Gęstość dodaje administrator w panelu. Edycja przeliczników i import mas
  porcji to osobne zadanie.
- Gęstość nie ma pola na pochodzenie, więc `factors` pokazuje, że jej użyto,
  ale nie skąd pochodzi.
- Systemy miar ograniczają się do jednostek z sekcji 2 (bez np. pint, quart,
  łyżki australijskiej).
- `UnitSeeder` nie usuwa aliasów zapisanych wcześniej przez
  `RecipesDataTestSeeder` (np. `szt.`, `łyżka`); resolver korzysta z postaci
  znormalizowanych, które seeder dodaje obok.
- Skalowanie nie ma górnego limitu liczby porcji. Endpoint przyjmujący ją od
  klienta powinien ustalić własny.
