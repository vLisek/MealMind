<?php

namespace Database\Seeders\Data;

/**
 * 24 hand-crafted Polish demonstration recipes for MealMind (#51):
 * - 20 public recipes (2 full catalog pages of 12/8 items) across all 8 categories
 * - 4 private recipes (2 per demo account) to verify cookbook isolation
 * - 16 recipes with local 800x600 WebP AI-generated culinary photos + 8 without images
 * - Covers vegan (8 public), vegetarian (14 public), pescatarian (17 public),
 *   meat dishes (poultry, beef, pork), major allergens/intolerances, `may_contain`,
 *   complete nutrition (20), partial nutrition (3), and unavailable nutrition (1).
 */
final class DemoRecipesData
{
    public const DATASET_ID = 'mealmind_demo_v1';

    public const IMAGE_LICENSE = 'MealMind Demo Asset (AI-generated, repository distribution permitted)';

    public const IMAGE_ATTRIBUTION = 'MealMind Project — fotorealistyczna grafika wygenerowana przez AI na potrzeby zbioru demonstracyjnego';

    /**
     * @return list<array{
     *     demo_key: string,
     *     owner: 'anna'|'marek',
     *     visibility: 'public'|'private',
     *     category_slug: string,
     *     title: string,
     *     description: string,
     *     preparation_time_minutes: int,
     *     servings: int,
     *     tags: list<string>,
     *     image: ?string,
     *     ingredients: list<array{ingredient: string, unit: string, quantity: string, notes?: string}>,
     *     steps: list<string>
     * }>
     */
    public static function definitions(): array
    {
        return [
            // 1. Vegan, complete, gluten may_contain + tree_nuts + soy, with image
            [
                'demo_key' => 'owsianka-banan-orzechy',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'sniadania',
                'title' => 'Owsianka z bananem i orzechami włoskimi',
                'description' => 'Kremowa, rozgrzewająca owsianka gotowana na napoju sojowym z dojrzałym bananem, cynamonem i chrupiącymi orzechami włoskimi.',
                'preparation_time_minutes' => 12,
                'servings' => 2,
                'tags' => ['Szybkie', 'Na słodko', 'Śniadanie na ciepło'],
                'image' => 'owsianka-banan-orzechy.webp',
                'ingredients' => [
                    ['ingredient' => 'oats', 'unit' => 'g', 'quantity' => '100', 'notes' => 'płatki górskie'],
                    ['ingredient' => 'soy_milk', 'unit' => 'ml', 'quantity' => '400'],
                    ['ingredient' => 'banana', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'pokrojony w plasterki'],
                    ['ingredient' => 'walnuts', 'unit' => 'g', 'quantity' => '30', 'notes' => 'posiekane'],
                    ['ingredient' => 'cinnamon', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Wsyp płatki owsiane do rondelka, wlej napój sojowy i dodaj cynamon.',
                    'Gotuj na małym ogniu przez 6–8 minut, często mieszając, aż owsianka zgęstnieje.',
                    'Przełóż do misek, ułóż plasterki banana i posyp posiekanymi orzechami włoskimi.',
                ],
            ],

            // 2. Vegetarian, complete, eggs, with image
            [
                'demo_key' => 'szakszuka-pomidorowa',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'sniadania',
                'title' => 'Szakszuka pomidorowa z czosnkiem',
                'description' => 'Aromatyczne jajka zapiekane w gęstym sosie z krojonych pomidorów, cebuli i czosnku z dodatkiem świeżego szczypiorku.',
                'preparation_time_minutes' => 20,
                'servings' => 2,
                'tags' => ['Jednogarnkowe', 'Na słono', 'Wysokobiałkowe'],
                'image' => 'szakszuka-pomidorowa.webp',
                'ingredients' => [
                    ['ingredient' => 'egg', 'unit' => 'piece', 'quantity' => '4'],
                    ['ingredient' => 'tomato_canned', 'unit' => 'g', 'quantity' => '400'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'drobno posiekana'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '2', 'notes' => 'przeciśnięty przez praskę'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'chives', 'unit' => 'tbsp', 'quantity' => '2', 'notes' => 'posiekany'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.25'],
                ],
                'steps' => [
                    'Rozgrzej oliwę na szerokiej patelni i zeszklij posiekaną cebulę przez 4 minuty.',
                    'Dodaj czosnek, smaż przez 30 sekund, a następnie wlej krojone pomidory i dopraw solą.',
                    'Duś sos bez przykrycia przez 8 minut, aż odparuje nadmiar wody.',
                    'Zrób cztery wgłębienia w sosie, wbij w każde jajko, przykryj i duś 4–5 minut do ścięcia białek.',
                    'Przed podaniem posyp posiekanym szczypiorkiem.',
                ],
            ],

            // 3. Pescatarian, complete, gluten + fish, with image
            [
                'demo_key' => 'tosty-awokado-losos',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'sniadania',
                'title' => 'Tosty pełnoziarniste z awokado i wędzonym łososiem',
                'description' => 'Chrupiące grzanki pełnoziarniste z pastą z awokado skropioną sokiem z cytryny i plastrami wędzonego łososia.',
                'preparation_time_minutes' => 10,
                'servings' => 2,
                'tags' => ['Szybkie', 'Na słono', 'Wysokobiałkowe'],
                'image' => 'tosty-awokado-losos.webp',
                'ingredients' => [
                    ['ingredient' => 'bread_whole', 'unit' => 'slice', 'quantity' => '4'],
                    ['ingredient' => 'avocado', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'dojrzałe'],
                    ['ingredient' => 'salmon_smoked', 'unit' => 'g', 'quantity' => '100'],
                    ['ingredient' => 'lemon_juice', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'chives', 'unit' => 'tbsp', 'quantity' => '1', 'notes' => 'drobno posiekany'],
                ],
                'steps' => [
                    'Opiecz kromki chleba pełnoziarnistego w tosterze lub na suchej patelni.',
                    'Rozgnieć miąższ awokado widelcem z sokiem z cytryny na kremową pastę.',
                    'Rozsmaruj pastę na ciepłych grzankach, ułóż plastry wędzonego łososia i posyp szczypiorkiem.',
                ],
            ],

            // 4. Vegetarian, complete, eggs + milk + lactose, no image
            [
                'demo_key' => 'jajecznica-maslo-szczypiorek',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'sniadania',
                'title' => 'Jajecznica na maśle ze szczypiorkiem',
                'description' => 'Klasyczna, delikatna jajecznica smażona powoli na maśle ze świeżym szczypiorkiem i kromką pieczywa pełnoziarnistego.',
                'preparation_time_minutes' => 8,
                'servings' => 1,
                'tags' => ['Szybkie', 'Klasyczne', 'Na słono'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'egg', 'unit' => 'piece', 'quantity' => '3'],
                    ['ingredient' => 'butter', 'unit' => 'g', 'quantity' => '10'],
                    ['ingredient' => 'chives', 'unit' => 'tbsp', 'quantity' => '1', 'notes' => 'posiekany'],
                    ['ingredient' => 'bread_whole', 'unit' => 'slice', 'quantity' => '1', 'notes' => 'do podania'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.25'],
                ],
                'steps' => [
                    'Rozpuść masło na małym ogniu na patelni nieprzywierającej.',
                    'Wbij jajka, posól i delikatnie mieszaj drewnianą łopatką do uzyskania kremowej konsystencji.',
                    'Zdejmij z ognia, wymieszaj ze szczypiorkiem i podawaj z pieczywem.',
                ],
            ],

            // 5. Vegan, complete, allergen-free (all major absent), with image
            [
                'demo_key' => 'curry-ciecierzyca-szpinak',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'obiady',
                'title' => 'Curry z ciecierzycy i szpinaku na mleczku kokosowym',
                'description' => 'Sycące jednogarnkowe danie roślinne z ciecierzycą, świeżym szpinakiem, pomidorami i mleczkiem kokosowym podawane z białym ryżem.',
                'preparation_time_minutes' => 30,
                'servings' => 4,
                'tags' => ['Jednogarnkowe', 'Roślinne', 'Do pudełka'],
                'image' => 'curry-ciecierzyca-szpinak.webp',
                'ingredients' => [
                    ['ingredient' => 'chickpeas', 'unit' => 'can', 'quantity' => '1', 'notes' => 'odsączona i opłukana'],
                    ['ingredient' => 'coconut_milk', 'unit' => 'ml', 'quantity' => '400'],
                    ['ingredient' => 'tomato_canned', 'unit' => 'g', 'quantity' => '400'],
                    ['ingredient' => 'spinach', 'unit' => 'g', 'quantity' => '120'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'pokrojona w kostkę'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '3', 'notes' => 'posiekany'],
                    ['ingredient' => 'ginger', 'unit' => 'g', 'quantity' => '15', 'notes' => 'starty na tarce'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'rice_white', 'unit' => 'g', 'quantity' => '240', 'notes' => 'do podania'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Opłucz ryż i ugotuj w osolonej wodzie zgodnie z proporcją 1:2 do miękkości.',
                    'Na głębokiej patelni rozgrzej oliwę i zeszklij cebulę przez 5 minut, następnie dodaj czosnek oraz starty imbir.',
                    'Dodaj pomidory z puszki, mleczko kokosowe, ciecierzycę i sól; duś na małym ogniu przez 15 minut.',
                    'Wrzuć liście świeżego szpinaku i mieszaj przez 2 minuty, aż zwiędną. Podawaj z ugotowanym ryżem.',
                ],
            ],

            // 6. Pescatarian, complete, fish only, with image
            [
                'demo_key' => 'losos-pieczony-brokuly-ryz',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'obiady',
                'title' => 'Łosoś pieczony z brokułami i ryżem',
                'description' => 'Soczysty filet z łososia pieczony z cytryną i czosnkiem w towarzystwie chrupiących brokułów na parze oraz ryżu.',
                'preparation_time_minutes' => 35,
                'servings' => 2,
                'tags' => ['Wysokobiałkowe', 'Z piekarnika', 'Do pudełka'],
                'image' => 'losos-pieczony-brokuly-ryz.webp',
                'ingredients' => [
                    ['ingredient' => 'salmon_raw', 'unit' => 'g', 'quantity' => '300'],
                    ['ingredient' => 'broccoli', 'unit' => 'g', 'quantity' => '300', 'notes' => 'podzielony na różyczki'],
                    ['ingredient' => 'rice_white', 'unit' => 'g', 'quantity' => '140'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'lemon_juice', 'unit' => 'tbsp', 'quantity' => '2'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '2', 'notes' => 'drobno posiekany'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Rozgrzej piekarnik do 190°C i ugotuj ryż do miękkości.',
                    'Natrzyj łososia oliwą, sokiem z cytryny, czosnkiem i solą, ułóż w naczyniu żaroodpornym i piecz 18–20 minut.',
                    'Ugotuj różyczki brokułów na parze lub w lekko osolonej wodzie przez 5–6 minut, aby pozostały jędrne.',
                    'Podawaj gorącego łososia na porcji ryżu razem z brokułami.',
                ],
            ],

            // 7. Poultry (meat), complete, gluten + milk + lactose, with image
            [
                'demo_key' => 'makaron-kurczak-suszone-pomidory',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'obiady',
                'title' => 'Makaron z kurczakiem i suszonymi pomidorami w sosie śmietanowym',
                'description' => 'Szybki obiad z makaronem pszennym, delikatną piersią z kurczaka, suszonymi pomidorami, szpinakiem i kremowym sosem z parmezanem.',
                'preparation_time_minutes' => 25,
                'servings' => 4,
                'tags' => ['Szybkie', 'Wysokobiałkowe', 'Klasyczne'],
                'image' => 'makaron-kurczak-suszone-pomidory.webp',
                'ingredients' => [
                    ['ingredient' => 'pasta', 'unit' => 'g', 'quantity' => '320'],
                    ['ingredient' => 'chicken_breast', 'unit' => 'g', 'quantity' => '400', 'notes' => 'pokrojona w kostkę'],
                    ['ingredient' => 'sun_dried_tomatoes', 'unit' => 'g', 'quantity' => '60', 'notes' => 'pokrojone w paski'],
                    ['ingredient' => 'cream', 'unit' => 'ml', 'quantity' => '200'],
                    ['ingredient' => 'parmesan', 'unit' => 'g', 'quantity' => '40'],
                    ['ingredient' => 'spinach', 'unit' => 'g', 'quantity' => '80'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '2', 'notes' => 'posiekany'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Ugotuj makaron al dente w osolonej wodzie, odlewając pół szklanki wody z gotowania.',
                    'Na rozgrzanej oliwie obsmaż kawałki kurczaka oprószone solą przez 6 minut do zarumienienia.',
                    'Dodaj czosnek oraz suszone pomidory, wlej śmietankę i duś 4 minuty na małym ogniu.',
                    'Wrzuć szpinak, tarty parmezan oraz makaron, wymieszaj dokładnie i w razie potrzeby rozrzedź sos wodą z makaronu.',
                ],
            ],

            // 8. Beef (meat), complete, restriction:beef, with image
            [
                'demo_key' => 'gulasz-wolowy-warzywa',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'obiady',
                'title' => 'Gulasz wołowy z marchewką i ziemniakami',
                'description' => 'Tradycyjny, długo duszony gulasz z chudej wołowiny, słodkiej marchewki, czerwonej papryki i ziemniaków — idealny na rodzinny obiad.',
                'preparation_time_minutes' => 75,
                'servings' => 6,
                'tags' => ['Klasyczne', 'Jednogarnkowe', 'Do pudełka'],
                'image' => 'gulasz-wolowy-warzywa.webp',
                'ingredients' => [
                    ['ingredient' => 'beef', 'unit' => 'g', 'quantity' => '700', 'notes' => 'pokrojona w kostkę 3 cm'],
                    ['ingredient' => 'potato', 'unit' => 'piece', 'quantity' => '3', 'notes' => 'obrane i pokrojone w kostkę'],
                    ['ingredient' => 'carrot', 'unit' => 'piece', 'quantity' => '2', 'notes' => 'pokrojone w plastry'],
                    ['ingredient' => 'bell_pepper', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'pokrojona w kostkę'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'posiekana'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '3', 'notes' => 'posiekany'],
                    ['ingredient' => 'tomato_canned', 'unit' => 'g', 'quantity' => '400'],
                    ['ingredient' => 'water', 'unit' => 'ml', 'quantity' => '400'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '2'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '1'],
                ],
                'steps' => [
                    'Rozgrzej oliwę w dużym garnku o grubym dnie i obsmażaj partiami kawałki wołowiny na dużym ogniu do zrumienienia.',
                    'Dorzuć cebulę i czosnek, smaż przez 3 minuty, po czym wlej pomidory oraz wodę i dopraw solą.',
                    'Duś pod przykryciem na małym ogniu przez 40 minut, aż mięso zacznie mięknąć.',
                    'Dodaj marchewkę, paprykę i ziemniaki; gotuj jeszcze 25–30 minut do miękkości warzyw i zgęstnienia sosu.',
                ],
            ],

            // 9. Pork (meat), complete, restriction:pork, no image
            [
                'demo_key' => 'schab-duszony-jablka',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'obiady',
                'title' => 'Schab duszony z jabłkami i cebulą',
                'description' => 'Delikatne plastry schabu wieprzowego duszone z kwaskowatymi jabłkami, cebulą i ziemniakami — klasyczne połączenie polskiej kuchni.',
                'preparation_time_minutes' => 50,
                'servings' => 4,
                'tags' => ['Klasyczne', 'Obiad rodzinny'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'pork_loin', 'unit' => 'g', 'quantity' => '600', 'notes' => 'pokrojony w plastry'],
                    ['ingredient' => 'apple', 'unit' => 'piece', 'quantity' => '2', 'notes' => 'pokrojone w ósemki'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'pokrojona w piórka'],
                    ['ingredient' => 'potato', 'unit' => 'piece', 'quantity' => '2', 'notes' => 'do podania'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'water', 'unit' => 'ml', 'quantity' => '200'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.75'],
                ],
                'steps' => [
                    'Oprósz plastry schabu solą i krótko obsmaż z obu stron na rozgrzanej oliwie.',
                    'Przełóż mięso na talerz, a na tej samej patelni zeszklij cebulę w piórkach przez 4 minuty.',
                    'Włóż z powrotem schab, podlej wodą i duś pod przykryciem przez 25 minut.',
                    'Dodaj ósemki jabłek i duś kolejne 10 minut. Podawaj z ugotowanymi ziemniakami.',
                ],
            ],

            // 10. Vegan, complete, soy + gluten + sesame, with image
            [
                'demo_key' => 'tofu-teriyaki-sezam-ryz',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'obiady',
                'title' => 'Tofu marynowane w sosie sojowym z sezamem i ryżem',
                'description' => 'Złociste kostki tofu glazurowane w sosie sojowym z imbirem i czosnkiem, podane z brokułami, ryżem i prażonym sezamem.',
                'preparation_time_minutes' => 25,
                'servings' => 2,
                'tags' => ['Roślinne', 'Wysokobiałkowe', 'Do pudełka'],
                'image' => 'tofu-teriyaki-sezam-ryz.webp',
                'ingredients' => [
                    ['ingredient' => 'tofu', 'unit' => 'g', 'quantity' => '250', 'notes' => 'odciśnięte i pokrojone w kostkę'],
                    ['ingredient' => 'soy_sauce', 'unit' => 'tbsp', 'quantity' => '3'],
                    ['ingredient' => 'rice_white', 'unit' => 'g', 'quantity' => '140'],
                    ['ingredient' => 'broccoli', 'unit' => 'g', 'quantity' => '200'],
                    ['ingredient' => 'sesame_seeds', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '2', 'notes' => 'posiekany'],
                    ['ingredient' => 'ginger', 'unit' => 'g', 'quantity' => '10', 'notes' => 'starty'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                ],
                'steps' => [
                    'Ugotuj ryż, a w tym czasie wymieszaj kostki tofu z sosem sojowym, czosnkiem i imbirem.',
                    'Rozgrzej oliwę na patelni i smaż tofu po 3–4 minuty z każdej strony, aż będzie złociste.',
                    'Dodaj różyczki brokułów i resztę marynaty, przykryj na 4 minuty, aby brokuły zmiękły.',
                    'Podawaj z ryżem i posyp ziarnami sezamu.',
                ],
            ],

            // 11. Vegan, PARTIAL nutrition (salt in `pinch` -> missing_unit_conversion), no image
            [
                'demo_key' => 'kasza-gryczana-pieczarki',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'kolacje',
                'title' => 'Kasza gryczana z duszonymi pieczarkami i cebulą',
                'description' => 'Prosta i aromatyczna kolacja z kaszy gryczanej prażonej oraz podsmażanych pieczarek z cebulą i czosnkiem.',
                'preparation_time_minutes' => 25,
                'servings' => 2,
                'tags' => ['Roślinne', 'Klasyczne', 'Bezglutenowe z natury'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'buckwheat', 'unit' => 'g', 'quantity' => '150'],
                    ['ingredient' => 'mushrooms', 'unit' => 'g', 'quantity' => '250', 'notes' => 'pokrojone w plasterki'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'pokrojona w kostkę'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '1', 'notes' => 'posiekany'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'salt', 'unit' => 'pinch', 'quantity' => '2', 'notes' => 'do smaku'],
                ],
                'steps' => [
                    'Opłucz kaszę gryczaną i ugotuj w podwójnej objętości wody przez około 15 minut.',
                    'Na patelni rozgrzej oliwę, zeszklij cebulę i dorzuć pokrojone pieczarki.',
                    'Smaż na średnim ogniu przez 8–10 minut do odparowania wody, dodaj czosnek oraz sól i połącz z kaszą.',
                ],
            ],

            // 12. Vegetarian, complete, milk + lactose + gluten, with image
            [
                'demo_key' => 'twarozek-szczypiorek-chleb',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'kolacje',
                'title' => 'Twarożek ze szczypiorkiem na pełnoziarnistym pieczywie',
                'description' => 'Lekka, białkowa kolacja z kremowego twarożku wymieszanego z jogurtem naturalnym, szczypiorkiem i świeżym ogórkiem.',
                'preparation_time_minutes' => 10,
                'servings' => 2,
                'tags' => ['Szybkie', 'Wysokobiałkowe', 'Na zimno'],
                'image' => 'twarozek-szczypiorek-chleb.webp',
                'ingredients' => [
                    ['ingredient' => 'cottage_cheese', 'unit' => 'g', 'quantity' => '250'],
                    ['ingredient' => 'greek_yogurt', 'unit' => 'g', 'quantity' => '60'],
                    ['ingredient' => 'chives', 'unit' => 'tbsp', 'quantity' => '2', 'notes' => 'posiekany'],
                    ['ingredient' => 'cucumber', 'unit' => 'g', 'quantity' => '120', 'notes' => 'pokrojony w plasterki'],
                    ['ingredient' => 'bread_whole', 'unit' => 'slice', 'quantity' => '4'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.25'],
                ],
                'steps' => [
                    'Przełóż twarożek do miski, dodaj jogurt grecki, posiekany szczypiorek oraz sól i wymieszaj.',
                    'Nałóż porcję twarożku na kromki chleba pełnoziarnistego i ułóż na wierzchu plasterki świeżego ogórka.',
                ],
            ],

            // 13. Vegetarian, complete, milk + lactose + eggs + gluten, no image
            [
                'demo_key' => 'placki-twarogowe-jablko',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'kolacje',
                'title' => 'Placki twarogowe z tartym jabłkiem',
                'description' => 'Puszyste placuszki z twarożku, jajek, mąki pszennej i tartego jabłka pachnące cynamonem.',
                'preparation_time_minutes' => 20,
                'servings' => 3,
                'tags' => ['Na słodko', 'Wysokobiałkowe'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'cottage_cheese', 'unit' => 'g', 'quantity' => '250'],
                    ['ingredient' => 'egg', 'unit' => 'piece', 'quantity' => '2'],
                    ['ingredient' => 'wheat_flour', 'unit' => 'g', 'quantity' => '90'],
                    ['ingredient' => 'apple', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'starte na grubych oczkach'],
                    ['ingredient' => 'cinnamon', 'unit' => 'tsp', 'quantity' => '0.5'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1', 'notes' => 'do smażenia'],
                ],
                'steps' => [
                    'W misce połącz twarożek, jajka, mąkę pszenną i cynamon na jednolite, gęste ciasto.',
                    'Wmieszaj starte jabłko.',
                    'Rozgrzej cienką warstwę oliwy na patelni i smaż niewielkie placki po 2–3 minuty z każdej strony na złoty kolor.',
                ],
            ],

            // 14. Vegan, PARTIAL nutrition (homemade_veg_broth missing carbs/fat -> missing_nutrient), celery allergen, with image
            [
                'demo_key' => 'krem-pomidorowy-bulion',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'zupy',
                'title' => 'Zupa krem z pomidorów na domowym bulionie',
                'description' => 'Aksamitny krem pomidorowy na aromatycznym domowym bulionie warzywnym z marchewką, cebulą i czosnkiem.',
                'preparation_time_minutes' => 35,
                'servings' => 4,
                'tags' => ['Jednogarnkowe', 'Roślinne', 'Rozgrzewające'],
                'image' => 'krem-pomidorowy-bulion.webp',
                'ingredients' => [
                    ['ingredient' => 'tomato_canned', 'unit' => 'g', 'quantity' => '800'],
                    ['ingredient' => 'homemade_veg_broth', 'unit' => 'ml', 'quantity' => '500'],
                    ['ingredient' => 'carrot', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'pokrojona w plasterki'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'posiekana'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '2'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1.5'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Rozgrzej oliwę w garnku, zeszklij cebulę z marchewką i czosnkiem przez 6 minut.',
                    'Wlej pomidory z puszki oraz domowy bulion warzywny, dopraw solą i gotuj pod przykryciem przez 20 minut.',
                    'Zblenduj zupę na gładki krem i podawaj gorącą.',
                ],
            ],

            // 15. Vegan, complete, allergen-free, with image
            [
                'demo_key' => 'zupa-czerwona-soczewica-imbir',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'zupy',
                'title' => 'Rozgrzewająca zupa z czerwonej soczewicy i imbiru',
                'description' => 'Gęsta, sycąca zupa roślinna z czerwonej soczewicy, marchewki, świeżego imbiru i soku z cytryny.',
                'preparation_time_minutes' => 30,
                'servings' => 4,
                'tags' => ['Roślinne', 'Rozgrzewające', 'Wysokobiałkowe'],
                'image' => 'zupa-czerwona-soczewica-imbir.webp',
                'ingredients' => [
                    ['ingredient' => 'red_lentils', 'unit' => 'g', 'quantity' => '220', 'notes' => 'przepłukana na sitku'],
                    ['ingredient' => 'carrot', 'unit' => 'piece', 'quantity' => '2', 'notes' => 'pokrojona w kostkę'],
                    ['ingredient' => 'onion', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'posiekana'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '2'],
                    ['ingredient' => 'ginger', 'unit' => 'g', 'quantity' => '15', 'notes' => 'starty'],
                    ['ingredient' => 'tomato_canned', 'unit' => 'g', 'quantity' => '400'],
                    ['ingredient' => 'water', 'unit' => 'l', 'quantity' => '1'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'lemon_juice', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.75'],
                ],
                'steps' => [
                    'Podsmaż na oliwie cebulę, marchewkę, czosnek i starty imbir przez 5 minut.',
                    'Wsyp przepłukaną soczewicę, dodaj pomidory i wlej litr wody.',
                    'Gotuj pod przykryciem przez 20 minut, aż soczewica się rozpadnie, a następnie dopraw solą i sokiem z cytryny.',
                ],
            ],

            // 16. Vegetarian, complete, milk + lactose, with image
            [
                'demo_key' => 'salatka-grecka-feta-oliwki',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'salatki',
                'title' => 'Sałatka grecka z serem feta i oliwkami',
                'description' => 'Świeża sałatka śródziemnomorska z chrupiącego ogórka, dojrzałych pomidorów, czerwonej papryki, czarnych oliwek i sera feta.',
                'preparation_time_minutes' => 15,
                'servings' => 2,
                'tags' => ['Szybkie', 'Na zimno', 'Śródziemnomorskie'],
                'image' => 'salatka-grecka-feta-oliwki.webp',
                'ingredients' => [
                    ['ingredient' => 'tomato_raw', 'unit' => 'g', 'quantity' => '240', 'notes' => 'pokrojone w ćwiartki'],
                    ['ingredient' => 'cucumber', 'unit' => 'g', 'quantity' => '180', 'notes' => 'pokrojony w półplasterki'],
                    ['ingredient' => 'bell_pepper', 'unit' => 'g', 'quantity' => '100', 'notes' => 'pokrojona w paski'],
                    ['ingredient' => 'feta', 'unit' => 'g', 'quantity' => '120', 'notes' => 'pokrojona w kostkę'],
                    ['ingredient' => 'olives', 'unit' => 'g', 'quantity' => '50'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '2'],
                    ['ingredient' => 'lemon_juice', 'unit' => 'tbsp', 'quantity' => '1'],
                ],
                'steps' => [
                    'Pokrój pomidory, ogórka i paprykę w większe kawałki i przełóż do szerokiej miski.',
                    'Dodaj czarne oliwki oraz kostki sera feta.',
                    'Skrop oliwą i sokiem z cytryny, delikatnie wymieszaj przed podaniem.',
                ],
            ],

            // 17. Pescatarian, complete, fish + eggs, with image
            [
                'demo_key' => 'salatka-tunczyk-kukurydza-jajko',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'salatki',
                'title' => 'Sałatka z tuńczykiem, kukurydzą i jajkiem',
                'description' => 'Wysokobiałkowa sałatka lunchowa z tuńczyka w sosie własnym, jajek na twardo, chrupiącego ogórka i słodkiej kukurydzy.',
                'preparation_time_minutes' => 15,
                'servings' => 2,
                'tags' => ['Szybkie', 'Wysokobiałkowe', 'Do pudełka'],
                'image' => 'salatka-tunczyk-kukurydza-jajko.webp',
                'ingredients' => [
                    ['ingredient' => 'tuna', 'unit' => 'can', 'quantity' => '1', 'notes' => 'odsączony'],
                    ['ingredient' => 'egg', 'unit' => 'piece', 'quantity' => '2', 'notes' => 'ugotowane na twardo'],
                    ['ingredient' => 'sweet_corn', 'unit' => 'g', 'quantity' => '120'],
                    ['ingredient' => 'cucumber', 'unit' => 'g', 'quantity' => '140', 'notes' => 'pokrojony w kostkę'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'lemon_juice', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'chives', 'unit' => 'tbsp', 'quantity' => '1'],
                ],
                'steps' => [
                    'Ugotuj jajka na twardo (9 minut), ostudź, obierz i pokrój w kostkę.',
                    'W misce połącz odsączonego tuńczyka, kukurydzę, pokrojonego ogórka i jajka.',
                    'Polej oliwą z sokiem z cytryny, posyp szczypiorkiem i wymieszaj.',
                ],
            ],

            // 18. Vegan, complete, sesame, with image
            [
                'demo_key' => 'hummus-klasyczny-tahini',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'przekaski',
                'title' => 'Hummus klasyczny z tahini i oliwą',
                'description' => 'Gładka pasta z ciecierzycy, pasty sezamowej tahini, czosnku i soku z cytryny — idealna jako dip do warzyw lub pasta kanapkowa.',
                'preparation_time_minutes' => 10,
                'servings' => 4,
                'tags' => ['Szybkie', 'Roślinne', 'Śródziemnomorskie'],
                'image' => 'hummus-klasyczny-tahini.webp',
                'ingredients' => [
                    ['ingredient' => 'chickpeas', 'unit' => 'can', 'quantity' => '1', 'notes' => 'odsączona'],
                    ['ingredient' => 'tahini', 'unit' => 'tbsp', 'quantity' => '3'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '2'],
                    ['ingredient' => 'lemon_juice', 'unit' => 'tbsp', 'quantity' => '2'],
                    ['ingredient' => 'garlic', 'unit' => 'clove', 'quantity' => '1'],
                    ['ingredient' => 'water', 'unit' => 'ml', 'quantity' => '60', 'notes' => 'zimna'],
                    ['ingredient' => 'salt', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Umieść ciecierzycę, tahini, sok z cytryny, czosnek, oliwę i sól w kielichu blendera.',
                    'Miksuj na wysokich obrotach, stopniowo dolewając zimną wodę do uzyskania aksamitnej konsystencji.',
                    'Przełóż do miseczki i podawaj z pokrojonymi warzywami lub pieczywem.',
                ],
            ],

            // 19. Vegan, complete, soy, with image
            [
                'demo_key' => 'pudding-chia-borowki',
                'owner' => 'anna',
                'visibility' => 'public',
                'category_slug' => 'desery',
                'title' => 'Pudding chia na napoju sojowym z borówkami',
                'description' => 'Lekki deser z nasion chia namoczonych w napoju sojowym ze świeżymi borówkami i dojrzałym bananem.',
                'preparation_time_minutes' => 10,
                'servings' => 2,
                'tags' => ['Na słodko', 'Roślinne', 'Bez pieczenia'],
                'image' => 'pudding-chia-borowki.webp',
                'ingredients' => [
                    ['ingredient' => 'chia_seeds', 'unit' => 'g', 'quantity' => '45'],
                    ['ingredient' => 'soy_milk', 'unit' => 'ml', 'quantity' => '300'],
                    ['ingredient' => 'blueberries', 'unit' => 'g', 'quantity' => '100'],
                    ['ingredient' => 'banana', 'unit' => 'piece', 'quantity' => '1', 'notes' => 'rozgnieciony'],
                ],
                'steps' => [
                    'Rozgnieć banana widelcem i dokładnie wymieszaj w misce z napojem sojowym oraz nasionami chia.',
                    'Odstaw na 10 minut, ponownie zamieszaj, aby nie powstały grudki, i przełóż do dwóch szklanek.',
                    'Schładzaj w lodówce przez co najmniej 2 godziny; przed podaniem udekoruj świeżymi borówkami.',
                ],
            ],

            // 20. Vegetarian, complete, milk + lactose, with image
            [
                'demo_key' => 'koktajl-banan-borowki-jogurt',
                'owner' => 'marek',
                'visibility' => 'public',
                'category_slug' => 'napoje',
                'title' => 'Koktajl bananowo-borówkowy na jogurcie greckim',
                'description' => 'Szybki, pożywny koktajl owocowo-białkowy na bazie jogurtu greckiego, mleka, banana i świeżych borówek.',
                'preparation_time_minutes' => 5,
                'servings' => 2,
                'tags' => ['Szybkie', 'Na słodko', 'Wysokobiałkowe'],
                'image' => 'koktajl-banan-borowki-jogurt.webp',
                'ingredients' => [
                    ['ingredient' => 'greek_yogurt', 'unit' => 'g', 'quantity' => '200'],
                    ['ingredient' => 'milk', 'unit' => 'cup_metric', 'quantity' => '1'],
                    ['ingredient' => 'banana', 'unit' => 'piece', 'quantity' => '1'],
                    ['ingredient' => 'blueberries', 'unit' => 'g', 'quantity' => '120'],
                ],
                'steps' => [
                    'Wrzuć do kielicha blendera obranego banana, borówki, jogurt grecki oraz mleko.',
                    'Zblenduj przez 40–60 sekund na gładki, puszysty koktajl i podawaj od razu po przygotowaniu.',
                ],
            ],

            // --- Private recipes (2 for Anna, 2 for Marek) for cookbook isolation & edge cases ---

            // 21. Anna private — Vegan, complete, peanuts + gluten may_contain, no image
            [
                'demo_key' => 'kulki-daktylowe-maslo-orzechowe',
                'owner' => 'anna',
                'visibility' => 'private',
                'category_slug' => 'przekaski',
                'title' => 'Kulki energetyczne z daktyli i masła orzechowego',
                'description' => 'Prywatny przepis na domowe kulki mocy z daktyli Medjool, masła z orzeszków ziemnych i płatków owsianych — świetne do testu alergii na orzeszki.',
                'preparation_time_minutes' => 15,
                'servings' => 4,
                'tags' => ['Na słodko', 'Bez pieczenia', 'Do pudełka'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'dates', 'unit' => 'piece', 'quantity' => '8', 'notes' => 'bez pestek'],
                    ['ingredient' => 'peanut_butter', 'unit' => 'tbsp', 'quantity' => '3'],
                    ['ingredient' => 'oats', 'unit' => 'g', 'quantity' => '80'],
                    ['ingredient' => 'cinnamon', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Zblenduj daktyle z masłem orzechowym na gęstą, kleistą pastę.',
                    'Dodaj płatki owsiane oraz cynamon i krótko zmiksuj do połączenia składników.',
                    'Uformuj wilgotnymi dłońmi 12 równych kulek i schłódź w lodówce przez 30 minut.',
                ],
            ],

            // 22. Anna private — Vegetarian, complete, tree_nuts + honey, no image
            [
                'demo_key' => 'pieczone-jablka-cynamon-miod',
                'owner' => 'anna',
                'visibility' => 'private',
                'category_slug' => 'desery',
                'title' => 'Pieczone jabłka z cynamonem, orzechami i miodem',
                'description' => 'Prywatny przepis na jesienny deser z wydrążonych jabłek nadziewanych posiekanymi orzechami włoskimi, cynamonem i miodem.',
                'preparation_time_minutes' => 35,
                'servings' => 2,
                'tags' => ['Na słodko', 'Z piekarnika'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'apple', 'unit' => 'piece', 'quantity' => '2'],
                    ['ingredient' => 'walnuts', 'unit' => 'g', 'quantity' => '30', 'notes' => 'posiekane'],
                    ['ingredient' => 'honey', 'unit' => 'tbsp', 'quantity' => '1.5'],
                    ['ingredient' => 'cinnamon', 'unit' => 'tsp', 'quantity' => '0.5'],
                ],
                'steps' => [
                    'Rozgrzej piekarnik do 180°C. Umyj jabłka i ostrożnie wydrąż gniazda nasienne, zostawiając dno w całości.',
                    'Wymieszaj posiekane orzechy włoskie z miodem i cynamonem, a następnie napełnij nadzieniem wydrążone jabłka.',
                    'Piecz w naczyniu żaroodpornym przez 25–30 minut do miękkości.',
                ],
            ],

            // 23. Marek private — UNKNOWN dietary classification + PARTIAL nutrition (homemade_herb_blend), no image
            [
                'demo_key' => 'papryka-faszerowana-ziola-domowe',
                'owner' => 'marek',
                'visibility' => 'private',
                'category_slug' => 'obiady',
                'title' => 'Papryka pieczona z ryżem i domową mieszanką ziół',
                'description' => 'Prywatny przepis roboczy z domową mieszanką ziół bez pełnych danych katalogowych — pozwala zweryfikować częściowe wartości odżywcze i nieznaną klasyfikację dietetyczną.',
                'preparation_time_minutes' => 45,
                'servings' => 2,
                'tags' => ['Z piekarnika', 'Roboczy'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'bell_pepper', 'unit' => 'piece', 'quantity' => '2', 'notes' => 'przekrojone na pół i oczyszczone'],
                    ['ingredient' => 'rice_white', 'unit' => 'g', 'quantity' => '120'],
                    ['ingredient' => 'tomato_canned', 'unit' => 'g', 'quantity' => '200'],
                    ['ingredient' => 'olive_oil', 'unit' => 'tbsp', 'quantity' => '1'],
                    ['ingredient' => 'homemade_herb_blend', 'unit' => 'g', 'quantity' => '5', 'notes' => 'autorska mieszanka suszonych ziół'],
                ],
                'steps' => [
                    'Podgotuj ryż przez 10 minut, a następnie wymieszaj go z pomidorami z puszki, oliwą i domową mieszanką ziół.',
                    'Napełnij połówki czerwonej papryki farszem i ułóż w naczyniu żaroodpornym.',
                    'Piecz pod przykryciem w 190°C przez 30 minut, aż papryka będzie miękka.',
                ],
            ],

            // 24. Marek private — UNAVAILABLE nutrition + UNKNOWN dietary classification, no image
            [
                'demo_key' => 'domowa-mieszanka-przypraw-korzenna',
                'owner' => 'marek',
                'visibility' => 'private',
                'category_slug' => 'przekaski',
                'title' => 'Domowa mieszanka przypraw ziołowo-korzennych',
                'description' => 'Prywatna notatka kulinarna na domową mieszankę przypraw — żaden składnik nie pozwala na pełne wyliczenie makroskładników, co prezentuje status unavailable w #48.',
                'preparation_time_minutes' => 5,
                'servings' => 4,
                'tags' => ['Szybkie', 'Roboczy'],
                'image' => null,
                'ingredients' => [
                    ['ingredient' => 'homemade_herb_blend', 'unit' => 'g', 'quantity' => '20'],
                    ['ingredient' => 'cinnamon', 'unit' => 'pinch', 'quantity' => '2'],
                    ['ingredient' => 'salt', 'unit' => 'pinch', 'quantity' => '3'],
                ],
                'steps' => [
                    'Wsyp domową mieszankę ziół, szczypty cynamonu i soli do suchego słoiczka.',
                    'Szczelnie zamknij i dokładnie potrząśnij, aby równomiernie wymieszać przyprawy.',
                ],
            ],
        ];
    }
}
