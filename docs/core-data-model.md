# Podstawowy model danych (Core Data Model)

Dokument opisuje model danych użytkownika i profilu wprowadzony w Issue #22
(M02 — Core & Security) oraz docelowy model danych całego M02.
Kontrakt bezpieczeństwa opisuje osobny dokument:
[security-contract.md](security-contract.md).

> **Stan implementacji.** Sekcje „Aktualny model” opisują to, co jest
> zaimplementowane w migracjach z #22. Sekcja „Docelowy model M02” opisuje
> encje, które pojawią się dopiero w kolejnych Issues — są one wyraźnie
> oznaczone jako niezaimplementowane.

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
| `email` | VARCHAR(255) | NOT NULL, UNIQUE, `CHECK (email = lower(btrim(email)))` | zawsze znormalizowany |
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
- `#[Hidden(['password', 'remember_token'])]` — pola poufne nie trafiają
  do `toArray()` / `toJson()`.
- `password` ma cast `hashed`. Wybór algorytmu (Argon2id) należy do #23.

### Normalizacja adresów e-mail

- **Aplikacja:** mutator `email` w `User` usuwa otaczające białe znaki
  i zamienia litery na małe (`mb_strtolower(trim())`).
- **Baza danych:** `CHECK (email = lower(btrim(email)))` odrzuca zapisy
  omijające model. Razem z istniejącym indeksem unikalnym oznacza to
  unikalność *znormalizowanych* adresów. Używane są wyłącznie wbudowane
  funkcje PostgreSQL — projekt nie wprowadza własnych funkcji, procedur
  ani triggerów.
- **Migracja istniejących danych:** przed normalizacją migracja sprawdza
  kolizje (np. `Ala@x.pl` i `ala@x.pl`). Jeżeli istnieją, **przerywa się
  przed jakąkolwiek zmianą**, a komunikat zawiera wyłącznie identyfikatory
  kont. Konta nie są usuwane ani scalane automatycznie — wymagają ręcznej
  decyzji.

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
| `created_at`, `updated_at` | TIMESTAMPTZ | — |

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

Tylko encje zaimplementowane (stan po #22). Tabele `sessions`,
`password_reset_tokens`, `cache*`, `jobs*` pochodzą z M01 i są pominięte,
poza `task_runs`, która jest widoczna dla kontekstu.

```mermaid
erDiagram
    users ||--o| user_profiles : "1:1 (CASCADE)"

    users {
        bigint id PK
        varchar name
        varchar email UK "znormalizowany (CHECK)"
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
        timestamptz created_at
        timestamptz updated_at
    }

    task_runs {
        uuid id PK
        varchar status
        json payload
    }
```

`task_runs` (M01) nie ma jeszcze powiązania z użytkownikiem — dodaje je #24.

## Docelowy model M02

Poniższy diagram pokazuje model po zakończeniu M02. Encje oznaczone
`PLANNED` **nie są jeszcze zaimplementowane** — to uzgodniony kontrakt,
a nie istniejący schemat. Szczegóły kolumn i zasad działania:
[security-contract.md](security-contract.md).

```mermaid
erDiagram
    users ||--o| user_profiles : "zaimplementowane (#22)"
    users ||--o{ auth_sessions : "PLANNED #23"
    auth_sessions ||--o{ auth_refresh_tokens : "PLANNED #23"
    users ||--o{ task_runs : "PLANNED #24 (nullable user_id)"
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
        uuid id PK "PLANNED #23"
        bigint user_id FK
        bigint auth_version
        timestamptz created_at
        timestamptz expires_at
        timestamptz last_refreshed_at
        timestamptz revoked_at
        varchar revocation_reason
    }
    auth_refresh_tokens {
        bigint id PK "PLANNED #23"
        uuid session_id FK
        char64 token_hash UK "SHA-256"
        timestamptz created_at
        timestamptz used_at
    }
    task_runs {
        uuid id PK "istnieje (M01)"
        bigint user_id FK "PLANNED #24, nullable"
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

Dodatkowo #23 doda częściowy indeks unikalny gwarantujący maksymalnie jeden
niewykorzystany refresh token na sesję
(`UNIQUE (session_id) WHERE used_at IS NULL`).

Uwaga terminologiczna: istniejąca tabela `sessions` (M01) to sesje webowe
Laravela (`SESSION_DRIVER=database`) i **nie** ma związku z `auth_sessions`
z kontraktu JWT.

## Podział odpowiedzialności za migracje

| Issue | Osoba | Migracje |
| --- | --- | --- |
| #22 | Oliwier | `users` (`role`, `auth_version`, normalizacja e-mail), `user_profiles` — **zaimplementowane** |
| #23 | Filip | `auth_sessions`, `auth_refresh_tokens` |
| #24 | Oliwier | `task_runs.user_id` (nullable, FK) |
| #25 | Filip | reset hasła korzysta z istniejącej `password_reset_tokens` (bez nowych tabel w kontrakcie) |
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

- uruchamiany **wyłącznie jawnie** — nie jest wywoływany z `DatabaseSeeder`,
- działa **tylko** gdy `APP_ENV=local` (w innym środowisku rzuca wyjątek),
- hasło pochodzi ze zmiennej `DEV_SEED_PASSWORD`; brak zmiennej = błąd;
  hasło nie jest nigdzie zapisywane ani wypisywane,
- **nie modyfikuje istniejących kont** i nie nadaje im roli administratora
  (istniejący adres jest pomijany z ostrzeżeniem).

Użycie:

1. W lokalnym, niecommitowanym `backend/.env` ustaw `DEV_SEED_PASSWORD`
   (wartość znana tylko Tobie; `backend/.env.example` zawiera pustą zmienną).
2. Uruchom:

```bash
docker compose exec backend php artisan db:seed --class=DevelopmentUserSeeder
```

`DatabaseSeeder` pozostaje bez zmian (tworzy `test@example.com` jako zwykłego
użytkownika) i nigdy nie tworzy administratorów.

## Decyzje i ograniczenia

- Nie używamy własnych procedur składowanych, funkcji ani triggerów.
  Ograniczenia integralności to `CHECK`, `UNIQUE`, `PRIMARY KEY` i `FOREIGN KEY`.
  Test automatyczny sprawdza brak funkcji i triggerów w schemacie `public`.
- `lower()` w PostgreSQL zależy od kolacji bazy, a `mb_strtolower()` w PHP
  od Unicode; dla adresów ASCII wyniki są zgodne. Dla znaków spoza ASCII
  możliwe jest odrzucenie zapisu przez `CHECK` — to świadomy kompromis
  na rzecz spójności danych.
- Schemat nie zawiera jeszcze struktur Meal Planner, Recipes ani ML
  (poza zakresem #22).
- `down()` migracji `users` nie przywraca pierwotnej wielkości liter
  adresów e-mail (normalizacja jest jednokierunkowa).
