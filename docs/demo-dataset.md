# ZbiĂłr przepisĂłw demonstracyjnych (#51)

Dokument opisuje rÄ™cznie opracowany, powtarzalny zbiĂłr danych demonstracyjnych
dla kamienia milowego **M03 â€” Recipes & Data** (`DemoRecipeSeeder`). ZbiĂłr
zapewnia gotowe dane do rÄ™cznej weryfikacji i demonstracji ksiÄ…ĹĽki kucharskiej
(#47), skalowania porcji (#46), obliczeĹ„ ĹĽywieniowych (#48), klasyfikacji
dietetycznej oraz zgodnoĹ›ci z profilem (#49), a takĹĽe publicznego katalogu
przepisĂłw (#50) â€” bez zmian w schemacie bazy i kontraktach API.

Model danych: [recipes-data-model.md](recipes-data-model.md). Katalog produktĂłw:
[ingredient-catalog.md](ingredient-catalog.md). Jednostki:
[unit-conversion.md](unit-conversion.md).

---

## 1. Separacja, Ĺ›rodowisko i uruchamianie

- Seeder `Database\Seeders\DemoRecipeSeeder` jest uruchamiany **wyĹ‚Ä…cznie jawnie**
  i nie jest wywoĹ‚ywany z `DatabaseSeeder`. Pozostaje niezaleĹĽny od
  `DevelopmentUserSeeder` oraz syntetycznego `RecipesDataTestSeeder`.
- DziaĹ‚a wyĹ‚Ä…cznie w Ĺ›rodowiskach `local` i `testing`. Dodatkowo odrzuca
  nadpisanie Ĺ›rodowiska opcjÄ… CLI `--env` (np. `--env=local` przy
  `APP_ENV=production`) oraz weryfikuje spĂłjnie `app()->environment()`,
  `config('app.env')` i zmiennÄ… procesowÄ… `APP_ENV`, aby uniemoĹĽliwiÄ‡
  przypadkowe uruchomienie przeciwko bazie `staging` lub `production`.
- Wymaga hasĹ‚a dla kont demonstracyjnych przekazanego przez zmiennÄ…
  Ĺ›rodowiskowÄ… `DEMO_SEED_PASSWORD` (odczytywanÄ… przez
  `config('recipes.demo.seed_password')`). Ĺ»adne hasĹ‚o nie jest przechowywane
  w repozytorium.
- Nie usuwa istniejÄ…cych danych, nie wymaga `migrate:fresh` ani wczeĹ›niejszego
  importu TheMealDB czy peĹ‚nego importu USDA. Przed zapisem uruchamia
  idempotentne sĹ‚owniki bazowe (`UnitSeeder`, `RecipeCategorySeeder`,
  `DietaryPropertySeeder`).

### Uruchomienie w Docker Compose

Podobnie jak w przypadku `DevelopmentUserSeeder`, `docker-compose.yaml` nie
przekazuje zmiennej `DEMO_SEED_PASSWORD` do kontenera `backend` â€” hasĹ‚o naleĹĽy
przekazaÄ‡ jawnie podczas wywoĹ‚ania polecenia `docker compose exec`:

```powershell
$env:DEMO_SEED_PASSWORD = Read-Host "HasĹ‚o kont demonstracyjnych"
docker compose exec -e DEMO_SEED_PASSWORD backend php artisan db:seed --class=DemoRecipeSeeder
Remove-Item Env:DEMO_SEED_PASSWORD
```

Jednolinijkowo (np. w lokalnym skrypcie):

```powershell
docker compose exec -e DEMO_SEED_PASSWORD="<twoje-lokalne-haslo>" backend php artisan db:seed --class=DemoRecipeSeeder
```

---

## 2. Konta demonstracyjne i izolacja danych

Seeder tworzy (jeĹ›li nie istniejÄ…) wyĹ‚Ä…cznie dwa zwykĹ‚e konta uĹĽytkownikĂłw
(`role = user`, nigdy `admin`) wraz z profilami ĹĽywieniowymi.

- JeĹ›li pod adresem `demo.anna@mealmind.local` lub `demo.marek@mealmind.local`
  istnieje juĹĽ konto administratora albo inne istniejÄ…ce konto niebÄ™dÄ…ce kontem
  demonstracyjnym (nie posiada przepisĂłw tego zbioru i nie zgadza siÄ™ z nazwÄ…
  oraz hasĹ‚em demonstracyjnym), seeder **przerywa pracÄ™ atomowo przed zapisem**
  i nie przypisuje przepisĂłw do cudzego konta.
- KaĹĽde konto posiada **2 wĹ‚asne przepisy prywatne** (Ĺ‚Ä…cznie 4), niewidoczne
  w publicznym katalogu ani dla drugiego uĹĽytkownika (HTTP `404` zgodnie
  z kontraktem bezpieczeĹ„stwa).

| Konto | E-mail | Profil ĹĽywieniowy | Przeznaczenie w testach #49 |
| --- | --- | --- | --- |
| Anna Demo | `demo.anna@mealmind.local` | Dieta `vegetarian`, cel `maintain` (2000 kcal) | ZgodnoĹ›Ä‡ (`compatible`) z daniami wegaĹ„skimi i wegetariaĹ„skimi, niezgodnoĹ›Ä‡ (`incompatible`) z miÄ™sem i rybami, status `unknown` dla daĹ„ z niepewnÄ… podpuszczkÄ…/pieczywem komercyjnym |
| Marek Demo | `demo.marek@mealmind.local` | Dieta `pescatarian`, alergia `gluten`, ograniczenie `pork`, cel `gain_muscle` (2600 kcal) | NiezgodnoĹ›Ä‡ (`incompatible`) z miÄ™sem (w tym wieprzowinÄ…) oraz produktami z potwierdzonym glutenem (chleb, makaron, mÄ…ka, sos sojowy); uczciwe `unknown` dla produktĂłw bez potwierdzonej deklaracji braku glutenu |

---

## 3. Produkty katalogowe i pochodzenie danych USDA

ZbiĂłr wykorzystuje **60 produktĂłw** zdefiniowanych w
`backend/database/seeders/Data/DemoIngredientsData.php`:

- **59 produktĂłw z autentycznymi danymi USDA FoodData Central SR Legacy (`sr_legacy_2018-04`, licencja CC0 1.0):**
  - kaĹĽdy produkt posiada rzeczywisty `fdc_id` (`ingredient_sources.source = 'usda_fdc'`, `external_id`), oryginalnÄ… nazwÄ™ `source_name` oraz wartoĹ›ci odĹĽywcze na 100 g pochodzÄ…ce z oficjalnego wydania `sr_legacy_2018-04`;
  - produkty sÄ… dopasowywane wyĹ‚Ä…cznie po parze `(source = 'usda_fdc', external_id)` â€” seeder wspĂłĹ‚pracuje z komendÄ… `php artisan ingredients:import-usda` w dowolnej kolejnoĹ›ci bez tworzenia duplikatĂłw, bez nadpisywania istniejÄ…cych danych ĹĽywieniowych (w tym rÄ™cznych) i bez reaktywacji zdezaktywowanych produktĂłw;
  - jeĹ›li istniejÄ…cy produkt USDA wymagany przez nowy (jeszcze nieutworzony) przepis demonstracyjny ma `is_active = false`, seeder **przerywa pracÄ™ atomowo** â€” nie reaktywuje produktu i nie zapisuje nowego przepisu z nieaktywnym skĹ‚adnikiem;
  - polskie nazwy wyszukiwania dodawane sÄ… jako aliasy (`ingredient_aliases`), a brakujÄ…ce gÄ™stoĹ›ci (`density_g_per_ml`) i przeliczniki sztuk (`ingredient_unit_conversions`) uzupeĹ‚niane sÄ… wyĹ‚Ä…cznie wtedy, gdy wynikajÄ… bezpoĹ›rednio z `food_portion.csv` USDA SR Legacy i dany produkt jeszcze ich nie posiada (np. `Jogurt grecki naturalny 0%` o `fdc_id = 170894` ma wyĹ‚Ä…cznie porcjÄ™ `1 container = 170 g`, dlatego jego `density_g_per_ml` pozostaje `NULL`).
- **1 produkt rÄ™czny dla realistycznych przypadkĂłw niekompletnych:**
  - `Mieszanka ziĂłĹ‚ Ĺ›rĂłdziemnomorskich domowa` (`homemade_herb_blend`) â€” celowo bez rekordu ĹĽywieniowego, bez gÄ™stoĹ›ci i bez ocen dietetycznych (status `unknown` w #49 oraz `partial`/`unavailable` w #48);
  - podczas seedowania produkt rÄ™czny **nigdy nie dopasowuje siÄ™ do cudzych istniejÄ…cych produktĂłw rÄ™cznych o tej samej nazwie** ani ich nie modyfikuje â€” przy ponownym uruchomieniu rozpoznawany jest wyĹ‚Ä…cznie rekord powiÄ…zany z przepisami zbioru `mealmind_demo_v1`.
  - przed utworzeniem nowych (jeszcze nieistniejÄ…cych) przepisĂłw seeder blokuje wymagane istniejÄ…ce wiersze `ingredients` w kolejnoĹ›ci rosnÄ…cego ID (`FOR NO KEY UPDATE`) i utrzymuje blokady aĹĽ do zakoĹ„czenia transakcji po zapisie `recipe_ingredients`; jeĹ›li ktĂłrykolwiek produkt jest lub wĹ‚aĹ›nie zostaĹ‚ zdezaktywowany (`is_active = false`), seeder **przerywa pracÄ™ atomowo** bez reaktywacji i bez zapisu nowych przepisĂłw;

- **1 produkt demonstracyjny spoza USDA dla realistycznych przypadkĂłw niekompletnych:**
  - `Mieszanka ziĂłĹ‚ Ĺ›rĂłdziemnomorskich domowa` (`homemade_herb_blend`) â€” celowo bez rekordu ĹĽywieniowego, bez gÄ™stoĹ›ci i bez ocen dietetycznych (status `unknown` w #49 oraz `partial`/`unavailable` w #48);
  - produkt identyfikowany jest trwale przez parÄ™ `(source = 'mealmind_demo', external_id = 'mealmind_demo_v1:homemade_herb_blend')` w `ingredient_sources` â€” nie dopasowuje siÄ™ do cudzych istniejÄ…cych produktĂłw rÄ™cznych o tej samej nazwie, nie modyfikuje ich i zachowuje idempotencjÄ™ takĹĽe wtedy, gdy uĹĽytkownik usunie ten skĹ‚adnik ze wszystkich powiÄ…zanych przepisĂłw lub zmieni jego nazwÄ™.

---

## 4. PrzeglÄ…d klasyfikacji dietetycznej (`#dietary-review-v1`) {#dietary-review-v1}

Wszystkie oceny zapisywane przez `DemoRecipeSeeder` przechodzÄ… przez
`IngredientDietaryPropertyWriter` ze ĹşrĂłdĹ‚em
`docs/demo-dataset.md#dietary-review-v1` i stosujÄ… zasadÄ™ **braku
niepotwierdzonych deklaracji we wspĂłlnym katalogu**:

1. **Brak domyĹ›lnych `absent` dla alergenĂłw i nietolerancji:** z samej nazwy
   generycznego produktu USDA SR Legacy nie da siÄ™ potwierdziÄ‡ braku
   zanieczyszczeĹ„ krzyĹĽowych (np. mleka, jaj, orzechĂłw czy glutenu), dlatego
   alergeny i nietolerancje nie sÄ… oznaczane jako `absent` â€” pozostajÄ…
   nieocenione (`unknown`).
2. **Brak spekulatywnego `may_contain`:** nie zapisujemy `may_contain` (np.
   dla pĹ‚atkĂłw owsianych) bez konkretnej etykiety produktu.
3. **WyĹ‚Ä…cznie fakty wynikajÄ…ce wprost z toĹĽsamoĹ›ci produktu USDA:**
   - **JednoskĹ‚adnikowe produkty roĹ›linne** (warzywa, owoce, nasiona, ziarna,
     oleje, przyprawy, woda, sĂłl, napĂłj sojowy, tofu, sos sojowy z soi i
     pszenicy): `diet:vegan = present`, `restriction:pork = absent`,
     `restriction:beef = absent` oraz wyĹ‚Ä…cznie jawnie obecne alergeny
     wynikajÄ…ce ze skĹ‚adu (`soy`, `tree_nuts`, `peanuts`, `sesame`, `celery`,
     `gluten`).
   - **Produkty odzwierzÄ™ce bez niepewnej podpuszczki** (jaja, mleko, Ĺ›mietanka,
     jogurt naturalny, masĹ‚o, miĂłd): `diet:vegan = absent`,
     `diet:vegetarian = present`, `restriction:pork = absent`,
     `restriction:beef = absent` oraz potwierdzone alergeny/nietolerancje
     (`eggs`, `milk`, a `lactose = present` dla pĹ‚ynnego mleka, Ĺ›mietanki i
     jogurtu).
   - **Sery** (parmezan, feta, twaroĹĽek): USDA SR Legacy nie rozstrzyga rodzaju
     podpuszczki ani bezlaktozowoĹ›ci parmezanu â€” zapisujemy wyĹ‚Ä…cznie
     `diet:vegan = absent`, `restriction:pork = absent`,
     `restriction:beef = absent`, `allergen:milk = present` (oraz
     `intolerance:lactose = present` dla Ĺ›wieĹĽego twaroĹĽku i fety). Statusy
     `vegetarian`/`pescatarian` pozostajÄ… uczciwie `unknown`.
   - **Komercyjne produkty zboĹĽowe zĹ‚oĹĽone** (`Bread, whole-wheat, commercially
     prepared` `172688` i `Pasta, dry, unenriched` `168927`): generyczny opis
     nie wyklucza dodatku jaj lub mleka â€” zapisujemy wyĹ‚Ä…cznie potwierdzone
     `allergen:gluten = present` i `intolerance:gluten = present`.
   - **Ryby** (Ĺ‚osoĹ›, tuĹ„czyk): `diet:vegan = absent`, `diet:vegetarian = absent`,
     `diet:pescatarian = present`, `allergen:fish = present`,
     `restriction:pork = absent`, `restriction:beef = absent`.
   - **MiÄ™so i drĂłb** (kurczak, woĹ‚owina, schab wieprzowy): `diet:vegan = absent`,
     `diet:vegetarian = absent`, `diet:pescatarian = absent`, a dla woĹ‚owiny
     i wieprzowiny odpowiednio `restriction:beef = present` i
     `restriction:pork = present`.
4. **Ochrona istniejÄ…cych ocen:** w przypadku konfliktu z wczeĹ›niej
   udokumentowanÄ… ocenÄ… (`DietaryClassificationConflict`) seeder zachowuje
   istniejÄ…cÄ… ocenÄ™ z ostrzeĹĽeniem i nie przerywa ani nie blokuje kolejnych
   uruchomieĹ„.

---

## 5. Zakres 24 przepisĂłw demonstracyjnych

Wszystkie przepisy tworzone sÄ… jako rÄ™czne przepisy uĹĽytkownikĂłw
(`owner_type = user`, `source = manual`, `external_id = NULL`,
`source_recipe_id = NULL`). ObejmujÄ… wszystkie **8 kategorii bazowych**, czasy
przygotowania od **5 do 75 minut**, porcje od **1 do 6** oraz wszystkie trzy
grupy jednostek (`mass`, `volume`, `count`).

| # | Klucz (`demo_key`) | TytuĹ‚ | Kategoria | WidocznoĹ›Ä‡ | Czas / porcje | ZdjÄ™cie | Ĺ»ywienie (#48) | Klasyfikacja dietetyczna (#49) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | `owsianka-banan-orzechy` | Owsianka z bananem i orzechami wĹ‚oskimi | Ĺšniadania | `public` | 12 min / 2 | Tak | `complete` | `vegan`; `soy`, `tree_nuts` |
| 2 | `szakszuka-pomidorowa` | Szakszuka pomidorowa z czosnkiem | Ĺšniadania | `public` | 20 min / 2 | Tak | `complete` | `vegetarian`; `eggs` |
| 3 | `tosty-awokado-losos` | Tosty peĹ‚noziarniste z awokado i wÄ™dzonym Ĺ‚ososiem | Ĺšniadania | `public` | 10 min / 2 | Tak | `complete` | `diet:pescatarian = unknown` (chleb komercyjny); `gluten`, `fish` |
| 4 | `jajecznica-maslo-szczypiorek` | Jajecznica na maĹ›le ze szczypiorkiem | Ĺšniadania | `public` | 8 min / 1 | Nie | `complete` | `vegetarian`; `eggs`, `milk` |
| 5 | `curry-ciecierzyca-szpinak` | Curry z ciecierzycy i szpinaku na mleczku kokosowym | Obiady | `public` | 30 min / 4 | Tak | `complete` | `vegan` |
| 6 | `losos-pieczony-brokuly-ryz` | ĹosoĹ› pieczony z brokuĹ‚ami i ryĹĽem | Obiady | `public` | 35 min / 2 | Tak | `complete` | `pescatarian`; `fish` |
| 7 | `makaron-kurczak-suszone-pomidory` | Makaron z kurczakiem i suszonymi pomidorami w sosie Ĺ›mietanowym | Obiady | `public` | 25 min / 4 | Tak | `complete` | miÄ™sne (drĂłb); `gluten`, `milk`, `lactose` |
| 8 | `gulasz-wolowy-warzywa` | Gulasz woĹ‚owy z marchewkÄ… i ziemniakami | Obiady | `public` | 75 min / 6 | Tak | `complete` | miÄ™sne (`restriction:beef`) |
| 9 | `schab-duszony-jablka` | Schab duszony z jabĹ‚kami i cebulÄ… | Obiady | `public` | 50 min / 4 | Nie | `complete` | miÄ™sne (`restriction:pork`) |
| 10 | `tofu-teriyaki-sezam-ryz` | Tofu marynowane w sosie sojowym z sezamem i ryĹĽem | Obiady | `public` | 25 min / 2 | Tak | `complete` | `vegan`; `soy`, `gluten`, `sesame` |
| 11 | `kasza-gryczana-pieczarki` | Kasza gryczana z duszonymi pieczarkami i cebulÄ… | Kolacje | `public` | 25 min / 2 | Nie | `partial` | `vegan`; sĂłl w `pinch` (brak przelicznika masy) |
| 12 | `twarozek-szczypiorek-chleb` | TwaroĹĽek ze szczypiorkiem na peĹ‚noziarnistym pieczywie | Kolacje | `public` | 10 min / 2 | Tak | `complete` | `diet:vegetarian = unknown` (ser + chleb komercyjny); `milk`, `lactose`, `gluten` |
| 13 | `placki-twarogowe-jablko` | Placki twarogowe z tartym jabĹ‚kiem | Kolacje | `public` | 20 min / 3 | Nie | `complete` | `diet:vegetarian = unknown` (ser); `milk`, `lactose`, `eggs`, `gluten` |
| 14 | `krem-pomidorowy-bulion` | Zupa krem z pomidorĂłw z selerem naciowym | Zupy | `public` | 35 min / 4 | Tak | `complete` | `vegan`; `celery` (USDA `169988`) |
| 15 | `zupa-czerwona-soczewica-imbir` | RozgrzewajÄ…ca zupa z czerwonej soczewicy i imbiru | Zupy | `public` | 30 min / 4 | Tak | `complete` | `vegan` |
| 16 | `salatka-grecka-feta-oliwki` | SaĹ‚atka grecka z serem feta i oliwkami | SaĹ‚atki | `public` | 15 min / 2 | Tak | `complete` | `diet:vegetarian = unknown` (feta); `milk`, `lactose` |
| 17 | `salatka-tunczyk-kukurydza-jajko` | SaĹ‚atka z tuĹ„czykiem, kukurydzÄ… i jajkiem | SaĹ‚atki | `public` | 15 min / 2 | Tak | `complete` | `pescatarian`; `fish`, `eggs` |
| 18 | `hummus-klasyczny-tahini` | Hummus klasyczny z tahini i oliwÄ… | PrzekÄ…ski | `public` | 10 min / 4 | Tak | `complete` | `vegan`; `sesame` |
| 19 | `pudding-chia-borowki` | Pudding chia na napoju sojowym z borĂłwkami | Desery | `public` | 10 min / 2 | Tak | `complete` | `vegan`; `soy` |
| 20 | `koktajl-banan-borowki-jogurt` | Koktajl bananowo-borĂłwkowy na jogurcie greckim | Napoje | `public` | 5 min / 2 | Tak | `complete` | `vegetarian`; `milk`, `lactose` |
| 21 | `kulki-daktylowe-maslo-orzechowe` | Kulki energetyczne z daktyli i masĹ‚a orzechowego | PrzekÄ…ski | `private` (Anna) | 15 min / 4 | Nie | `complete` | `vegan`; `peanuts` |
| 22 | `pieczone-jablka-cynamon-miod` | Pieczone jabĹ‚ka z cynamonem, orzechami i miodem | Desery | `private` (Anna) | 35 min / 2 | Nie | `complete` | `vegetarian`; `tree_nuts` |
| 23 | `papryka-faszerowana-ziola-domowe` | Papryka pieczona z ryĹĽem i domowÄ… mieszankÄ… ziĂłĹ‚ | Obiady | `private` (Marek) | 45 min / 2 | Nie | `partial` | `unknown` (domowa mieszanka ziĂłĹ‚) |
| 24 | `domowa-mieszanka-przypraw-korzenna` | Domowa mieszanka przypraw zioĹ‚owo-korzennych | PrzekÄ…ski | `private` (Marek) | 5 min / 4 | Nie | `unavailable` | `unknown` (brak danych ĹĽywieniowych i przelicznikĂłw) |

Podsumowanie katalogu publicznego (20 przepisĂłw = 2 peĹ‚ne strony paginacji po 12 i 8 pozycji):

- `diet=vegan`: 8 przepisĂłw,
- `diet=vegetarian`: 11 przepisĂłw,
- `diet=pescatarian`: 13 przepisĂłw,
- dania miÄ™sne: 3 przepisy (drĂłb, woĹ‚owina, wieprzowina),
- dania ze statusem `unknown` dla diety (komercyjne pieczywo / sery podpuszczkowe): 4 przepisy.

---

## 6. ZdjÄ™cia demonstracyjne i pochodzenie zasobĂłw

- **16 przepisĂłw publicznych** posiada lokalne zdjÄ™cia w katalogu
  `backend/database/seeders/assets/demo-recipes/` w jednolitym formacie
  **800Ă—600 WebP** (ok. 53â€“101 KB sztuka, ok. 1,24 MB Ĺ‚Ä…cznie).
- **8 przepisĂłw** (4 publiczne i 4 prywatne) celowo nie posiada zdjÄ™cia, aby
  weryfikowaÄ‡ poprawne wyĹ›wietlanie stanu zastÄ™pczego w kartach i szczegĂłĹ‚ach
  przepisu.
- Podczas seedowania kaĹĽdy plik przechodzi walidacjÄ™ `RecipeImageInspector`
  i jest kopiowany pod nowÄ… unikalnÄ… nazwÄ… UUID na skonfigurowany prywatny dysk
  `recipe_images` (z zapisem metadanych w `recipe_images`, w tym `license` i
  `attribution`). W razie bĹ‚Ä™du zapisu strumienia lub wycofania transakcji
  niedokoĹ„czone oraz wczeĹ›niej zapisane w tym przebiegu pliki sÄ… natychmiast
  usuwane.
- **Pochodzenie i prawa:** wszystkie 16 grafik zostaĹ‚o wygenerowanych przez AI
  specjalnie na potrzeby zbioru demonstracyjnego projektu MealMind jako lekkie
  materiaĹ‚y projektowe z prawem dystrybucji w repozytorium.

---

## 7. AtomowoĹ›Ä‡, wspĂłĹ‚bieĹĽnoĹ›Ä‡ i idempotencja

- CaĹ‚y przebieg `DemoRecipeSeeder` wykonuje siÄ™ w jednej transakcji bazodanowej
  serializowanej przez PostgreSQL `pg_advisory_xact_lock`, co zapobiega
  duplikowaniu przepisĂłw i plikĂłw zdjÄ™Ä‡ przy rĂłwnolegĹ‚ych uruchomieniach oraz
  gwarantuje brak czÄ™Ĺ›ciowych zapisĂłw w razie bĹ‚Ä™du.
- KaĹĽdy przepis demonstracyjny jest identyfikowany przez obiekt JSON w kolumnie
  `recipes.source_metadata`:

```json
{
  "dataset": "mealmind_demo_v1",
  "demo_key": "owsianka-banan-orzechy"
}
```

PoniewaĹĽ operacje edycji w `RecipeService::update()` nie nadpisujÄ… pola
`source_metadata`, ponowne uruchomienie `DemoRecipeSeeder`:

- pomija istniejÄ…ce przepisy o tym samym `(dataset, demo_key)`, dziÄ™ki czemu
  zmiany tytuĹ‚u, opisu, skĹ‚adnikĂłw, krokĂłw, widocznoĹ›ci lub zdjÄ™cia wprowadzone
  przez uĹĽytkownika pozostajÄ… nienaruszone;
- nie tworzy duplikatĂłw kont, produktĂłw, ĹşrĂłdeĹ‚ USDA, przelicznikĂłw, ocen
  dietetycznych ani plikĂłw zdjÄ™Ä‡ na dysku `recipe_images`.

---

## 8. Weryfikacja automatyczna

```powershell
docker compose exec backend php artisan test --filter=DemoRecipeSeederTest
docker compose exec backend php vendor/bin/pint --test
```
