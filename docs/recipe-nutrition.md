# Wartości odżywcze przepisów (#48)

## Obliczenia i aktualność

`RecipeNutritionCalculator` przyjmuje identyfikator przepisu oraz opcjonalną docelową liczbę porcji.
Przy każdym wywołaniu odczytuje skład przepisu, bazową liczbę porcji, dane katalogowe i przeliczniki.
Wyniki są wyznaczane na żądanie, bez zapisu agregatów ani cache.
Odczyt odbywa się w jednym zapytaniu PostgreSQL, więc wszystkie dane pochodzą
z tego samego obrazu bazy również przy izolacji `READ COMMITTED`. Polityka
`RecipePolicy::view()` sprawdza widoczność przepisu z tego samego odczytu,
na którym opierają się obliczenia.

Dla każdej pozycji `RecipeQuantity::of()` odczytuje dodatnią ilość źródłową,
a `UnitConversionService::convert()` wyznacza jej masę w jednostce bazowej
masy odczytanej razem z przepisem, korzystając z aktualnego słownika
jednostek, gęstości lub przeliczników przypisanych do produktu. Odczyt używa
dokładnego wyniku `ConversionResult::exact`. Para `normalized_*` służy do
normalizacji w obrębie grupy jednostek przy zapisie przepisu. Szczegóły
i ograniczenia zakresu konwersji opisuje [kontrakt #46](unit-conversion.md).

Każda znana wartość ma wkład `wartość na 100 g × masa w gramach / 100`.
Energia w kcal pochodzi z pola `energy_kcal` katalogu. Makroskładniki są
wyrażane w gramach. Dokładne sumy dla przepisu są mnożone przez współczynniki
`1 / base_servings` i `target_servings / base_servings` uzyskane przez
`RecipeScaler::factor()`. Wszystkie obliczenia są wykonywane na `BigRational`.
API zwraca tekst dziesiętny z czterema miejscami po przecinku, zaokrąglony
`HalfUp` po agregacji i skalowaniu. Obliczone wartości są oszacowaniem
na podstawie ilości składników i danych katalogowych przed obróbką.

Przykład. Produkt o gęstości 0,8 g/ml i zawartości 12 g białka na 100 g
dostarcza 24 g białka przy użyciu 250 ml. Jeśli pozostałe składniki dostarczają
razem 6 g białka, przepis na cztery porcje ma `"30.0000"` g białka łącznie,
`"7.5000"` g w jednej porcji i `"45.0000"` g w sześciu porcjach.

## Kontrakt API

`GET /api/recipes/{recipe}/nutrition?servings=6` używa opcjonalnego uwierzytelnienia
Bearer JWT (`AuthenticateJwtOptional`) oraz tej samej polityki odczytu co `/scaled`.
Przepisy publiczne (w tym systemowe) są dostępne także bez tokenu, natomiast przepis
prywatny wymaga uwierzytelnionego właściciela. Cudzy prywatny przepis zwraca `404`
również gościowi i administratorowi. Przesłanie niepoprawnego tokenu Bearer zawsze
zwraca `401`. Niepoprawne `servings` lub nieznane parametry zwracają `422 validation_failed`.

`servings` jest opcjonalną liczbą całkowitą z zakresu 1–100. Domyślna
wartość to bazowa liczba porcji. Przy nieznanej bazowej liczbie porcji
`base_servings` i `target_servings` mają wartość `null`, a wyniki porcjowane
są niedostępne. Wartości dla całego przepisu pozostają dostępne według składu.

Odpowiedź `200` z nagłówkiem `Cache-Control: no-store` zawiera identyfikator
przepisu, obie liczby porcji, sekcje `total`, `per_serving` i
`for_target_servings`, ogólny `status` oraz listę `issues` w obiekcie `data`.
Każda sekcja ma własny `status` i cztery pola `energy_kcal`, `protein_g`,
`carbohydrates_g` i `fat_g`. Każde z tych pól zawiera `value` i `status`.

- `complete` oznacza wkład wszystkich składników dla danej wartości.
- `partial` oznacza sumę wkładów tych składników, dla których można wyznaczyć
  daną wartość. Przykładowo brak białka dla jednego produktu daje status
  częściowy z sumą znanych wkładów, podczas gdy energia może być kompletna.
- `unavailable` oznacza brak podstaw do wyznaczenia wartości i zwraca
  `value: null`. Znane zero jest wynikiem z wartością `"0.0000"`.

Sekcja jest kompletna, gdy wszystkie cztery wartości są kompletne.
Przepis jest kompletny, gdy kompletne są wszystkie sekcje. Sekcja lub
przepis ma status `unavailable`, gdy nie ma żadnej obliczonej wartości.
Pozostałe kombinacje dają `partial`. Pusty przepis ma status `unavailable`.

Każdy wpis `issues` zawiera `code`, `recipe_ingredient_id`, `nutrients`
i `scopes`. Identyfikator składnika ma wartość `null` dla przyczyn
dotyczących przepisu. `nutrients` wskazuje pola, a `scopes` sekcje, których
dotyczy dany brak.

| Kod | Przyczyna |
| --- | --- |
| `no_ingredients` | Przepis nie ma składników. |
| `missing_servings` | Nieznana bazowa liczba porcji. Dotyczy tylko sekcji porcjowanych. |
| `missing_ingredient` | Składnik opisowy nie ma produktu katalogowego. |
| `missing_nutrition` | Produkt nie ma rekordu wartości odżywczych. |
| `missing_nutrient` | Rekord produktu ma puste wskazane pola. |
| `missing_quantity`, `missing_unit`, `missing_density`, `missing_unit_conversion`, `result_out_of_range` | Kody z #46 opisujące nieudaną konwersję do gramów. |

Nieaktywny produkt może wnieść pełny wkład, jeśli jego wartości i wymagane
przeliczniki są dostępne. Szczegółowy kontrakt jest dostępny w
[OpenAPI](openapi.md).
