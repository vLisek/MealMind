# Standardy pracy zespołowej — MealMind

Niniejszy dokument określa zasady współpracy podczas tworzenia aplikacji
MealMind. Ich celem jest zapewnienie spójności kodu, bezpieczeństwa
repozytorium oraz sprawnej współpracy członków zespołu.

## 1. Organizacja repozytorium

Projekt wykorzystuje architekturę monorepo.

Główne katalogi repozytorium:

- `backend/` — backend API w Laravel.
- `frontend/` — aplikacja frontendowa w React.
- `python-service/` — usługa obliczeniowa w Python.
- `docs/` — dokumentacja projektowa.
- `.github/` — konfiguracja GitHub i GitHub Actions.

Wspólne pliki konfiguracyjne środowiska znajdują się w głównym
katalogu repozytorium.

## 2. Model pracy z Git

Zespół wykorzystuje GitHub Flow.

- Główną gałęzią repozytorium jest `main`.
- Nie wykorzystujemy dodatkowej gałęzi `develop`.
- Każde zadanie wymagające zmian w repozytorium jest realizowane
  na osobnej gałęzi roboczej.
- Gałęzie robocze tworzymy na podstawie aktualnej gałęzi `main`.
- Zmiany integrujemy za pomocą Pull Requestów.
- Bezpośredni push oraz force push do `main` są niedozwolone.
- Po wykonaniu merge usuwamy zbędną gałąź roboczą.

## 3. Nazewnictwo gałęzi

Nazwy gałęzi zapisujemy w języku angielskim, zgodnie ze schematem:

```text
<type>/<issue-number>-<short-description>
```

Dozwolone typy:

| Typ | Przeznaczenie |
| --- | --- |
| `feature` | Nowa funkcjonalność |
| `fix` | Naprawa błędu |
| `chore` | Prace techniczne i organizacyjne |
| `docs` | Dokumentacja |
| `refactor` | Refaktoryzacja kodu |
| `test` | Tworzenie i aktualizacja testów |
| `ci` | Konfiguracja ciągłej integracji |
| `build` | Konfiguracja procesu budowania |
| `perf` | Optymalizacja wydajności |
| `research` | Analiza i badania techniczne |

Przykłady:

```text
chore/2-repository-development-standards
chore/3-laravel-backend-setup
build/7-docker-compose-environment
ci/8-continuous-integration
feature/15-meal-planner
```

### Rozpoczęcie pracy nad zadaniem

Przed utworzeniem nowej gałęzi należy sprawdzić stan lokalnego
repozytorium i pobrać aktualne zmiany z gałęzi `main`.

```bash
git status -sb
git switch main
git pull --ff-only origin main
git status -sb
git switch -c <branch-name>
git status -sb
```

Polecenia wykonujemy kolejno, zastępując `<branch-name>` właściwą
nazwą gałęzi dla realizowanego zadania.

Jeżeli repozytorium zawiera niezacommitowane zmiany, lokalna gałąź
`main` różni się od `origin/main` po aktualizacji lub którekolwiek
polecenie zakończy się błędem, należy zatrzymać procedurę
i wyjaśnić przyczynę.

## 4. Konwencja commitów

Komunikaty commitów zapisujemy w języku angielskim zgodnie
ze standardem Conventional Commits 1.0.0.

Podstawowy schemat:

```text
<type>(<scope>): <description>
```

Element `scope` jest opcjonalny.

| Typ | Przeznaczenie |
| --- | --- |
| `feat` | Nowa funkcjonalność |
| `fix` | Naprawa błędu |
| `chore` | Prace techniczne i organizacyjne |
| `docs` | Dokumentacja |
| `refactor` | Refaktoryzacja kodu |
| `test` | Testy |
| `ci` | Ciągła integracja |
| `build` | Proces budowania i zależności |
| `perf` | Optymalizacja wydajności |
| `research` | Analiza i badania techniczne |

Typ `research` stanowi wewnętrzne rozszerzenie konwencji commitów
przyjęte przez zespół MealMind.

Przykłady:

```text
chore: establish repository development standards
docs: update project documentation
feat(auth): implement user registration
fix(api): handle invalid request payload
build(docker): configure development environment
ci: add backend test workflow
```

Commity powinny być logiczne, czytelne i związane z realizowanym
zadaniem.

Specyfikacja:
[Conventional Commits](https://www.conventionalcommits.org/pl/v1.0.0/).

## 5. Pull Requests i code review

Każda zmiana wprowadzana do gałęzi `main` wymaga Pull Requesta.

Pull Request powinien:

- Posiadać tytuł w języku angielskim zgodny z Conventional Commits.
- Zawierać krótki opis wykonanych zmian.
- Być powiązany z realizowanym Issue.
- Zawierać informacje o przeprowadzonej weryfikacji.
- Uzyskać akceptację przynajmniej jednego innego członka zespołu.

Istotne zmiany wprowadzone po zaakceptowaniu Pull Requesta wymagają
ponownego code review przed wykonaniem merge.

Pull Request realizujący całe zadanie powinien zawierać w opisie:

```text
Closes #<issue-number>
```

Przykład: `Closes #2`.

W przypadku częściowej realizacji zadania należy zastosować
odwołanie bez automatycznego zamykania Issue:

```text
Refs #<issue-number>
```

Przykład: `Refs #2`.

Przed wykonaniem merge należy:

- Spełnić wszystkie kryteria akceptacji realizowanego zadania,
  jeśli Pull Request kończy jego realizację.
- Uwzględnić uwagi zgłoszone podczas code review.
- Rozwiązać ewentualne konflikty.
- Uzyskać pozytywny wynik wszystkich wymaganych
  kontroli automatycznych.

Do integracji zmian wykorzystujemy `Squash and merge`.
Końcowy komunikat commita powinien być zgodny z Conventional Commits.

Po wykonaniu merge gałąź robocza jest usuwana.

## 6. Cykl życia zadań

Zadania są zarządzane za pomocą GitHub Issues i GitHub Projects.

Obowiązujący cykl życia zadania:

```text
Backlog → Ready → In Progress → In Review → Testing → Done
```

| Status | Znaczenie |
| --- | --- |
| Backlog | Zadanie oczekuje na przygotowanie do realizacji. |
| Ready | Zadanie jest gotowe do rozpoczęcia. |
| In Progress | Trwa realizacja zadania. |
| In Review | Zmiany oczekują na code review lub są weryfikowane. |
| Testing | Trwa sprawdzanie poprawności i kryteriów akceptacji. |
| Done | Zadanie zostało zakończone i zweryfikowane. |

Cykl życia zadania dopuszcza pominięcie etapów, które nie mają
zastosowania do danego zadania.

W przypadku wykrycia problemów podczas code review lub testowania
zadanie może zostać przywrócone do statusu `In Progress` w celu
wprowadzenia niezbędnych poprawek.

Osoba odpowiedzialna za zadanie aktualizuje jego status zgodnie
z rzeczywistym postępem prac.

Zadanie może zostać zamknięte dopiero po spełnieniu wszystkich
kryteriów akceptacji.

Weryfikacja końcowa zadania powinna nastąpić przed wykonaniem merge
Pull Requesta zawierającego instrukcję `Closes`.

## 7. Formatowanie kodu

Podstawowe zasady formatowania definiuje globalny plik `.editorconfig`.

- Kodowanie: UTF-8.
- Zakończenia linii: LF.
- Domyślne wcięcia: 4 spacje.
- JavaScript, TypeScript, JSON, HTML, CSS i SCSS: 2 spacje.
- YAML: 2 spacje.
- Makefile: tabulatory.
- Pliki powinny kończyć się znakiem nowej linii.

Globalny plik `.gitattributes` wymusza zakończenia linii LF
w plikach tekstowych niezależnie od systemu operacyjnego
oraz lokalnej konfiguracji Git.

Szczegółowe zasady formatowania poszczególnych języków mogą być
definiowane przez narzędzia wykorzystywane w odpowiednich
komponentach aplikacji.

## 8. Zmienne środowiskowe i sekrety

- Rzeczywiste pliki `.env` nie są przechowywane w repozytorium.
- Hasła, tokeny, klucze API i inne sekrety nie mogą być commitowane.
- Pliki `.env.example` zawierają wyłącznie przykładowe wartości
  i nazwy wymaganych zmiennych.
- Zmienne środowiskowe udostępniane aplikacji frontendowej nie mogą
  zawierać sekretów ani innych poufnych danych.
- Poufne dane pozostają po stronie backendu lub wewnętrznych usług
  aplikacji.
- Sekrety wymagane przez GitHub Actions przechowujemy za pomocą
  GitHub Secrets.
- Lokalne zależności oraz pliki generowane i tymczasowe są
  wykluczane z repozytorium za pomocą `.gitignore`.
- Pliki definiujące zależności oraz wykorzystywane pliki lock
  pozostają w repozytorium.

## 9. Konwencje językowe

W języku angielskim zapisujemy:

- kod źródłowy, w tym nazwy zmiennych, klas, funkcji i metod,
- nazwy plików i katalogów,
- nazwy gałęzi Git,
- komunikaty commitów,
- tytuły Pull Requestów.

Dokumentacja projektowa oraz komunikacja wewnątrz zespołu
prowadzone są w języku polskim.

## 10. Dokumentacja REST API

Każdy Pull Request wprowadzający nowy endpoint REST API
lub zmieniający istniejący kontrakt musi uwzględniać
aktualizację odpowiednich definicji OpenAPI.

- Definicje dokumentacji utrzymujemy w `backend/app/OpenApi/`.
- Wykorzystujemy współdzielone schematy, odpowiedzi i parametry.
- Dokumentujemy wymagania uwierzytelniania, ograniczenia
  walidacyjne oraz właściwe kody odpowiedzi HTTP.
- Przykłady nie mogą zawierać rzeczywistych sekretów ani tokenów.
- Wygenerowanej specyfikacji JSON nie commitujemy do repozytorium.
- Przed utworzeniem Pull Requesta generujemy i walidujemy
  aktualną specyfikację oraz sprawdzamy zmienione operacje.

Szczegółowe zasady opisano w
[dokumentacji OpenAPI i Swagger UI](docs/openapi.md).
