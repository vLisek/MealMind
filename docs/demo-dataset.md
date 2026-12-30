# Zbiór przepisów demonstracyjnych (#51)

Dokument opisuje ręcznie opracowany, powtarzalny zbiór danych demonstracyjnych
dla kamienia milowego **M03 — Recipes & Data** (`DemoRecipeSeeder`). Zbiór
zapewnia gotowe dane do ręcznej weryfikacji i demonstracji książki kucharskiej
(#47), skalowania porcji (#46), obliczeń żywieniowych (#48), klasyfikacji
dietetycznej oraz zgodności z profilem (#49), a także publicznego katalogu
przepisów (#50) — bez zmian w schemacie bazy i kontraktach API.

Model danych: [recipes-data-model.md](recipes-data-model.md). Katalog produktów:
[ingredient-catalog.md](ingredient-catalog.md). Jednostki:
[unit-conversion.md](unit-conversion.md).

---

## 1. Separacja, środowisko i uruchamianie

- Seeder `Database\Seeders\DemoRecipeSeeder` jest uruchamiany **wyłącznie jawnie**
  i nie jest wywoływany z `DatabaseSeeder`. Pozostaje niezależny od
  `DevelopmentUserSeeder` oraz syntetycznego `RecipesDataTestSeeder`.
- Działa wyłącznie w środowiskach `local` i `testing` — próba uruchomienia w
  innym środowisku (np. `staging`, `production`) kończy się wyjątkiem przed
  jakimkolwiek zapisem.
- Wymaga hasła dla kont demonstracyjnych przekazanego przez zmienną
  środowiskową `DEMO_SEED_PASSWORD` (odczytywaną przez
  `config('recipes.demo.seed_password')`). Żadne hasło nie jest przechowywane
  w repozytorium.
- Nie usuwa istniejących danych, nie wymaga `migrate:fresh` ani wcześniejszego
  importu TheMealDB czy pełnego importu USDA. Przed zapisem uruchamia
  idempotentne słowniki bazowe (`UnitSeeder`, `RecipeCategorySeeder`,
  `DietaryPropertySeeder`).

### Uruchomienie w Docker Compose

```powershell
docker compose exec -e DEMO_SEED_PASSWORD="<twoje-lokalne-haslo>" backend php artisan db:seed --class=DemoRecipeSeeder
```

Można też jednorazowo dopisać `DEMO_SEED_PASSWORD=...` w lokalnym pliku `.env`
(poza repozytorium) i uruchamiać krótsze polecenie:

```powershell
docker compose exec backend php artisan db:seed --class=DemoRecipeSeeder
```

---

## 2. Konta demonstracyjne i izolacja danych

Seeder tworzy (jeśli nie istnieją) wyłącznie dwa zwykłe konta użytkowników
(`role = user`, nigdy `admin`) wraz z profilami żywieniowymi. Istniejące konta
o tych samych adresach e-mail nie są modyfikowane ani awansowane.

| Konto | E-mail | Profil żywieniowy | Przeznaczenie w testach #49 |
| --- | --- | --- | --- |
| Anna Demo | `demo.anna@mealmind.local` | Dieta `vegetarian`, alergia `peanuts`, nietolerancja `lactose`, cel `maintain` (2000 kcal) | Zgodność z daniami roślinnymi i bezlaktozowymi; niezgodność z nabiałem, mięsem, rybami oraz orzeszkami ziemnymi |
| Marek Demo | `demo.marek@mealmind.local` | Dieta `pescatarian`, alergia `gluten`, ograniczenie `pork`, cel `gain_muscle` (2600 kcal) | Zgodność z daniami rybnymi i bezglutenowymi; niezgodność z mięsem, pieczywem/makaronem oraz przypadkiem `may_contain` dla płatków owsianych |

Każde konto posiada **2 własne przepisy prywatne** (łącznie 4), niewidoczne
w publicznym katalogu ani dla drugiego użytkownika (HTTP `404` zgodnie
z kontraktem bezpieczeństwa).

---

## 3. Produkty katalogowe, dane USDA i klasyfikacja dietetyczna

Zbiór wykorzystuje **60 produktów** zdefiniowanych w
`backend/database/seeders/Data/DemoIngredientsData.php`:

- **58 produktów z autentycznymi danymi USDA FoodData Central SR Legacy (`sr_legacy_2018-04`, licencja CC0 1.0):**
  - każdy produkt posiada rzeczywisty `fdc_id` (`ingredient_sources.source = 'usda_fdc'`, `external_id`), oryginalną nazwę `source_name` oraz wartości odżywcze na 100 g pochodzące z oficjalnego wydania `sr_legacy_2018-04`;
  - produkty są dopasowywane wyłącznie po parze `(source = 'usda_fdc', external_id)` — seeder współpracuje z komendą `php artisan ingredients:import-usda` w dowolnej kolejności bez tworzenia duplikatów, bez nadpisywania istniejących danych żywieniowych (w tym ręcznych) i bez reaktywacji zdezaktywowanych produktów;
  - polskie nazwy wyszukiwania dodawane są jako aliasy (`ingredient_aliases`), a brakujące gęstości (`density_g_per_ml`) i przeliczniki sztuk (`ingredient_unit_conversions`) uzupełniane są wyłącznie wtedy, gdy dany produkt jeszcze ich nie ma (na podstawie `food_portion.csv` z USDA SR Legacy).
- **2 produkty ręczne dla realistycznych przypadków niekompletnych:**
  - `Bulion warzywny domowy z selerem` — częściowy rekord żywieniowy (`energy_kcal` i `protein_g` podane, `carbohydrates_g` oraz `fat_g` równe `NULL`) oraz alergen `celery`;
  - `Mieszanka ziół śródziemnomorskich domowa` — celowo bez rekordu żywieniowego i bez przypisań dietetycznych (status `unknown` w #49 oraz `partial`/`unavailable` w #48).
- **Klasyfikacja dietetyczna (#49):**
  - wszystkie oceny dietetyczne zapisywane są wyłącznie przez `IngredientDietaryPropertyWriter` z jawnym identyfikatorem źródła `review:mealmind-demo-v1` (niezależnie od USDA i tagów);
  - płatki owsiane posiadają udokumentowany status `may_contain` dla alergenu i nietolerancji glutenu, co pozwala zweryfikować ostrzeżenia i niezgodność przy profilu z alergią na gluten.

---

## 4. Zakres 24 przepisów demonstracyjnych

Wszystkie przepisy tworzone są jako ręczne przepisy użytkowników
(`owner_type = user`, `source = manual`, `external_id = NULL`,
`source_recipe_id = NULL`). Obejmują wszystkie **8 kategorii bazowych**, czasy
przygotowania od **5 do 75 minut**, porcje od **1 do 6** oraz wszystkie trzy
grupy jednostek (`mass`, `volume`, `count`).

| # | Klucz (`demo_key`) | Tytuł | Kategoria | Widoczność | Czas / porcje | Zdjęcie | Żywienie (#48) | Profil dietetyczny (#49) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | `owsianka-banan-orzechy` | Owsianka z bananem i orzechami włoskimi | Śniadania | `public` | 12 min / 2 | Tak | `complete` | `vegan`; `soy`, `tree_nuts`, `gluten: may_contain` |
| 2 | `szakszuka-pomidorowa` | Szakszuka pomidorowa z czosnkiem | Śniadania | `public` | 20 min / 2 | Tak | `complete` | `vegetarian`; `eggs` |
| 3 | `tosty-awokado-losos` | Tosty pełnoziarniste z awokado i wędzonym łososiem | Śniadania | `public` | 10 min / 2 | Tak | `complete` | `pescatarian`; `gluten`, `fish` |
| 4 | `jajecznica-maslo-szczypiorek` | Jajecznica na maśle ze szczypiorkiem | Śniadania | `public` | 8 min / 1 | Nie | `complete` | `vegetarian`; `eggs`, `milk`, `lactose`, `gluten` |
| 5 | `curry-ciecierzyca-szpinak` | Curry z ciecierzycy i szpinaku na mleczku kokosowym | Obiady | `public` | 30 min / 4 | Tak | `complete` | `vegan`; bez głównych alergenów |
| 6 | `losos-pieczony-brokuly-ryz` | Łosoś pieczony z brokułami i ryżem | Obiady | `public` | 35 min / 2 | Tak | `complete` | `pescatarian`; `fish` |
| 7 | `makaron-kurczak-suszone-pomidory` | Makaron z kurczakiem i suszonymi pomidorami w sosie śmietanowym | Obiady | `public` | 25 min / 4 | Tak | `complete` | mięsne (drób); `gluten`, `milk`, `lactose` |
| 8 | `gulasz-wolowy-warzywa` | Gulasz wołowy z marchewką i ziemniakami | Obiady | `public` | 75 min / 6 | Tak | `complete` | mięsne (`restriction:beef`) |
| 9 | `schab-duszony-jablka` | Schab duszony z jabłkami i cebulą | Obiady | `public` | 50 min / 4 | Nie | `complete` | mięsne (`restriction:pork`) |
| 10 | `tofu-teriyaki-sezam-ryz` | Tofu marynowane w sosie sojowym z sezamem i ryżem | Obiady | `public` | 25 min / 2 | Tak | `complete` | `vegan`; `soy`, `gluten`, `sesame` |
| 11 | `kasza-gryczana-pieczarki` | Kasza gryczana z duszonymi pieczarkami i cebulą | Kolacje | `public` | 25 min / 2 | Nie | `partial` | `vegan`; sól w `pinch` (brak przelicznika masy) |
| 12 | `twarozek-szczypiorek-chleb` | Twarożek ze szczypiorkiem na pełnoziarnistym pieczywie | Kolacje | `public` | 10 min / 2 | Tak | `complete` | `vegetarian`; `milk`, `lactose`, `gluten` |
| 13 | `placki-twarogowe-jablko` | Placki twarogowe z tartym jabłkiem | Kolacje | `public` | 20 min / 3 | Nie | `complete` | `vegetarian`; `milk`, `lactose`, `eggs`, `gluten` |
| 14 | `krem-pomidorowy-bulion` | Zupa krem z pomidorów na domowym bulionie | Zupy | `public` | 35 min / 4 | Tak | `partial` | `vegan`; `celery`, niepełny rekord bulionu |
| 15 | `zupa-czerwona-soczewica-imbir` | Rozgrzewająca zupa z czerwonej soczewicy i imbiru | Zupy | `public` | 30 min / 4 | Tak | `complete` | `vegan`; bez głównych alergenów |
| 16 | `salatka-grecka-feta-oliwki` | Sałatka grecka z serem feta i oliwkami | Sałatki | `public` | 15 min / 2 | Tak | `complete` | `vegetarian`; `milk`, `lactose` |
| 17 | `salatka-tunczyk-kukurydza-jajko` | Sałatka z tuńczykiem, kukurydzą i jajkiem | Sałatki | `public` | 15 min / 2 | Tak | `complete` | `pescatarian`; `fish`, `eggs` |
| 18 | `hummus-klasyczny-tahini` | Hummus klasyczny z tahini i oliwą | Przekąski | `public` | 10 min / 4 | Tak | `complete` | `vegan`; `sesame` |
| 19 | `pudding-chia-borowki` | Pudding chia na napoju sojowym z borówkami | Desery | `public` | 10 min / 2 | Tak | `complete` | `vegan`; `soy` |
| 20 | `koktajl-banan-borowki-jogurt` | Koktajl bananowo-borówkowy na jogurcie greckim | Napoje | `public` | 5 min / 2 | Tak | `complete` | `vegetarian`; `milk`, `lactose` |
| 21 | `kulki-daktylowe-maslo-orzechowe` | Kulki energetyczne z daktyli i masła orzechowego | Przekąski | `private` (Anna) | 15 min / 4 | Nie | `complete` | `vegan`; `peanuts`, `gluten: may_contain` |
| 22 | `pieczone-jablka-cynamon-miod` | Pieczone jabłka z cynamonem, orzechami i miodem | Desery | `private` (Anna) | 35 min / 2 | Nie | `complete` | `vegetarian`; `tree_nuts` |
| 23 | `papryka-faszerowana-ziola-domowe` | Papryka pieczona z ryżem i domową mieszanką ziół | Obiady | `private` (Marek) | 45 min / 2 | Nie | `partial` | `unknown` (domowa mieszanka ziół) |
| 24 | `domowa-mieszanka-przypraw-korzenna` | Domowa mieszanka przypraw ziołowo-korzennych | Przekąski | `private` (Marek) | 5 min / 4 | Nie | `unavailable` | `unknown` (brak danych żywieniowych i przeliczników) |

Podsumowanie katalogu publicznego (20 przepisów = 2 pełne strony paginacji po 12 i 8 pozycji):

- `diet=vegan`: 8 przepisów,
- `diet=vegetarian`: 14 przepisów,
- `diet=pescatarian`: 17 przepisów,
- dania mięsne: 3 przepisy (drób, wołowina, wieprzowina).

---

## 5. Zdjęcia demonstracyjne i pochodzenie zasobów

- **16 przepisów publicznych** posiada lokalne zdjęcia w katalogu
  `backend/database/seeders/assets/demo-recipes/` w jednolitym formacie
  **800×600 WebP** (ok. 53–101 KB sztuka, ok. 1,24 MB łącznie).
- **8 przepisów** (4 publiczne i 4 prywatne) celowo nie posiada zdjęcia, aby
  weryfikować poprawne wyświetlanie stanu zastępczego w kartach i szczegółach
  przepisu.
- Podczas seedowania każdy plik przechodzi walidację `RecipeImageInspector`
  i jest kopiowany pod nową unikalną nazwą UUID na skonfigurowany prywatny dysk
  `recipe_images` (z zapisem metadanych w `recipe_images`, w tym `license` i
  `attribution`). Aplikacja nie pobiera zdjęć z zewnętrznych adresów URL.
- **Pochodzenie i prawa:** wszystkie 16 grafik zostało wygenerowanych przez AI
  specjalnie na potrzeby zbioru demonstracyjnego projektu MealMind jako lekkie
  materiały projektowe z prawem dystrybucji w repozytorium (bez zależności od
  zewnętrznych licencji zdjęć stockowych).

---

## 6. Idempotencja i ochrona edycji użytkownika

Każdy przepis demonstracyjny jest identyfikowany deterministycznie przez obiekt
JSON w kolumnie `recipes.source_metadata`:

```json
{
  "dataset": "mealmind_demo_v1",
  "demo_key": "owsianka-banan-orzechy"
}
```

Ponieważ operacje edycji w `RecipeService::update()` nie nadpisują pola
`source_metadata`, ponowne uruchomienie `DemoRecipeSeeder`:

- pomija istniejące przepisy o tym samym `(dataset, demo_key)`, dzięki czemu
  zmiany tytułu, opisu, składników, kroków, widoczności lub zdjęcia wprowadzone
  przez użytkownika pozostają nienaruszone;
- nie tworzy duplikatów kont, produktów, źródeł USDA, przeliczników, ocen
  dietetycznych ani plików zdjęć na dysku `recipe_images`.

---

## 7. Weryfikacja automatyczna

```powershell
docker compose exec backend php artisan test --filter=DemoRecipeSeederTest
docker compose exec backend php vendor/bin/pint --test
```
