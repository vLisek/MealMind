# Podstawowy model danych (Core Data Model)

Dokument opisuje model danych użytkownika i profilu wprowadzony w Issue #22,
model sesji i refresh tokenów wprowadzony w Issue #23 oraz docelowy
model danych całego M02 (Core & Security).
Kontrakt bezpieczeństwa opisuje osobny dokument:
[security-contract.md](security-contract.md).

> **Stan implementacji.** Sekcje „Aktualny model” opisują schemat bazy
> danych zaimplementowany w migracjach z #22 i #23.
> Sekcja „Docelowy model M02” przedstawia zarówno istniejące encje,
> jak i planowane rozszerzenia oznaczone jako `PLANNED`.
> Implementacja tabel sesji, refresh tokenów i mechanizmu
> uwierzytelniania JWT w #23 została zakończona.

## Spis treści

1. [Użytkownik (`users`)](#użytkownik-users)
2. [Profil (`user_profiles`)](#profil-user_profiles)
3. [Aktualny diagram ERD](#aktualny-diagram-erd)
4. [Docelowy model M02](#docelowy-model-m02)
5. [Podział odpowiedzialności za migracje](#podział-odpowiedzialności-za-migracje)
6. [Fabryki i seedery](#fabryki-i-seedery)
7. [Decyzje i ograniczenia](#decyzje-i-ograniczenia)

## Użytkownik (`users`)

Tabela `users` została rozszerzona, a nie zastąpiona: istniejące kolumny
i identyfikator `BIGINT` zostały zachowane. Model: `App\Models\User`.

| Kolumna | Typ | Ograniczenia | Uwagi |
| --- | --- | --- | --- |
| `id` | BIGINT | PK, autoincrement | bez zmian (M01) |
| `name` | VARCHAR(255) | NOT NULL | bez zmian (M01) |
| `email` | VARCHAR(255) | NOT NULL, UNIQUE, `CHECK (email COLLATE "C" ~ '^[\x21-\x7E]+$' AND email COLLATE "C" !~ '[A-Z]')` | zawsze znormalizowany (ASCII, bez białych znaków i wielkich liter) |
| `email_verified_at` | TIMESTAMP | NULL | bez zmian (M01) |
| `password` | VARCHAR(255) | NOT NULL | hash (cast `hashed`) |
| `remember_token` | VARCHAR(100) | NULL | bez zmian (M01) |
| `role` | VARCHAR(20) | NOT NULL, DEFAULT `'user'`, `CHECK (role IN ('user','admin'))` | **nowe** |
| `auth_version` | BIGINT | NOT NULL, DEFAULT `0`, `CHECK (auth_version >= 0)` | **nowe** |
| `created_at`, `updated_at` | TIMESTAMP | NULL | bez zmian (M01) |

Nazwy ograniczeń: `users_role_check`, `users_auth_version_check`,
`users_email_normalized_check`, `users_email_unique`.

### Role

PHP Backed Enum `App\Enums\UserRole`:

| Wartość | Znaczenie |
| --- | --- |
| `user` | użytkownik standardowy — rola każdego nowo zarejestrowanego konta |
| `admin` | administrator; nie omija Policies (patrz [security-contract.md](security-contract.md#autoryzacja-24)) |

Rola jest chroniona na dwóch poziomach: rzutowaniem na enum w modelu
(`casts()`) oraz ograniczeniem `CHECK` w PostgreSQL. `User::isAdmin()` zwraca
`true` dla roli `admin`.

Rola **nie** jest nigdy nadawana automatycznie istniejącym kontom
(migracja ustawia wszystkim `user`), a użytkownik nie może jej zmienić samodzielnie.

### `auth_version`

Licznik unieważniania poświadczeń użytkownika (domyślnie `0`, nigdy ujemny).
Jest zwiększany przy zdarzeniach, które muszą unieważnić wszystkie wcześniej
wydane poświadczenia (m.in. reset hasła, aktywacja i dezaktywacja TOTP).
Sesje i wyzwania zapisują wartość `auth_version` z chwili utworzenia, a backend
przy każdym chronionym żądaniu porównuje ją z aktualną wartością w bazie.
Uzupełnia to kontrolę indywidualnych sesji (`auth_sessions`).

W #22 pole tylko istnieje i jest chronione; logikę inkrementacji i porównania
wdrażają #23, #25 i #26.

### Ochrona przed mass assignment i serializacją

- `#[Fillable(['name', 'email', 'password'])]` — `role` i `auth_version`
  **nie** są mass-assignable. Zmiana odbywa się wyłącznie jawnie w kodzie
  serwerowym (`forceFill`, stany fabryki).
- `#[Hidden(['password', 'remember_token', 'auth_version'])]` — pola poufne
  nie trafiają do `toArray()` / `toJson()`. `auth_version` jest wewnętrznym
  licznikiem i nigdy nie jest zwracany klientowi.
- `password` ma cast `hashed`. Wybór algorytmu (Argon2id) należy do #23.

### Normalizacja adresów e-mail

**Obsługiwany format adresu:** po normalizacji wyłącznie znaki ASCII
(`0x21`–`0x7E`): bez białych znaków, bez wielkich liter. Adresy
internacjonalizowane (znaki spoza ASCII w części lokalnej lub domenie) nie są
obsługiwane — domenę IDN należy podawać w postaci punycode (`xn--…`). Jest to
zgodne z domyślną regułą walidacji `email` w Laravelu, która nie przyjmuje
znaków spoza ASCII.

- **Aplikacja:** `User::normalizeEmail()` (używany przez mutator `email`)
  usuwa otaczające białe znaki — także Unicode (kategorie `\p{Z}`, `\s`,
  znaki sterujące `\p{Cc}` i formatujące `\p{Cf}`, np. NBSP, spacja
  ideograficzna, zero-width space, BOM) — i zamienia litery na małe
  (`mb_strtolower`).
- **Baza danych:** `CHECK (email COLLATE "C" ~ '^[\x21-\x7E]+$' AND email COLLATE "C" !~ '[A-Z]')`
  odrzuca zapisy omijające model. Ograniczenie jest celowo oparte na
  jawnych zakresach znaków, a nie na `lower()` / `btrim()`: te zależą od
  kolacji bazy i obcinają wyłącznie spacje, co rozjeżdżałoby się z regułą
  w PHP. Jawne `COLLATE "C"` gwarantuje, że dopasowanie wyrażeń regularnych
  nie zależy od kolacji bazy ani kolumny. Razem z istniejącym indeksem unikalnym daje to unikalność
  *znormalizowanych* adresów. Używane są wyłącznie wbudowane operatory
  PostgreSQL — projekt nie wprowadza własnych funkcji, procedur ani triggerów.
- **Adres spoza obsługiwanego formatu** (np. `Jörg@x.pl`) jest po stronie
  modelu normalizowany (`jörg@x.pl`), a następnie odrzucany przez bazę
  (SQLSTATE `23514`). Warstwa walidacji w #23 powinna zwracać
  `422 validation_failed` zanim zapis dotrze do bazy.
- **Migracja istniejących danych:** przed jakąkolwiek zmianą migracja
  normalizuje adresy w PHP i sprawdza (1) kolizje (np. `Ala@x.pl` i
  ` ala@x.pl`) oraz (2) adresy spoza obsługiwanego formatu. Jeżeli
  występuje którykolwiek przypadek, **przerywa się bez zmian w bazie**, a
  komunikat zawiera wyłącznie identyfikatory kont (nie adresy). Konta nie
  są usuwane ani scalane automatycznie — wymagają ręcznej decyzji.
- Zgodność reguły PHP w modelu i w migracji pilnuje test
  (`UserMigrationTest::test_migration_and_model_normalize_emails_identically`).

## Profil (`user_profiles`)

Relacja 1:1 z użytkownikiem. Model: `App\Models\UserProfile`
(klucz główny `user_id`, `$incrementing = false`).

| Kolumna | Typ | Ograniczenia |
| --- | --- | --- |
| `user_id` | BIGINT | PK, FK → `users.id` ON DELETE CASCADE |
| `diet_type` | VARCHAR(64) | NULL |
| `allergies` | JSONB | NOT NULL, DEFAULT `'[]'`, `CHECK (jsonb_typeof(allergies) = 'array')` |
| `intolerances` | JSONB | j.w. |
| `food_preferences` | JSONB | j.w. |
| `food_restrictions` | JSONB | j.w. |
| `nutrition_goal` | VARCHAR(64) | NULL |
| `daily_calorie_target` | INTEGER | NULL, `CHECK (daily_calorie_target > 0)` |
| `protein_target_g` | NUMERIC(8,2) | NULL, `CHECK (protein_target_g >= 0)` |
| `carbohydrate_target_g` | NUMERIC(8,2) | NULL, `CHECK (carbohydrate_target_g >= 0)` |
| `fat_target_g` | NUMERIC(8,2) | NULL, `CHECK (fat_target_g >= 0)` |
| `created_at`, `updated_at` | TIMESTAMPTZ | NOT NULL (bez wartości domyślnej w bazie — ustawia je Eloquent; bezpośrednie `INSERT` muszą je podać) |

- Unikalność 1:1 wynika z tego, że `user_id` jest kluczem głównym.
- Usunięcie użytkownika usuwa jego profil (`ON DELETE CASCADE`).
- Casty: kolekcje → `array`, `daily_calorie_target` → `integer`,
  cele makroskładników → `decimal:2`.
- `user_id` nie jest mass-assignable — ustawia go relacja
  (`$user->profile()->create([...])`).
- **Istniejący użytkownicy** otrzymują puste profile w tej samej migracji
  (`INSERT … SELECT … ON CONFLICT DO NOTHING` — idempotentnie, bez
  nadpisywania istniejących profili).
- Profil **nie** jest tworzony automatycznie przez observer. W #23
  rejestracja użytkownika i utworzenie profilu odbędą się w jednej transakcji.
- Walidacja domenowa, słowniki preferencji i endpointy profilu to zakres #30.

Wartości w tabelach czasowych: kolumny nowego profilu to `TIMESTAMPTZ`
(UTC). Historyczne kolumny `users` pozostają `TIMESTAMP` — migracje M01
nie są modyfikowane.

## Aktualny diagram ERD

Tylko encje zaimplementowane (stan po migracjach #22, #23 i #24).
Tabele `sessions`, `password_reset_tokens`, `cache*`, `jobs*`
pochodzą z M01 i są pominięte, poza `task_runs`,
która jest widoczna dla kontekstu.

```mermaid
erDiagram
    users ||--o| user_profiles : "1:1 (CASCADE)"
    users ||--o{ auth_sessions : "1:N (CASCADE)"
    auth_sessions ||--o{ auth_refresh_tokens : "1:N (CASCADE)"

    users {
        bigint id PK
        varchar name
        varchar email UK "znormalizowany, ASCII (CHECK)"
        timestamp email_verified_at
        varchar password
        varchar remember_token
        varchar role "user | admin (CHECK)"
        bigint auth_version "domyślnie 0, >= 0"
        timestamp created_at
        timestamp updated_at
    }

    user_profiles {
        bigint user_id PK, FK
        varchar diet_type
        jsonb allergies "tablica"
        jsonb intolerances "tablica"
        jsonb food_preferences "tablica"
        jsonb food_restrictions "tablica"
        varchar nutrition_goal
        int daily_calorie_target "> 0"
        numeric protein_target_g "≥ 0"
        numeric carbohydrate_target_g "≥ 0"
        numeric fat_target_g "≥ 0"
        timestamptz created_at "NOT NULL"
        timestamptz updated_at "NOT NULL"
    }

    auth_sessions {
        uuid id PK
        bigint user_id FK
        bigint auth_version
        timestamptz created_at
        timestamptz expires_at
        timestamptz last_refreshed_at
        timestamptz revoked_at
        varchar revocation_reason
    }

    auth_refresh_tokens {
        bigint id PK
        uuid session_id FK
        char64 token_hash UK "SHA-256"
        timestamptz created_at
        timestamptz used_at
    }

    task_runs {
        uuid id PK
        bigint user_id FK "NULL dla zadań historycznych (M01)"
        varchar status
        json payload
    }
```

## Zadania asynchroniczne (`task_runs`)

Tabela z M01 (`2026_12_03_200000_create_task_runs_table`) została
rozszerzona migracją `2026_12_06_100000_add_user_id_to_task_runs_table`
(#24). Migracja M01 nie była modyfikowana.

| Kolumna | Typ | Ograniczenia | Uwagi |
| --- | --- | --- | --- |
| `user_id` | BIGINT | NULL, FK → `users.id` ON DELETE CASCADE, indeks `task_runs_user_id_index` | **nowe (#24)**; właściciel zadania |

Pozostałe kolumny (`id` UUID, `status`, `payload`, `result`, `error_code`,
`error_message`, `attempts`, `started_at`, `finished_at`, `created_at`,
`updated_at`) są bez zmian.

- `user_id` jest **nullable**, bo historyczne zadania demonstracyjne z M01
  nie mają właściciela. Są zachowane w bazie, ale **nie są dostępne przez
  API — także dla administratora**.
- Każde nowe zadanie ma właściciela ustalonego z uwierzytelnionego
  użytkownika. Kolumna nie jest mass-assignable (`TaskRun` nie ma jej w
  `#[Fillable]`); ustawia ją relacja `User::taskRuns()->create(...)`.
- Usunięcie użytkownika usuwa jego zadania (`ON DELETE CASCADE`), spójnie z
  `auth_sessions` i `user_profiles`. Zadania bez właściciela nie są
  usuwane.
- `down()` migracji usuwa klucz obcy i kolumnę; dane zadań (poza
  właścicielem) zostają.
- Zasady autoryzacji: [security-contract.md](security-contract.md#autoryzacja-24).

## Tokeny resetowania hasła (`password_reset_tokens`)

Resetowanie hasła (#25) wykorzystuje istniejącą tabelę Laravel
utworzoną w M01 przez migrację `0001_01_01_000000_create_users_table`.
Nie wprowadzono zmian schematu ani dodatkowych migracji.

| Kolumna | Typ | Ograniczenia | Znaczenie |
| --- | --- | --- | --- |
| `email` | VARCHAR(255) | PK, NOT NULL | Znormalizowany adres e-mail użytkownika |
| `token` | VARCHAR(255) | NOT NULL | Hash Argon2id tokena resetującego |
| `created_at` | TIMESTAMP | NULL | Czas wygenerowania tokena |

- Klucz główny `email` zapewnia maksymalnie jeden rekord tokena
  resetującego dla danego adresu.
- Generowanie i weryfikacja tokenów wykorzystują Laravel Password Broker.
- Surowy token nie jest przechowywany w bazie ani w payloadzie kolejki.
- Token jest ważny przez 30 minut.
- Nowy token zastępuje poprzedni.
- Wykorzystany token jest usuwany w tej samej transakcji, która zmienia
  hasło i unieważnia sesje użytkownika.
- Blokada rekordu `users` serializuje operacje wydawania i wykorzystania
  tokenów dla tego samego konta.
- Wygasłe rekordy można usunąć poleceniem `auth:clear-resets users`.
- Tabela nie posiada klucza obcego do `users`. Przyszłe mechanizmy
  usuwania konta i zmiany adresu e-mail muszą uwzględniać usuwanie
  powiązanych tokenów.

Szczegóły mechanizmu opisuje
[security-contract.md](security-contract.md#resetowanie-hasła-25).

## Docelowy model M02

Poniższy diagram pokazuje docelowy model po zakończeniu M02.
Uwzględnia encje zaimplementowane w #22 i #23 oraz planowane
rozszerzenia. Encje oznaczone `PLANNED` nie są jeszcze częścią
istniejącego schematu. Szczegóły kolumn i zasad działania:
[security-contract.md](security-contract.md).

```mermaid
erDiagram
    users ||--o| user_profiles : "zaimplementowane (#22)"
    users ||--o{ auth_sessions : "zaimplementowane (#23)"
    auth_sessions ||--o{ auth_refresh_tokens : "zaimplementowane (#23)"
    users ||--o{ task_runs : "zaimplementowane (#24, nullable user_id)"
    users ||--o| user_two_factors : "PLANNED #26"
    users ||--o{ two_factor_recovery_codes : "PLANNED #26"
    users ||--o{ auth_challenges : "PLANNED #26"

    users {
        bigint id PK
        varchar email UK
        varchar role
        bigint auth_version
    }
    user_profiles {
        bigint user_id PK, FK
    }
    auth_sessions {
        uuid id PK "zaimplementowane (#23)"
        bigint user_id FK
        bigint auth_version
        timestamptz created_at
        timestamptz expires_at
        timestamptz last_refreshed_at
        timestamptz revoked_at
        varchar revocation_reason
    }
    auth_refresh_tokens {
        bigint id PK "zaimplementowane (#23)"
        uuid session_id FK
        char64 token_hash UK "SHA-256"
        timestamptz created_at
        timestamptz used_at
    }
    task_runs {
        uuid id PK "istnieje (M01)"
        bigint user_id FK "zaimplementowane (#24), nullable"
    }
    user_two_factors {
        bigint user_id PK, FK "PLANNED #26"
        text secret "zaszyfrowany"
        timestamptz setup_expires_at
        timestamptz confirmed_at
        bigint last_used_step
        timestamptz created_at
        timestamptz updated_at
    }
    two_factor_recovery_codes {
        bigint id PK "PLANNED #26"
        bigint user_id FK
        varchar code_hash
        timestamptz created_at
        timestamptz used_at
    }
    auth_challenges {
        uuid id PK "PLANNED #26"
        bigint user_id FK
        varchar token_hash UK
        bigint auth_version
        varchar purpose "two_factor_login"
        int attempts
        timestamptz created_at
        timestamptz expires_at
        timestamptz consumed_at
    }
```

W #23 zaimplementowano częściowy indeks unikalny
`auth_refresh_tokens_one_unused_per_session`, gwarantujący maksymalnie
jeden niewykorzystany refresh token na sesję
(`UNIQUE (session_id) WHERE used_at IS NULL`).

Poprawność działania indeksu została potwierdzona testami automatycznymi
w `AuthSessionTest`.

Uwaga terminologiczna: istniejąca tabela `sessions` (M01) to sesje webowe
Laravela (`SESSION_DRIVER=database`) i **nie** ma związku z `auth_sessions`
z kontraktu JWT.

## Podział odpowiedzialności za migracje

| Issue | Osoba | Migracje |
| --- | --- | --- |
| #22 | Oliwier | `users` (`role`, `auth_version`, normalizacja e-mail), `user_profiles` — **zaimplementowane** |
| #23 | Filip | `auth_sessions`, `auth_refresh_tokens` — **zaimplementowane** |
| #24 | Oliwier | `task_runs.user_id` (nullable, FK, ON DELETE CASCADE) — **zaimplementowane** |
| #25 | Filip | `password_reset_tokens` (istniejąca tabela M01, bez zmian schematu) — **zaimplementowane** |
| #26 | Oliwier | `user_two_factors`, `two_factor_recovery_codes`, `auth_challenges` |

Migracji M01 się nie modyfikuje — zmiany schematu to zawsze nowe migracje.
Każda migracja zawiera działające `down()`.

## Fabryki i seedery

### Fabryki (testy)

```php
User::factory()->create();                    // zwykły użytkownik, e-mail zweryfikowany
User::factory()->unverified()->create();      // e-mail niezweryfikowany
User::factory()->admin()->create();           // role = admin
User::factory()->withProfile()->create();     // użytkownik + profil
User::factory()->admin()->withProfile()->create();

UserProfile::factory()->create();             // profil z przykładowymi wartościami (+ nowy użytkownik)
UserProfile::factory()->empty()->create();    // profil z samymi wartościami domyślnymi
UserProfile::factory()->for($user)->create(); // profil istniejącego użytkownika
```

`role` i `auth_version` ustawiają stany fabryki (nie mass assignment).
Domyślne hasło fabryki to wartość testowa; fabryki nie służą do danych
produkcyjnych.

### `DevelopmentUserSeeder`

Tworzy lokalne konta deweloperskie: administratora (`admin@mealmind.local`)
i zwykłego użytkownika (`user@mealmind.local`), każde z pustym profilem.

Zasady bezpieczeństwa:

- uruchamiany **wyłącznie jawnie** (`--class=DevelopmentUserSeeder`) — nie jest wywoływany z `DatabaseSeeder`,
- działa **tylko** gdy `APP_ENV=local` (w innym środowisku rzuca wyjątek),
- hasło pochodzi ze zmiennej `DEV_SEED_PASSWORD`; brak zmiennej = błąd;
  hasło nie jest nigdzie zapisywane ani wypisywane,
- **nie modyfikuje istniejących kont** i nie nadaje im roli administratora
  (istniejący adres jest pomijany z ostrzeżeniem).

#### Uruchomienie w Dockerze

Kontener backendu **nie** czyta `backend/.env` z hosta (Docker Compose
montuje tylko wybrane katalogi i przekazuje jawnie wymienione zmienne), a
`docker-compose.yaml` nie przekazuje `DEV_SEED_PASSWORD`. Hasło przekazujemy
więc jednorazowo z zmiennej środowiskowej bieżącej sesji PowerShella —
bez zapisywania go w plikach i bez wpisywania wartości w linii poleceń
(`-e NAZWA` bez wartości kopiuje zmienną z hosta):

```powershell
$env:DEV_SEED_PASSWORD = Read-Host "Hasło kont deweloperskich"
```

```powershell
docker compose exec -e DEV_SEED_PASSWORD backend php artisan db:seed --class=DevelopmentUserSeeder
```

```powershell
Remove-Item Env:DEV_SEED_PASSWORD
```

Hasło powinno spełniać docelową politykę (15–128 znaków). Seeder tworzy
konta tylko wtedy, gdy ich nie ma — ponowne uruchomienie pomija istniejące
adresy i nie zmienia ich hasła ani roli.

Zweryfikowane uruchomienie: bez zmiennej i przy `APP_ENV=production` seeder
kończy się błędem (kod wyjścia 1); w `local` tworzy konto `admin` i `user`,
każde z profilem i hashem hasła.

#### `DatabaseSeeder`

`DatabaseSeeder` tworzy `test@example.com` jako zwykłego użytkownika **wraz
z profilem wypełnionym przykładowymi danymi** (`UserProfileFactory`, np.
losowy typ diety i cele żywieniowe — to nie jest profil pusty) i nigdy nie
tworzy administratorów. Puste profile tworzy wyłącznie migracja dla
istniejących kont oraz `DevelopmentUserSeeder`.

## Decyzje i ograniczenia

- Nie używamy własnych procedur składowanych, funkcji ani triggerów.
  Ograniczenia integralności to `CHECK`, `UNIQUE`, `PRIMARY KEY` i `FOREIGN KEY`.
  Test automatyczny sprawdza brak funkcji i triggerów w schemacie `public`.
- Normalizacja e-mail jest deterministyczna: reguła w PHP i `CHECK` w
  PostgreSQL opisują ten sam, jawny format (ASCII bez białych znaków i
  wielkich liter) i nie zależą od kolacji bazy — patrz
  [Normalizacja adresów e-mail](#normalizacja-adresów-e-mail).
- Schemat nie zawiera jeszcze struktur Meal Planner, Recipes ani ML
  (poza zakresem #22).
- `down()` migracji `users` nie przywraca pierwotnej postaci adresów
  e-mail (normalizacja jest jednokierunkowa).
- Kolumny `created_at` / `updated_at` w `user_profiles` są `NOT NULL` bez
  wartości domyślnej w bazie; bezpośrednie `INSERT` (poza Eloquent) muszą je
  podać.
