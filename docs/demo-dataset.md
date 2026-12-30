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
- Działa wyłącznie w środowiskach `local` i `testing`. Dodatkowo odrzuca
  nadpisanie środowiska opcją CLI `--env` (np. `--env=local` przy
  `APP_ENV=production`) oraz weryfikuje spójnie `app()->environment()`,
  `config('app.env')` i zmienną procesową `APP_ENV`, aby uniemożliwić
  przypadkowe uruchomienie przeciwko bazie `staging` lub `production`.
- Wymaga hasła dla kont demonstracyjnych przekazanego przez zmienną
  środowiskową `DEMO_SEED_PASSWORD` (odczytywaną przez
  `config('recipes.demo.seed_password')`). Żadne hasło nie jest przechowywane
  w repozytorium.
- Nie usuwa istniejących danych, nie wymaga `migrate:fresh` ani wcześniejszego
  importu TheMealDB czy pełnego importu USDA. Przed zapisem uruchamia
  idempotentne słowniki bazowe (`UnitSeeder`, `RecipeCategorySeeder`,
  `DietaryPropertySeeder`).

### Uruchomienie w Docker Compose

Podobnie jak w przypadku `DevelopmentUserSeeder`, `docker-compose.yaml` nie
przekazuje zmiennej `DEMO_SEED_PASSWORD` do kontenera `backend` — hasło należy
przekazać jawnie podczas wywołania polecenia `docker compose exec`:

```powershell
$env:DEMO_SEED_PASSWORD = Read-Host "Hasło kont demonstracyjnych"
docker compose exec -e DEMO_SEED_PASSWORD backend php artisan db:seed --class=DemoRecipeSeeder
Remove-Item Env:DEMO_SEED_PASSWORD
```

Jednolinijkowo (np. w lokalnym skrypcie):

```powershell
docker compose exec -e DEMO_SEED_PASSWORD="<twoje-lokalne-haslo>" backend php artisan db:seed --class=DemoRecipeSeeder
```

---

## 2. Konta demonstracyjne i izolacja danych

Seeder tworzy (jeśli nie istnieją) wyłącznie dwa zwykłe konta użytkowników
(`role = user`, nigdy `admin`) wraz z profilami żywieniowymi.

- Jeśli pod adresem `demo.anna@mealmind.local` lub `demo.marek@mealmind.local`
  istnieje już konto administratora albo inne istniejące konto niebędące kontem
  demonstracyjnym (nie posiada przepisów tego zbioru i nie zgadza się z nazwą
  oraz hasłem demonstracyjnym), seeder **przerywa pracę atomowo przed zapisem**
  i nie przypisuje przepisów do cudzego konta.
- Każde konto posiada **2 własne przepisy prywatne** (łącznie 4), niewidoczne
  w publicznym katalogu ani dla drugiego użytkownika (HTTP `404` zgodnie
  z kontraktem bezpieczeństwa).

| Konto | E-mail | Profil żywieniowy | Przeznaczenie w testach #49 |
| --- | --- | --- | --- |
| Anna Demo | `demo.anna@mealmind.local` | Dieta `vegetarian`, cel `maintain` (2000 kcal) | Zgodność (`compatible`) z daniami wegańskimi i wegetariańskimi, niezgodność (`incompatible`) z mięsem i rybami, status `unknown` dla dań z niepewną podpuszczką/pieczywem komercyjnym |
| Marek Demo | `demo.marek@mealmind.local` | Dieta `pescatarian`, alergia `gluten`, ograniczenie `pork`, cel `gain_muscle` (2600 kcal) | Niezgodność (`incompatible`) z mięsem (w tym wieprzowiną) oraz produktami z potwierdzonym glutenem (chleb, makaron, mąka, sos sojowy); uczciwe `unknown` dla produktów bez potwierdzonej deklaracji braku glutenu |

---

## 3. Produkty katalogowe i pochodzenie danych USDA

Zbiór wykorzystuje **60 produktów** zdefiniowanych w
`backend/database/seeders/Data/DemoIngredientsData.php`:

- **59 produktów z autentycznymi danymi USDA FoodData Central SR Legacy (`sr_legacy_2018-04`, licencja CC0 1.0):**
  - każdy produkt posiada rzeczywisty `fdc_id` (`ingredient_sources.source = 'usda_fdc'`, `external_id`), oryginalną nazwę `source_name` oraz wartości odżywcze na 100 g pochodzące z oficjalnego wydania `sr_legacy_2018-04`;
  - produkty są dopasowywane wyłącznie po parze `(source = 'usda_fdc', external_id)` — seeder współpracuje z komendą `php artisan ingredients:import-usda` w dowolnej kolejności bez tworzenia duplikatów, bez nadpisywania istniejących danych żywieniowych (w tym ręcznych) i bez reaktywacji zdezaktywowanych produktów;
  - przed utworzeniem nowych (jeszcze nieistniejących) przepisów seeder blokuje wymagane istniejące wiersze `ingredients` w kolejności rosnącego ID (`FOR NO KEY UPDATE`) i utrzymuje blokady aż do zakończenia transakcji po zapisie `recipe_ingredients`; jeśli którykolwiek produkt jest lub właśnie został zdezaktywowany (`is_active = false`), seeder **przerywa pracę atomowo** bez reaktywacji i bez zapisu nowych przepisów;
  - polskie nazwy wyszukiwania dodawane są jako aliasy (`ingredient_aliases`), a brakujące gęstości (`density_g_per_ml`) i przeliczniki sztuk (`ingredient_unit_conversions`) uzupełniane są wyłącznie wtedy, gdy wynikają bezpośrednio z `food_portion.csv` USDA SR Legacy i dany produkt jeszcze ich nie posiada (np. `Jogurt grecki naturalny 0%` o `fdc_id = 170894` ma wyłącznie porcję `1 container = 170 g`, dlatego jego `density_g_per_ml` pozostaje `NULL`).
- **1 produkt demonstracyjny spoza USDA dla realistycznych przypadków niekompletnych:**
  - `Mieszanka ziół śródziemnomorskich domowa` (`homemade_herb_blend`) — celowo bez rekordu żywieniowego, bez gęstości i bez ocen dietetycznych (status `unknown` w #49 oraz `partial`/`unavailable` w #48);
  - produkt identyfikowany jest trwale przez parę `(source = 'mealmind_demo', external_id = 'mealmind_demo_v1:homemade_herb_blend')` w `ingredient_sources` — nie dopasowuje się do cudzych istniejących produktów ręcznych o tej samej nazwie, nie modyfikuje ich i zachowuje idempotencję także wtedy, gdy użytkownik usunie ten składnik ze wszystkich powiązanych przepisów lub zmieni jego nazwę.

---

## 4. Przegląd klasyfikacji dietetycznej (`#dietary-review-v1`) {#dietary-review-v1}

Wszystkie oceny zapisywane przez `DemoRecipeSeeder` przechodzą przez
`IngredientDietaryPropertyWriter` ze źródłem
`docs/demo-dataset.md#dietary-review-v1` i stosują zasadę **braku
niepotwierdzonych deklaracji we wspólnym katalogu**:

1. **Brak domyślnych `absent` dla alergenów i nietolerancji:** z samej nazwy
   generycznego produktu USDA SR Legacy nie da się potwierdzić braku
   zanieczyszczeń krzyżowych (np. mleka, jaj, orzechów czy glutenu), dlatego
   alergeny i nietolerancje nie są oznaczane jako `absent` — pozostają
   nieocenione (`unknown`).
2. **Brak spekulatywnego `may_contain`:** nie zapisujemy `may_contain` (np.
   dla płatków owsianych) bez konkretnej etykiety produktu.
3. **Wyłącznie fakty wynikające wprost z tożsamości produktu USDA:**
   - **Jednoskładnikowe produkty roślinne** (warzywa, owoce, nasiona, ziarna,
     oleje, przyprawy, woda, sól, napój sojowy, tofu, sos sojowy z soi i
     pszenicy): `diet:vegan = present`, `restriction:pork = absent`,
     `restriction:beef = absent` oraz wyłącznie jawnie obecne alergeny
     wynikające ze składu (`soy`, `tree_nuts`, `peanuts`, `sesame`, `celery`,
     `gluten`).
   - **Produkty odzwierzęce bez niepewnej podpuszczki** (jaja, mleko, śmietanka,
     jogurt naturalny, masło, miód): `diet:vegan = absent`,
     `diet:vegetarian = present`, `restriction:pork = absent`,
     `restriction:beef = absent` oraz potwierdzone alergeny/nietolerancje
     (`eggs`, `milk`, a `lactose = present` dla płynnego mleka, śmietanki i
     jogurtu).
   - **Sery** (parmezan, feta, twarożek): USDA SR Legacy nie rozstrzyga rodzaju
     podpuszczki ani bezlaktozowości parmezanu — zapisujemy wyłącznie
     `diet:vegan = absent`, `restriction:pork = absent`,
     `restriction:beef = absent`, `allergen:milk = present` (oraz
     `intolerance:lactose = present` dla świeżego twarożku i fety). Statusy
     `vegetarian`/`pescatarian` pozostają uczciwie `unknown`.
   - **Komercyjne produkty zbożowe złożone** (`Bread, whole-wheat, commercially
     prepared` `172688` i `Pasta, dry, unenriched` `168927`): generyczny opis
     nie wyklucza dodatku jaj lub mleka — zapisujemy wyłącznie potwierdzone
     `allergen:gluten = present` i `intolerance:gluten = present`.
   - **Ryby** (łosoś, tuńczyk): `diet:vegan = absent`, `diet:vegetarian = absent`,
     `diet:pescatarian = present`, `allergen:fish = present`,
     `restriction:pork = absent`, `restriction:beef = absent`.
   - **Mięso i drób** (kurczak, wołowina, schab wieprzowy): `diet:vegan = absent`,
     `diet:vegetarian = absent`, `diet:pescatarian = absent`, a dla wołowiny
     i wieprzowiny odpowiednio `restriction:beef = present` i
     `restriction:pork = present`.
4. **Ochrona istniejących ocen:** w przypadku konfliktu z wcześniej
   udokumentowaną oceną (`DietaryClassificationConflict`) seeder zachowuje
   istniejącą ocenę z ostrzeżeniem i nie przerywa ani nie blokuje kolejnych
   uruchomień.

---

## 5. Zakres 24 przepisów demonstracyjnych

Wszystkie przepisy tworzone są jako ręczne przepisy użytkowników
(`owner_type = user`, `source = manual`, `external_id = NULL`,
`source_recipe_id = NULL`). Obejmują wszystkie **8 kategorii bazowych**, czasy
przygotowania od **5 do 75 minut**, porcje od **1 do 6** oraz wszystkie trzy
grupy jednostek (`mass`, `volume`, `count`).

| # | Klucz (`demo_key`) | Tytuł | Kategoria | Widoczność | Czas / porcje | Zdjęcie | Żywienie (#48) | Klasyfikacja dietetyczna (#49) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | `owsianka-banan-orzechy` | Owsianka z bananem i orzechami włoskimi | Śniadania | `public` | 12 min / 2 | Tak | `complete` | `vegan`; `soy`, `tree_nuts` |
| 2 | `szakszuka-pomidorowa` | Szakszuka pomidorowa z czosnkiem | Śniadania | `public` | 20 min / 2 | Tak | `complete` | `vegetarian`; `eggs` |
| 3 | `tosty-awokado-losos` | Tosty pełnoziarniste z awokado i wędzonym łososiem | Śniadania | `public` | 10 min / 2 | Tak | `complete` | `diet:pescatarian = unknown` (chleb komercyjny); `gluten`, `fish` |
| 4 | `jajecznica-maslo-szczypiorek` | Jajecznica na maśle ze szczypiorkiem | Śniadania | `public` | 8 min / 1 | Nie | `complete` | `vegetarian`; `eggs`, `milk` |
| 5 | `curry-ciecierzyca-szpinak` | Curry z ciecierzycy i szpinaku na mleczku kokosowym | Obiady | `public` | 30 min / 4 | Tak | `complete` | `vegan` |
| 6 | `losos-pieczony-brokuly-ryz` | Łosoś pieczony z brokułami i ryżem | Obiady | `public` | 35 min / 2 | Tak | `complete` | `pescatarian`; `fish` |
| 7 | `makaron-kurczak-suszone-pomidory` | Makaron z kurczakiem i suszonymi pomidorami w sosie śmietanowym | Obiady | `public` | 25 min / 4 | Tak | `complete` | mięsne (drób); `gluten`, `milk`, `lactose` |
| 8 | `gulasz-wolowy-warzywa` | Gulasz wołowy z marchewką i ziemniakami | Obiady | `public` | 75 min / 6 | Tak | `complete` | mięsne (`restriction:beef`) |
| 9 | `schab-duszony-jablka` | Schab duszony z jabłkami i cebulą | Obiady | `public` | 50 min / 4 | Nie | `complete` | mięsne (`restriction:pork`) |
| 10 | `tofu-teriyaki-sezam-ryz` | Tofu marynowane w sosie sojowym z sezamem i ryżem | Obiady | `public` | 25 min / 2 | Tak | `complete` | `vegan`; `soy`, `gluten`, `sesame` |
| 11 | `kasza-gryczana-pieczarki` | Kasza gryczana z duszonymi pieczarkami i cebulą | Kolacje | `public` | 25 min / 2 | Nie | `partial` | `vegan`; sól w `pinch` (brak przelicznika masy) |
| 12 | `twarozek-szczypiorek-chleb` | Twarożek ze szczypiorkiem na pełnoziarnistym pieczywie | Kolacje | `public` | 10 min / 2 | Tak | `complete` | `diet:vegetarian = unknown` (ser + chleb komercyjny); `milk`, `lactose`, `gluten` |
| 13 | `placki-twarogowe-jablko` | Placki twarogowe z tartym jabłkiem | Kolacje | `public` | 20 min / 3 | Nie | `complete` | `diet:vegetarian = unknown` (ser); `milk`, `lactose`, `eggs`, `gluten` |
| 14 | `krem-pomidorowy-bulion` | Zupa krem z pomidorów z selerem naciowym | Zupy | `public` | 35 min / 4 | Tak | `complete` | `vegan`; `celery` (USDA `169988`) |
| 15 | `zupa-czerwona-soczewica-imbir` | Rozgrzewająca zupa z czerwonej soczewicy i imbiru | Zupy | `public` | 30 min / 4 | Tak | `complete` | `vegan` |
| 16 | `salatka-grecka-feta-oliwki` | Sałatka grecka z serem feta i oliwkami | Sałatki | `public` | 15 min / 2 | Tak | `complete` | `diet:vegetarian = unknown` (feta); `milk`, `lactose` |
| 17 | `salatka-tunczyk-kukurydza-jajko` | Sałatka z tuńczykiem, kukurydzą i jajkiem | Sałatki | `public` | 15 min / 2 | Tak | `complete` | `pescatarian`; `fish`, `eggs` |
| 18 | `hummus-klasyczny-tahini` | Hummus klasyczny z tahini i oliwą | Przekąski | `public` | 10 min / 4 | Tak | `complete` | `vegan`; `sesame` |
| 19 | `pudding-chia-borowki` | Pudding chia na napoju sojowym z borówkami | Desery | `public` | 10 min / 2 | Tak | `complete` | `vegan`; `soy` |
| 20 | `koktajl-banan-borowki-jogurt` | Koktajl bananowo-borówkowy na jogurcie greckim | Napoje | `public` | 5 min / 2 | Tak | `complete` | `vegetarian`; `milk`, `lactose` |
| 21 | `kulki-daktylowe-maslo-orzechowe` | Kulki energetyczne z daktyli i masła orzechowego | Przekąski | `private` (Anna) | 15 min / 4 | Nie | `complete` | `vegan`; `peanuts` |
| 22 | `pieczone-jablka-cynamon-miod` | Pieczone jabłka z cynamonem, orzechami i miodem | Desery | `private` (Anna) | 35 min / 2 | Nie | `complete` | `vegetarian`; `tree_nuts` |
| 23 | `papryka-faszerowana-ziola-domowe` | Papryka pieczona z ryżem i domową mieszanką ziół | Obiady | `private` (Marek) | 45 min / 2 | Nie | `partial` | `unknown` (domowa mieszanka ziół) |
| 24 | `domowa-mieszanka-przypraw-korzenna` | Domowa mieszanka przypraw ziołowo-korzennych | Przekąski | `private` (Marek) | 5 min / 4 | Nie | `unavailable` | `unknown` (brak danych żywieniowych i przeliczników) |

Podsumowanie katalogu publicznego (20 przepisów = 2 pełne strony paginacji po 12 i 8 pozycji):

- `diet=vegan`: 8 przepisów,
- `diet=vegetarian`: 11 przepisów,
- `diet=pescatarian`: 13 przepisów,
- dania mięsne: 3 przepisy (drób, wołowina, wieprzowina),
- dania ze statusem `unknown` dla diety (komercyjne pieczywo / sery podpuszczkowe): 4 przepisy.

---

## 6. Zdjęcia demonstracyjne i pochodzenie zasobów

- **16 przepisów publicznych** posiada lokalne zdjęcia w katalogu
  `backend/database/seeders/assets/demo-recipes/` w jednolitym formacie
  **800×600 WebP** (ok. 53–101 KB sztuka, ok. 1,24 MB łącznie).
- **8 przepisów** (4 publiczne i 4 prywatne) celowo nie posiada zdjęcia, aby
  weryfikować poprawne wyświetlanie stanu zastępczego w kartach i szczegółach
  przepisu.
- Podczas seedowania każdy plik przechodzi walidację `RecipeImageInspector`
  i jest kopiowany pod nową unikalną nazwą UUID na skonfigurowany prywatny dysk
  `recipe_images` (z zapisem metadanych w `recipe_images`, w tym `license` i
  `attribution`). W razie błędu zapisu strumienia lub wycofania transakcji
  niedokończone oraz wcześniej zapisane w tym przebiegu pliki są natychmiast
  usuwane.
- **Pochodzenie i prawa:** wszystkie 16 grafik zostało wygenerowanych przez AI
  specjalnie na potrzeby zbioru demonstracyjnego projektu MealMind jako lekkie
  materiały projektowe z prawem dystrybucji w repozytorium.

---

## 7. Atomowość, współbieżność i idempotencja

- Cały przebieg `DemoRecipeSeeder` wykonuje się w jednej transakcji bazodanowej
  serializowanej przez PostgreSQL `pg_advisory_xact_lock`, co zapobiega
  duplikowaniu przepisów i plików zdjęć przy równoległych uruchomieniach oraz
  gwarantuje brak częściowych zapisów w razie błędu.
- Każdy przepis demonstracyjny jest identyfikowany przez obiekt JSON w kolumnie
  `recipes.source_metadata`:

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

## 8. Weryfikacja automatyczna

```powershell
docker compose exec backend php artisan test --filter=DemoRecipeSeederTest
docker compose exec backend php vendor/bin/pint --test
```
