# MealMind — Frontend

Aplikacja SPA (Single Page Application) projektu MealMind
zbudowana w oparciu o React, TypeScript oraz Vite.

## Wymagania

- Node.js 26 LTS.
- npm.

Podczas korzystania z Docker Compose środowisko Node.js
i zależności są przygotowywane wewnątrz obrazu Docker.

Lokalna instalacja Node.js i npm nie jest wymagana.

## Uruchomienie w Dockerze

Pierwszą inicjalizację projektu należy wykonać zgodnie
z głównym [README.md](../README.md).

```bash
docker compose up -d
```

Frontend jest dostępny pod adresem:

http://localhost:5173

Podgląd logów:

```bash
docker compose logs -f frontend
```

## Konfiguracja środowiska

Docker Compose przekazuje konfigurację z głównego pliku `.env`.

| Zmienna             | Przykładowa wartość         |
| ------------------- | --------------------------- |
| `VITE_APP_NAME`     | `MealMind`                  |
| `VITE_API_BASE_URL` | `http://localhost:8000/api` |

Zmienne z prefiksem `VITE_` są dostępne w przeglądarce
i nie mogą zawierać poufnych danych.

Plik `frontend/.env.example` pozostaje wzorcem konfiguracji
na potrzeby uruchamiania aplikacji poza Dockerem.

## Komunikacja z backendem

`src/services/apiClient.ts` to wspólny klient HTTP oparty
o natywne `fetch` (bez dodatkowych bibliotek typu Axios),
współdzielony przez wszystkie wywołania API.

Charakterystyka klienta:

- obsługa metod `GET`, `POST`, `PATCH` oraz `DELETE` (w tym
  przesyłanie treści JSON w `DELETE /api/auth/2fa`),
- limit czasu żądania (domyślnie 10 s) realizowany przez
  `AbortController` — obejmuje też odczyt treści odpowiedzi, nie
  tylko oczekiwanie na nagłówki,
- opcjonalny zewnętrzny `AbortSignal` pozwala anulować żądanie
  niezależnie od timeoutu (np. przy pollingu statusu zadań),
- brak automatycznych ponowień dla błędów sieciowych i timeoutów;
  dla żądań chronionych (`auth: 'bearer'`) obsługiwane jest
  wyłącznie pojedyncze, kontrolowane ponowienie po odświeżeniu
  access tokena JWT (z wyłączeniem błędów ponownego
  uwierzytelnienia, np. `invalid_credentials` czy
  `invalid_two_factor_code`),
- izolacja chronionych żądań według generacji sesji (`sessionEpoch`):
  klient sprawdza aktualność generacji po pierwotnej odpowiedzi,
  przed i po odświeżeniu JWT, przed ponowieniem żądania, po
  odpowiedzi na ponowione żądanie oraz przed wywołaniem
  `onSessionInvalidated`. Jeżeli w międzyczasie zmieniła się sesja,
  odpowiedź (również HTTP 200 lub opóźnione `401`/`session_revoked`)
  zostaje odrzucona jako `request_aborted` i nigdy nie trafia do UI
  ani nie unieważnia nowej sesji,
- automatyczne dołączanie `Authorization: Bearer <token>`,
  `credentials: 'include'` oraz nagłówka `X-MealMind-CSRF: 1`
  dla endpointów korzystających z refresh cookie,
- odczyt nagłówków `Retry-After` (dla HTTP 429) oraz
  `WWW-Authenticate` (dla HTTP 401),
- walidacja kształtu pola `data` dla konkretnego wywołania (samo
  wystąpienie klucza `data` w odpowiedzi nie jest uznawane za
  dowód poprawności jego zawartości),
- klasyfikacja błędów na sześć rodzajów: `network_error`,
  `request_timeout`, `request_aborted`, `invalid_response`,
  `api_error` oraz `auth_coordination_error` (błąd lub brak
  mechanizmu koordynacji odnawiania sesji między kartami).

Pełny opis kontraktu komunikacji i bezpieczeństwa znajduje się w
[docs/service-communication.md](../docs/service-communication.md),
[docs/security-contract.md](../docs/security-contract.md) oraz
[docs/openapi.md](../docs/openapi.md).

Na stronie głównej aplikacji (`src/views/HomeView.tsx`) znajduje
się przycisk „Sprawdź połączenie z backendem”, wykorzystujący
demonstracyjny endpoint `GET /api/status` do weryfikacji
komunikacji frontend–backend.

## Uwierzytelnianie, sesje i TOTP

Moduł `src/auth/` odpowiada za zarządzanie sesją, ochronę tras,
walidację formularzy i polską lokalizację błędów API zgodnie z
[kontraktem bezpieczeństwa](../docs/security-contract.md):

- **Przechowywanie tokenów:** access JWT oraz `challenge_token`
  drugiego etapu logowania są przechowywane wyłącznie w pamięci
  aplikacji (`src/auth/authCoordinator.ts`) — nigdy nie trafiają
  do `localStorage`, `sessionStorage` ani parametrów URL. Refresh
  token pozostaje wyłącznie w ciasteczku HttpOnly
  (`mealmind_refresh`).
- **Generacja sesji (`sessionEpoch` i `sessionId`):** każda zmiana
  kontekstu sesji (logowanie, ponowne logowanie tego samego
  użytkownika, zmiana konta, wylogowanie, unieważnienie sesji,
  operacje bezpieczeństwa unieważniające sesję oraz przełączenie
  sesji z innej karty) zwiększa monotoniczny licznik `sessionEpoch`.
  Identyfikator sesji (`sessionId`) odczytywany jest z claimu `sid`
  w payloadzie access JWT (wyłącznie na potrzeby korelacji sesji
  między kartami, nie do autoryzacji), dzięki czemu karty otwarte
  po wcześniejszym zalogowaniu spójnie identyfikują tę samą sesję
  backendową. Zwykłe odnowienie access JWT w obrębie tej samej sesji
  nie zmienia `sessionEpoch` ani `sessionId`. Jeżeli odpowiedź
  `POST /api/auth/refresh` zwróci JWT należący do innego `sid` niż
  bieżący kontekst karty, token zostaje odrzucony, stare żądanie nie
  jest ponawiane, a lokalna sesja jest czyszczona bez unieważniania
  nowej sesji.
- **Odtwarzanie sesji i koordynacja między kartami (fail-closed):**
  przy starcie aplikacja wykonuje jednorazowy bootstrap
  (`POST /api/auth/refresh` → `GET /api/auth/me`) odporny na
  podwójne montowanie w React StrictMode. Odświeżanie tokena jest
  deduplikowane w obrębie tej samej generacji sesji (single-flight)
  i serializowane pomiędzy kartami przez Web Locks API
  (`mealmind.auth.refresh`), razem z operacjami modyfikującymi
  wspólne ciasteczko refresh (`login`, `verifyTwoFactor`, `logout`).
  Operacja wylogowania (`logout`) weryfikuje aktualność
  `sessionEpoch` po uzyskaniu blokady `mealmind.auth.refresh`
  (zanim wyśle `POST /api/auth/logout`) oraz działa w trybie
  fail-closed — przy błędzie lub braku blokady nie wysyła
  nieskoordynowanego żądania wylogowania i informuje użytkownika, że
  zakończono sesję wyłącznie lokalnie. Komunikaty `BroadcastChannel`
  (`mealmind.auth`: `session_refreshed`, `session_established`,
  `logged_out`) przenoszą `sessionId` i znacznik czasu, dzięki czemu
  opóźnione komunikaty poprzedniej sesji nie nadpisują tokena ani
  nie wylogowują nowego użytkownika.
- **Zachowanie bez Web Locks API lub BroadcastChannel i ograniczenia
  kompatybilności:** mechanizm odnawiania sesji działa w trybie
  **fail-closed** — jeżeli przeglądarka nie udostępnia Web Locks API
  lub uzyskanie blokady zakończy się błędem, aplikacja nie wysyła
  niekoordynowanego żądania `POST /api/auth/refresh` (aby nie
  doprowadzić do fałszywego wykrycia ponownego użycia refresh tokena
  `refresh_token_reused`), zwraca typowany błąd
  `auth_coordination_error` i prezentuje czytelny polski komunikat.
  W takim środowisku przywracanie sesji po odświeżeniu strony oraz
  automatyczne odnawianie wygasłego JWT są niedostępne (wymagane
  jest ponowne logowanie lub użycie nowoczesnej przeglądarki
  wspierającej Web Locks API w bezpiecznym kontekście). Brak lub
  awaria `BroadcastChannel` są obsługiwane bez błędów wykonania —
  pojedyncza karta działa poprawnie, lecz synchronizacja wylogowania
  i nowych tokenów między kartami jest wtedy ograniczona do kolejnej
  weryfikacji po stronie backendu.
- **Strażnicy tras i przekierowania (`src/auth/RouteGuards.tsx`,
  `src/auth/redirect.ts`):** `RequireAuth`, `RequireAdmin`,
  `RequireGuest` i `RequireTwoFactorChallenge` wstrzymują decyzję
  do zakończenia inicjalizacji sesji, zapamiętują docelową ścieżkę
  i dopuszczają wyłącznie bezpieczne przekierowania wewnętrzne.
  Użytkownik bez roli `admin` na trasie `/admin` otrzymuje widok
  `403` (`src/views/ForbiddenView.tsx`); właściwą autoryzację
  egzekwuje backend Laravel.
- **Walidacja i komunikaty (`src/auth/validation.ts`,
  `src/auth/errorMessages.ts`):** formularze korzystają z własnej
  walidacji (`noValidate`), nie przycinają haseł (nowe hasła:
  15–128 znaków, bez sztucznych wymagań znaków specjalnych),
  a komunikaty błędów są mapowane na język polski wyłącznie na
  podstawie `error.kind`, `error.code`, statusu HTTP, `Retry-After`
  i `error.details`.
- **Widoki uwierzytelniania:**
  - `/register` (`RegisterView`) — rejestracja bez automatycznego
    logowania,
  - `/login` (`LoginView`) — logowanie jedno- i dwuetapowe,
  - `/login/2fa` (`TwoFactorVerifyView`) — drugi etap z kodem TOTP
    (6 cyfr, z zachowaniem wiodących zer) lub kodem odzyskiwania,
  - `/forgot-password` (`ForgotPasswordView`) — inicjowanie resetu
    hasła z neutralnym komunikatem,
  - `/reset-password` (`ResetPasswordView`) — odczyt parametrów
    z fragmentu URL `#token=...&email=...`, natychmiastowe
    wyczyszczenie fragmentu z adresu przeglądarki i wyczyszczenie
    lokalnej sesji po zmianie hasła,
  - `/security/2fa` (`TwoFactorSettingsView`) — konfiguracja TOTP
    z lokalnym generowaniem kodu QR (`qrcode.react`, bez zapytań
    zewnętrznych), jednorazowa prezentacja 10 kodów odzyskiwania
    przed ponownym logowaniem, regeneracja kodów oraz dezaktywacja
    TOTP po ponownym uwierzytelnieniu. Poufny stan widoku (aktualne
    hasła, sekret TOTP, kod QR, kody potwierdzające, formularze
    ponownego uwierzytelniania i kody odzyskiwania) jest powiązany
    z aktywną generacją sesji (`suspendedFromEpoch ?? sessionEpoch`),
    więc zmiana sesji natychmiast czyści dane poprzedniego
    użytkownika i odrzuca opóźnione odpowiedzi, zachowując przy tym
    jednorazową prezentację 10 kodów po aktywacji TOTP bez ryzyka
    wylogowania nowej sesji w cleanupie,
  - `/admin` (`AdminView`) — podstawowa chroniona trasa dla roli
    administratora.

## Profil użytkownika i preferencje żywieniowe (#30)

Chroniona trasa `/profile` (`src/views/ProfileView.tsx`, dostępna w
nawigacji zalogowanego użytkownika oraz administratora pod pozycją
„Profil”) umożliwia zarządzanie podstawowymi danymi konta i
preferencjami żywieniowymi:

- **Integracja z API:** `getProfile()` oraz `updateProfile()` w
  `src/services/apiClient.ts` korzystają z istniejącego mechanizmu
  Bearer JWT, pojedynczego ponowienia po odnowieniu tokena i walidacji
  kształtu odpowiedzi (`UserProfilePayload` z typami z
  `src/types/api.ts`).
- **Zarządzanie stanem i minimalny `PATCH`:** formularz używa własnej
  walidacji (`noValidate`, `src/profile/profilePreferences.ts`) spójnej z
  walidacją backendu (w tym obsługi polskiego przecinka dziesiętnego i
  rozróżnienia pustego pola `null` od jawnego `0 g`). Podczas zapisu
  przesyłane są wyłącznie pola zmienione względem ostatniego stanu z
  serwera; po zapisie stan jest aktualizowany z odpowiedzi API, a zmiana
  nazwy użytkownika odświeża nagłówek aplikacji przez `auth.refreshUser()`.
  Przycisk „Anuluj zmiany” przywraca ostatni zapisany stan, a nieudany
  zapis zachowuje wersję roboczą użytkownika do ponowienia.
- **Preferencje i cele:** rodzaj diety i cel żywieniowy obsługują wybór
  słownikowy z opcją wyczyszczenia; alergie, nietolerancje, preferencje i
  ograniczenia żywieniowe realizuje współdzielony komponent
  `src/components/PreferenceCollectionField.tsx` (sugerowane chipy,
  dodawanie własnych pozycji, usuwanie pojedynczych pozycji i czyszczenie
  całej listy).
- **Izolacja danych pomiędzy sesjami:** zawartość widoku jest montowana z
  `key={profile-session-${auth.sessionEpoch}}`, a żądanie pobierania
  profilu korzysta z `AbortController` i weryfikacji epoki sesji. Zmiana
  lub zakończenie sesji natychmiast usuwa dane poprzedniego użytkownika
  oraz niezapisane zmiany i odrzuca opóźnione odpowiedzi; zwykłe
  odnowienie access JWT w tej samej sesji nie resetuje formularza. Dane
  profilu nie są zapisywane w `localStorage` ani `sessionStorage`.

## Katalog produktów (#45)

Administrator zarządza katalogiem pod `/admin/ingredients` (lista, szczegóły,
dodawanie, edycja, usuwanie). Klient API: `src/services/ingredientsApi.ts`,
logika formularza i współdzielone elementy: `src/ingredients/`. Kontrakt
endpointów: [docs/ingredient-catalog.md](../docs/ingredient-catalog.md).

## Zadanie asynchroniczne (demo)

Sekcja „Zadanie asynchroniczne (demo)” na stronie głównej demonstruje
uwierzytelniony cykl zadania obsługiwanego przez kolejkę Laravel
i usługę Python: niezalogowany użytkownik widzi informację o wymogu
logowania oraz linki do `/login` i `/register`. Po zalogowaniu
formularz wysyła wiadomość przez `createTask()` (`POST /api/tasks`
z nagłówkiem `Authorization: Bearer`), a hook
`src/hooks/useTaskPolling.ts` odpytuje `getTask()`
(`GET /api/tasks/{id}`) co ok. 1 s, aż zadanie osiągnie stan
`succeeded`/`failed`, upłynie limit 120 s lub użytkownik przerwie
oczekiwanie przyciskiem „Przerwij oczekiwanie”.

Cykl życia komponentu formularza i pollingu jest powiązany z
`sessionEpoch` (przez `key`), dzięki czemu wylogowanie, zmiana
użytkownika (także w innej karcie) lub ponowne zalogowanie
natychmiast anulują trwające żądania i timery (`AbortController`)
oraz czyszczą wiadomość, wynik i komunikaty błędów poprzedniej
sesji. Zwykłe odnowienie access JWT w tej samej sesji nie przerywa
działającego zadania.

## Automatyczne odświeżanie kodu

Katalog `frontend/src` jest montowany w kontenerze za pomocą
bind mount.

Vite wykorzystuje Hot Module Replacement (HMR), dzięki czemu
zmiany kodu są automatycznie widoczne w przeglądarce.

Zależności npm pozostają wewnątrz obrazu Docker.

## Application Shell, Design System i system motywów

Wspólny szkielet aplikacji (Application Shell) obejmuje:

- `src/components/AppLayout.tsx` — nagłówek, główną nawigację desktopową
  i rozwijaną nawigację mobilną, link pomijający nawigację, przełącznik
  motywu oraz stopkę,
- `src/components/AuthHeaderControls.tsx` — prezentację tożsamości
  zalogowanego użytkownika i przycisk wylogowania w nagłówku
  desktopowym oraz w stopce nawigacji mobilnej,
- `src/layouts/PublicLayout.tsx` i `src/layouts/ProtectedLayout.tsx` —
  layouty zintegrowane z `AuthProvider` i nawigacją dostosowaną do stanu
  sesji oraz roli (w tym wariant `contentWidth="narrow"` dla formularzy
  uwierzytelniania),
- `src/components/ui/` — zestaw współdzielonych komponentów (`Button`, `Input`,
  `Textarea`, `Checkbox`, `FormField`, `Card`, `Alert`, `Spinner`,
  `LoadingState`, `ErrorState`, `EmptyState`),
- `src/theme/` i `src/components/ThemeSwitcher.tsx` — obsługa motywów `light`,
  `dark` i `system` (domyślnie `system` na podstawie `prefers-color-scheme`,
  zapis w `localStorage` pod kluczem `mealmind.theme`, ustawianie `data-theme`
  i `color-scheme` oraz skrypt startowy w `index.html` ograniczający migotanie).

Szczegółowa dokumentacja tokenów CSS, palety kolorów, breakpointów, komponentów
i zasad dostępności znajduje się w
[docs/design-system.md](../docs/design-system.md).

## Testy i jakość kodu

```bash
docker compose exec frontend npm test
docker compose exec frontend npm run lint
docker compose exec frontend npm run format:check
```

## Budowanie aplikacji

Weryfikacja kompilacji TypeScript i budowania aplikacji:

```bash
docker compose exec frontend npm run build
```

Po zmianie zależności lub konfiguracji budowania należy
przebudować obraz frontendu:

```bash
docker compose up -d --build frontend
```

## Uruchomienie poza Dockerem

W katalogu `frontend/` przygotuj lokalny plik `.env`
na podstawie `.env.example`, a następnie wykonaj:

```bash
npm ci
npm run dev
```

Nie należy commitować lokalnych plików `.env`,
katalogu `node_modules` ani wyników budowania aplikacji.
