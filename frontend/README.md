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

- limit czasu żądania (domyślnie 10 s) realizowany przez
  `AbortController` — obejmuje też odczyt treści odpowiedzi, nie
  tylko oczekiwanie na nagłówki,
- opcjonalny zewnętrzny `AbortSignal` pozwala anulować żądanie
  niezależnie od timeoutu (np. przy pollingu statusu zadań),
- brak automatycznych ponowień żądań — w szczególności żądania
  `POST` nigdy nie są ponawiane automatycznie, aby uniknąć
  przypadkowego powielenia akcji,
- walidacja kształtu pola `data` dla konkretnego wywołania (samo
  wystąpienie klucza `data` w odpowiedzi nie jest uznawane za
  dowód poprawności jego zawartości),
- klasyfikacja błędów na pięć rodzajów: `network_error`
  (żądanie nie dotarło do serwera), `request_timeout`
  (przekroczono limit czasu, łącznie z odczytem body),
  `request_aborted` (żądanie anulowane przez wywołującego),
  `invalid_response` (odpowiedź nie pasuje do oczekiwanej koperty
  lub `data` nie przechodzi walidacji kształtu) oraz `api_error`
  (serwer zwrócił poprawnie sformatowany błąd zgodnie z kontraktem
  API).

Pełny opis kontraktu API (format odpowiedzi, kody błędów, CORS)
znajduje się w
[docs/service-communication.md](../docs/service-communication.md).

Na stronie głównej aplikacji (`src/views/HomeView.tsx`) znajduje
się przycisk „Sprawdź połączenie z backendem”, wykorzystujący
demonstracyjny endpoint `GET /api/status` do weryfikacji
komunikacji frontend–backend.

## Zadanie asynchroniczne (demo)

Sekcja „Zadanie asynchroniczne (demo)” na stronie głównej demonstruje
pełny cykl zadania obsługiwanego przez kolejkę Laravel i usługę
Python: formularz wysyła wiadomość przez `createTask()`
(`POST /api/tasks`), a hook `src/hooks/useTaskPolling.ts` odpytuje
następnie `getTask()` (`GET /api/tasks/{id}`) co ok. 1 s, aż zadanie
osiągnie stan `succeeded`/`failed`, upłynie limit 120 s lub
użytkownik anuluje przyciskiem „Anuluj”. W trakcie trwania zadania
formularz blokuje ponowne wysłanie. Polling zawsze zatrzymuje się
przy odmontowaniu komponentu, rozpoczęciu nowego zadania lub
osiągnięciu stanu końcowego (`AbortController`). Pełny kontrakt
`POST /api/tasks`/`GET /api/tasks/{id}` i kody błędów opisano w
[docs/service-communication.md](../docs/service-communication.md).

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
- `src/layouts/PublicLayout.tsx` — layout dla widoków publicznych
  (w tym wariant `contentWidth="narrow"` przygotowany pod formularze #29),
- `src/layouts/ProtectedLayout.tsx` — strukturalny layout przygotowany pod
  przyszłe widoki chronione (właściwe zabezpieczenie tras zostanie dodane w #29),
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
