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
- automatyczne dołączanie `Authorization: Bearer <token>`,
  `credentials: 'include'` oraz nagłówka `X-MealMind-CSRF: 1`
  dla endpointów korzystających z refresh cookie,
- odczyt nagłówków `Retry-After` (dla HTTP 429) oraz
  `WWW-Authenticate` (dla HTTP 401),
- walidacja kształtu pola `data` dla konkretnego wywołania (samo
  wystąpienie klucza `data` w odpowiedzi nie jest uznawane za
  dowód poprawności jego zawartości),
- klasyfikacja błędów na pięć rodzajów: `network_error`,
  `request_timeout`, `request_aborted`, `invalid_response`
  oraz `api_error`.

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
- **Odtwarzanie sesji i koordynacja kart:** przy starcie aplikacja
  wykonuje jednorazowy bootstrap (`POST /api/auth/refresh` →
  `GET /api/auth/me`) odporny na podwójne montowanie w React
  StrictMode. Odświeżanie tokena jest deduplikowane w obrębie
  karty (single-flight) i synchronizowane pomiędzy kartami przez
  Web Locks API (`mealmind.auth.refresh`) oraz `BroadcastChannel`
  (`mealmind.auth`), co ogranicza ryzyko równoczesnego użycia tego
  samego refresh tokena (`refresh_token_reused`) oraz propaguje
  wylogowanie między kartami.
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
  podstawie `error.code`, statusu HTTP, `Retry-After` i `error.details`.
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
    TOTP po ponownym uwierzytelnieniu,
  - `/admin` (`AdminView`) — podstawowa chroniona trasa dla roli
    administratora.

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
oczekiwanie przyciskiem „Przerwij oczekiwanie”. Polling zawsze
zatrzymuje się przy odmontowaniu komponentu, rozpoczęciu nowego
zadania lub osiągnięciu stanu końcowego (`AbortController`).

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
