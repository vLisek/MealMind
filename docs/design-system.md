# MealMind — Design System i Application Shell

Dokument opisuje przyjęte zasady wizualne, design tokens, system motywów,
strukturę layoutów, współdzielone komponenty UI oraz wymagania dostępności
obowiązujące we frontendzie aplikacji MealMind.

## 1. Podstawowe założenia wizualne

- Interfejs wykorzystuje neutralne, lekko ocieplone tła oraz ziołową zieleń
  jako kolor akcentu nawiązujący do planowania posiłków i świeżych produktów.
- Wszystkie style opierają się na natywnym CSS oraz współdzielonych zmiennych
  CSS Custom Properties (bez dodatkowych frameworków CSS).
- Wartości kolorów, odstępów, zaokrągleń i cieni nie mogą być powielane na
  sztywno w komponentach — należy zawsze korzystać z semantycznych tokenów.
- Projektowanie odbywa się w podejściu **mobile-first** z naciskiem na czytelne
  formularze, karty i komunikaty stanów.

## 2. Organizacja arkuszy stylów

Pliki stylów w `frontend/src/styles/` są importowane w ustalonej kolejności
w `frontend/src/index.css`:

1. `tokens.css` — design tokens dla motywu jasnego, ciemnego oraz fallbacku
   `@media (prefers-color-scheme: dark)`.
2. `base.css` — reset `box-sizing`, typografia bazowa, `focus-visible`,
   `.sr-only`, `.skip-link`, `.theme-switching` oraz reguła
   `prefers-reduced-motion`.
3. `components.css` — style współdzielonych komponentów UI (`ui-*`).
4. `layout.css` — style Application Shell (`app-*`) oraz przełącznika motywu.
5. `views.css` — style układu konkretnych widoków (`home-view`, `not-found-view`,
   widoki uwierzytelniania, TOTP, `profile-view` oraz katalog produktów
   `catalog-*`).

## 3. Paleta kolorów i design tokens

Wszystkie kolory definiowane są semantycznie w `frontend/src/styles/tokens.css`.

### Kolory semantyczne

| Rola | Token CSS | Motyw jasny (`light`) | Motyw ciemny (`dark`) |
| --- | --- | --- | --- |
| Tło aplikacji | `--color-bg` | `#f6f8f6` | `#101512` |
| Powierzchnia karty / panelu | `--color-surface` | `#ffffff` | `#171f1a` |
| Powierzchnia pomocnicza | `--color-surface-subtle` | `#eef2ee` | `#1f2923` |
| Tekst podstawowy | `--color-text` | `#17201a` | `#edf2ee` |
| Tekst pomocniczy | `--color-text-muted` | `#4d5c52` | `#a4b3a9` |
| Obramowanie delikatne | `--color-border` | `#d6dfd8` | `#2b3830` |
| Obramowanie kontrolek | `--color-border-strong` | `#748479` | `#627569` |
| Akcent podstawowy | `--color-primary` | `#1e6f49` | `#3db37a` |
| Akcent (hover / active) | `--color-primary-hover`, `--color-primary-active` | `#165738`, `#11452c` | `#52c78e`, `#2d9965` |
| Tekst na akcencie | `--color-primary-contrast` | `#ffffff` | `#08170f` |
| Tło akcentowe | `--color-primary-subtle` | `#e5f4ec` | `#153022` |
| Akcent dla linków / tekstu | `--color-accent-text` | `#195f3e` | `#6ee0a5` |
| Pierścień fokusu | `--color-focus-ring` | `#1e6f49` | `#6ee0a5` |
| Tło nakładki (backdrop) | `--color-backdrop` | `rgb(16 21 18 / 0.45)` | `rgb(0 0 0 / 0.65)` |
| Sukces (tło / ramka / tekst) | `--color-success-*` | `#ecfdf3` / `#86cfa3` / `#14532d` | `#11281b` / `#246340` / `#86efac` |
| Błąd (akcja / tło / ramka / ramka pola / tekst) | `--color-danger`, `--color-danger-*` | `#b91c1c`, `#fef2f2` / `#eb9c9c` / `#b91c1c` / `#991b1b` | `#dc2626`, `#2d1517` / `#8a2d35` / `#f0646c` / `#fca5a5` |
| Ostrzeżenie (tło / ramka / tekst) | `--color-warning-*` | `#fffbeb` / `#e8c16d` / `#78350f` | `#2b2110` / `#7a551c` / `#fcd34d` |
| Informacja (tło / ramka / tekst) | `--color-info-*` | `#eff6ff` / `#9cc1fa` / `#1e40af` | `#122036` / `#2a528f` / `#93c5fd` |

### Zaokrąglenia, obramowania, cienie i warstwy

- **Zaokrąglenia:** `--radius-sm` (`0.375rem`), `--radius-md` (`0.625rem`),
  `--radius-lg` (`0.875rem`), `--radius-full` (`9999px`).
- **Obramowania:** `--border-width` (`1px`), `--border-width-strong` (`2px`).
- **Cienie:** `--shadow-sm`, `--shadow-md`, `--shadow-lg` (dostosowane osobno
  dla motywu jasnego i ciemnego).
- **Warstwy `z-index`:** `--z-header` (`20`), `--z-drawer` (`40`),
  `--z-skip-link` (`60`).
- **Animacje:** `--transition-fast` (`150ms ease`), `--transition-normal`
  (`200ms ease`).

## 4. Typografia

- **Font główny (`--font-sans`):** stos systemowy bezszeryfowy (`system-ui`,
  `-apple-system`, `Segoe UI`, `Roboto`, `sans-serif`).
- **Font o stałej szerokości (`--font-mono`):** stos systemowy monospace
  przeznaczony m.in. na kody TOTP, sekrety 2FA i kody odzyskiwania.
- **Skala rozmiarów:** `--text-xs` (`0.75rem`), `--text-sm` (`0.875rem`),
  `--text-base` (`1rem`), `--text-lg` (`1.125rem`), `--text-xl` (`1.25rem`),
  `--text-2xl` (`1.5rem`), `--text-3xl` (`1.875rem`).
- **Interlinie:** `--leading-tight` (`1.25`), `--leading-normal` (`1.5`),
  `--leading-relaxed` (`1.65`).
- **Grubości:** `--font-normal` (`400`), `--font-medium` (`500`),
  `--font-semibold` (`600`), `--font-bold` (`700`).

## 5. Odstępy, kontenery i breakpointy

### Skala odstępów (siatka 4 px)

`--space-1` (`0.25rem`), `--space-2` (`0.5rem`), `--space-3` (`0.75rem`),
`--space-4` (`1rem`), `--space-5` (`1.25rem`), `--space-6` (`1.5rem`),
`--space-8` (`2rem`), `--space-10` (`2.5rem`), `--space-12` (`3rem`),
`--space-16` (`4rem`).

### Szerokości kontenerów

- `--container-default`: `65rem` (`1040 px`) — standardowa szerokość treści.
- `--container-narrow`: `28rem` (`448 px`) — wąski, wyśrodkowany kontener
  przeznaczony m.in. pod formularze logowania, rejestracji, resetu hasła i 2FA.
- `--header-height`: `4rem` (`64 px`).

### Breakpointy (mobile-first)

| Zakres | Breakpoint | Zachowanie układu |
| --- | --- | --- |
| Telefon kompaktowy (baza) | `320 px+` | Jedna kolumna, kompaktowy nagłówek, ikonowy przełącznik motywu, rozwijana nawigacja mobilna |
| Telefon standardowy | `23.4375rem` (`375 px`) | Standardowe odstępy i rozmiary przycisków w nagłówku |
| Tablet (`md`) | `48rem` (`768 px`) | Nawigacja pozioma w nagłówku, kompaktowy (ikonowy) przełącznik motywu, większe marginesy, automatyczne zamknięcie menu mobilnego |
| Laptop (`lg`) | `64rem` (`1024 px`) | Pełne etykiety przełącznika motywu, widoczna nazwa użytkownika w nagłówku, wielokolumnowa siatka kart |
| Desktop (`xl`) | `80rem` (`1280 px`) | Maksymalna szerokość kontenera wyśrodkowana w oknie |

## 6. Struktura layoutów i routingu

Application Shell opiera się na React Router (`Outlet`) i następujących elementach:

- `frontend/src/components/AppLayout.tsx` — wspólny szkielet aplikacji zawierający
  skip-link (`Przejdź do głównej treści`), przyklejony nagłówek, logo, nawigację
  desktopową i mobilną, `ThemeSwitcher`, obszar `<main id="main-content">` oraz
  stopkę.
- `frontend/src/layouts/PublicLayout.tsx` — layout dla widoków publicznych
  i ekranów uwierzytelniania (`contentWidth="default"` oraz
  `contentWidth="narrow"`), zintegrowany z `AuthProvider` i kontrolkami
  tożsamości (`AuthHeaderControls`).
- `frontend/src/layouts/ProtectedLayout.tsx` — layout dla widoków chronionych
  (m.in. `/profile`, `/security/2fa`, `/admin`), współpracujący ze strażnikami
  tras z `src/auth/RouteGuards.tsx` (`RequireAuth`, `RequireAdmin`) i nawigacją
  dostosowaną do stanu sesji oraz roli użytkownika.
- `frontend/src/layouts/navigation.ts` — centralna konfiguracja pozycji nawigacji
  (`PUBLIC_NAV_ITEMS`, `GUEST_NAV_ITEMS`, `PROTECTED_NAV_ITEMS`,
  `ADMIN_NAV_ITEMS`).

Routing w `frontend/src/App.tsx` umożliwia równoległe podłączanie kolejnych grup
tras (`PublicLayout` oraz `ProtectedLayout`) bez modyfikacji szkieletu aplikacji.

## 7. System motywów

Logika motywu znajduje się w `frontend/src/theme/` (`theme.ts`,
`ThemeContext.ts`, `ThemeProvider.tsx`, `useTheme.ts`), a interfejs przełączania
w `frontend/src/components/ThemeSwitcher.tsx`.

- **Obsługiwane preferencje:** `light`, `dark`, `system` (domyślnie `system`).
- **Zapis lokalny:** klucz `mealmind.theme` w `localStorage`. Nieprawidłowe
  wartości oraz brak dostępu do `localStorage` są obsługiwane bezpiecznie
  z powrotem do `system`. Preferencja pozostaje wyłącznie lokalna (zgodnie
  z kontraktem bezpieczeństwa `localStorage` służy wyłącznie ustawieniom UI,
  nigdy tokenom uwierzytelniającym).
- **Synchronizacja z systemem:** przy preferencji `system` provider nasłuchuje
  zmian `matchMedia('(prefers-color-scheme: dark)')` i usuwa listener przy
  odmontowaniu komponentu.
- **Aplikowanie na dokumencie:** rozwiązany motyw (`light` lub `dark`) jest
  ustawiany jako `document.documentElement.dataset.theme` oraz
  `document.documentElement.style.colorScheme`. Podczas zmiany motywu chwilowo
  nakładana jest klasa `.theme-switching`, aby wyeliminować rozjazd animacji
  kolorów kontrolek względem tła strony.
- **Ograniczenie migotania (FOUC):** lekki skrypt w `frontend/index.html`
  odczytuje zapisaną preferencję i ustawia `data-theme` oraz `color-scheme`
  przed zamontowaniem Reacta.

## 8. Współdzielone komponenty UI

Komponenty eksportowane zbiorczo z `frontend/src/components/ui/index.ts`:

| Komponent | Przeznaczenie | Najważniejsze właściwości |
| --- | --- | --- |
| `Button` | Przyciski akcji i formularzy | `variant` (`primary`, `secondary`, `ghost`, `danger`), `size` (`sm`, `md`, `lg`), `loading`, `fullWidth`, natywne atrybuty `<button>` (domyślnie `type="button"`) |
| `Input` | Jednoliniowe pola tekstowe, hasła, kody | `invalid`, `monospace`, natywne atrybuty `<input>` |
| `Textarea` | Wieloliniowe pola tekstowe | `invalid`, natywne atrybuty `<textarea>` |
| `Checkbox` | Pole wyboru z opisem i błędem | `label`, `description`, `error`, natywne atrybuty `<input>` |
| `FormField` | Kontener pola z etykietą, podpowiedzią i błędem | `label`, `htmlFor`, `hint`, `error`, `required`, render prop `({ id, describedBy, invalid, required })` |
| `Card` | Sekcja / powierzchnia z opcjonalnym nagłówkiem i stopką | `title`, `description`, `headerActions`, `footer`, `padding` (`sm`, `md`, `lg`), `headingLevel` (`1 \| 2 \| 3`) |
| `Alert` | Komunikaty kontekstowe | `variant` (`info`, `success`, `warning`, `error`), `title`, `actions`; automatyczna rola `status` lub `alert` |
| `Spinner` | Wskaźnik ładowania | `size` (`sm`, `md`, `lg`), `label`, `decorative` |
| `LoadingState` | Współdzielony stan ładowania sekcji/widoku | `title`, `description`, `size` |
| `ErrorState` | Współdzielony stan błędu z opcjonalną akcją ponowienia | `title`, `description`, `actionLabel`, `onAction`, `action` |
| `EmptyState` | Współdzielony stan braku danych | `title`, `description`, `action` |

## 9. Przykłady wykorzystania

### Formularz 2FA z rozróżnieniem kodu TOTP i kodu odzyskiwania

```tsx
import { useState } from 'react';
import { Alert, Button, Card, FormField, Input } from '../components/ui';

export function ExampleTwoFactorCard() {
  const [useRecoveryCode, setUseRecoveryCode] = useState(false);

  return (
    <Card title="Weryfikacja dwuetapowa" headingLevel={1} padding="lg">
      <Alert variant="warning" title="Kod wygasa za 5 minut">
        {useRecoveryCode
          ? 'Wpisz jednorazowy kod odzyskiwania (wielkość liter i myślniki nie mają znaczenia).'
          : 'Wpisz 6-cyfrowy kod z aplikacji uwierzytelniającej.'}
      </Alert>

      {useRecoveryCode ? (
        <FormField
          label="Kod odzyskiwania"
          hint="Każdy kod odzyskiwania może zostać użyty tylko raz."
          required
        >
          {({ id, describedBy, invalid, required }) => (
            <Input
              id={id}
              type="text"
              inputMode="text"
              autoComplete="off"
              spellCheck={false}
              monospace
              aria-describedby={describedBy}
              invalid={invalid}
              required={required}
            />
          )}
        </FormField>
      ) : (
        <FormField
          label="Kod z aplikacji (6 cyfr)"
          hint="Jeśli właśnie aktywowałeś 2FA, poczekaj na kolejny kod (do 30 s)."
          error="Nieprawidłowy kod. Spróbuj ponownie."
          required
        >
          {({ id, describedBy, invalid, required }) => (
            <Input
              id={id}
              type="text"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              monospace
              aria-describedby={describedBy}
              invalid={invalid}
              required={required}
            />
          )}
        </FormField>
      )}

      <Button type="submit" variant="primary" fullWidth loading>
        Potwierdź kod
      </Button>

      <Button
        type="button"
        variant="ghost"
        fullWidth
        onClick={() => setUseRecoveryCode((value) => !value)}
      >
        {useRecoveryCode ? 'Użyj kodu z aplikacji' : 'Użyj kodu odzyskiwania'}
      </Button>
    </Card>
  );
}
```

### Obsługa stanów ładowania, błędu i braku danych

```tsx
import { Button, EmptyState, ErrorState, LoadingState } from '../components/ui';

<LoadingState title="Ładowanie przepisów…" description="Pobieranie listy z serwera." />;

<ErrorState
  title="Nie udało się pobrać danych"
  description="Sprawdź połączenie z internetem i spróbuj ponownie."
  onAction={handleRetry}
/>;

<EmptyState
  title="Brak zapisanych przepisów"
  description="Dodaj swój pierwszy przepis, aby rozpocząć planowanie posiłków."
  action={<Button variant="primary">Dodaj przepis</Button>}
/>;
```

### Użycie motywu w komponencie

```tsx
import { useTheme } from '../theme/useTheme';

const { preference, resolvedTheme, setPreference } = useTheme();
```

## 10. Zasady tworzenia kolejnych widoków

1. Nowe widoki umieszczaj w `frontend/src/views/` i podpinaj w `App.tsx` pod
   `PublicLayout` (dla tras publicznych / uwierzytelniania z `contentWidth="narrow"`)
   lub `ProtectedLayout` (dla tras chronionych).
2. Korzystaj wyłącznie ze współdzielonych komponentów z `src/components/ui` oraz
   tokenów CSS z `src/styles/tokens.css`.
3. Wszystkie komunikaty i etykiety widoczne dla użytkownika zapisuj po polsku;
   identyfikatory kodu, nazwy plików i komentarze techniczne po angielsku.
4. Każdy formularz owijaj w `FormField` (lub używaj `Checkbox`), aby automatycznie
   powiązać etykiety, podpowiedzi i komunikaty błędów (`aria-describedby`,
   `aria-invalid`).
5. Dla 6-cyfrowych kodów TOTP stosuj `<Input monospace inputMode="numeric" autoComplete="one-time-code" />`,
   natomiast dla alfanumerycznych kodów odzyskiwania
   `<Input monospace inputMode="text" autoComplete="off" spellCheck={false} />`.
   Dla komunikatów wygasania challenge'u lub odczekania na kolejny kod używaj
   `<Alert variant="warning">` lub `<Alert variant="info">`.
6. Zawsze weryfikuj nowy widok w obu motywach (`light` i `dark`) oraz na
   szerokościach od `320 px` do `1440 px`.

## 11. Wymagania dostępności

Projektowane komponenty i layouty uwzględniają kluczowe praktyki WCAG 2.2 AA
(pełna zgodność wymaga osobnego audytu dostępności):

- Semantyczna struktura dokumentu (`<header>`, `<nav>`, `<main>`, `<footer>`,
  `<section>`, poprawna hierarchia nagłówków `h1`–`h3`).
- Widoczny po fokuse klawiaturą link pomijający nawigację (`skip-link`).
- Wyraźny stan `:focus-visible` z odsunięciem `2px` — nie wolno usuwać fokusu
  bez zapewnienia równoważnego zamiennika.
- Informacje o błędach i stanach zawsze przekazywane tekstem i ikoną, nigdy
  wyłącznie kolorem.
- Rozwijana nawigacja mobilna obsługuje `aria-expanded`, `aria-controls`,
  przeniesienie fokusu na pierwszy element menu po otwarciu, pętlę fokusu
  `Tab` / `Shift+Tab` pomiędzy przyciskiem menu a panelem nawigacji, atrybut
  `inert` dla tła strony (`<main>` i `<footer>`), zamykanie klawiszem `Escape`
  z przywracaniem fokusu na przycisk menu oraz automatyczny reset stanu po
  przekroczeniu breakpointu `48rem` (`768 px`).
- Przyciski ikonowe i kontrolki posiadają dostępne nazwy (`aria-label` lub
  ukryte wizualnie etykiety `.sr-only` / `.theme-switcher__label`).
- Obsługa `@media (prefers-reduced-motion: reduce)` ogranicza animacje
  i przejścia.