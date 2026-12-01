# MealMind

**MealMind — inteligentna książka kucharska i planer posiłków.**

MealMind to aplikacja internetowa wspierająca organizację przepisów kulinarnych, planowanie posiłków, zarządzanie zapasami produktów spożywczych oraz świadome odżywianie.

Projekt łączy klasyczne funkcjonalności aplikacji internetowej z uczeniem maszynowym, optymalizacją matematyczną oraz sztuczną inteligencją, wspierając użytkownika w podejmowaniu codziennych decyzji żywieniowych.

## Planowane funkcjonalności

### Książka kucharska
- Tworzenie, edytowanie i zarządzanie własnymi przepisami.
- Importowanie przepisów z zewnętrznych źródeł.
- Wyszukiwanie i filtrowanie przepisów.
- Skalowanie porcji oraz przeliczanie ilości składników.
- Oceny i komentarze.

### Planowanie posiłków
- Ręczne planowanie posiłków.
- Automatyczne generowanie planów żywieniowych.
- Uwzględnianie preferencji użytkownika i ograniczeń żywieniowych.
- Generowanie zagregowanych list zakupów.

### Wirtualna spiżarnia
- Zarządzanie posiadanymi produktami spożywczymi.
- Wyszukiwanie przepisów na podstawie dostępnych składników.
- Identyfikowanie brakujących składników.
- Rozpoznawanie produktów na podstawie paragonów.

### Inteligentne funkcjonalności
- Optymalizacja planów posiłków z wykorzystaniem programowania matematycznego.
- Rozpoznawanie tekstu na paragonach z wykorzystaniem OCR.
- Przetwarzanie danych z wykorzystaniem lokalnego modelu językowego.
- Rekomendacje oparte na uczeniu maszynowym.
- Prognozowanie z wykorzystaniem uczenia maszynowego.
- Analiza danych i statystyki użytkownika.

## Stos technologiczny

| Obszar | Technologia |
| --- | --- |
| Backend | PHP 8.5, Laravel 13.x |
| Frontend | React, TypeScript, Vite |
| Baza danych | PostgreSQL |
| Usługa obliczeniowa | Python, FastAPI |
| Komunikacja | REST API, HTTP, JSON |
| Uczenie maszynowe | scikit-learn |
| Optymalizacja matematyczna | MILP, HiGHS |
| Rozpoznawanie tekstu | RapidOCR |
| Lokalny model językowy | Gemma 4 E4B, llama.cpp |
| Konteneryzacja | Docker, Docker Compose |
| Ciągła integracja | GitHub Actions |
| Dokumentacja API | OpenAPI, Swagger |
| Kontrola wersji | Git, GitHub |
| Zarządzanie projektem | GitHub Issues, GitHub Projects |

Technologie związane z inteligentnymi funkcjonalnościami podlegają dalszej weryfikacji podczas realizacji zadań badawczych.

## Architektura

MealMind wykorzystuje architekturę monorepo, w której poszczególne komponenty aplikacji są rozwijane w ramach jednego repozytorium.

- **Frontend** — aplikacja SPA odpowiedzialna za interfejs użytkownika oraz komunikację z backendowym API.
- **Backend** — centralne REST API odpowiedzialne za logikę biznesową, uwierzytelnianie, autoryzację, dostęp do danych oraz koordynację zadań obliczeniowych.
- **PostgreSQL** — relacyjna baza danych przechowująca dane aplikacji.
- **Python Service** — wewnętrzna usługa odpowiedzialna za uczenie maszynowe, optymalizację matematyczną, OCR oraz przetwarzanie danych z wykorzystaniem lokalnego modelu językowego.
- **Queue Worker** — mechanizm wykonywania czasochłonnych zadań asynchronicznych.

Poszczególne komponenty będą uruchamiane we wspólnym środowisku zarządzanym przez Docker Compose.

## Struktura repozytorium

Poniższa struktura przedstawia docelową podstawową organizację repozytorium. Poszczególne komponenty będą inicjalizowane podczas realizacji odpowiednich zadań projektowych.

```
MealMind/
├── .github/           # GitHub Actions i konfiguracja repozytorium
├── backend/           # Backendowe REST API w Laravel
├── frontend/          # Aplikacja SPA w React
├── python-service/    # Usługa obliczeniowa w Python
├── docs/              # Dokumentacja techniczna projektu
├── .editorconfig      # Wspólne zasady formatowania plików
├── .gitignore         # Reguły ignorowania plików przez Git
├── .env.example       # Wzorzec wspólnej konfiguracji środowiska
├── compose.yaml       # Konfiguracja Docker Compose
└── README.md          # Główna dokumentacja projektu
```

## Uruchomienie projektu

Środowisko deweloperskie jest obecnie przygotowywane w ramach kamienia milowego M01 — Project Foundation.

Wymagania systemowe, instrukcja konfiguracji, zmienne środowiskowe oraz polecenia uruchamiania aplikacji zostaną udokumentowane po zakończeniu konfiguracji środowiska.

## Standardy pracy zespołowej

Zasady współpracy, nazewnictwa gałęzi, tworzenia commitów,
Pull Requestów oraz zarządzania zadaniami opisano w pliku
[CONTRIBUTING.md](CONTRIBUTING.md).

## Zarządzanie projektem

Planowanie, podział odpowiedzialności, zależności pomiędzy zadaniami oraz monitorowanie postępu realizacji projektu odbywają się z wykorzystaniem GitHub Issues i GitHub Projects.

Rozwój aplikacji jest podzielony na kamienie milowe oraz tygodniowe sprinty.

## Zespół projektowy

- Filip Lisowski
- Konrad Fugiel
- Oliwier Hędrzak

## Status projektu

**W trakcie rozwoju — M01: Project Foundation**

Aktualny etap obejmuje przygotowanie fundamentów aplikacji, konfigurację repozytorium, inicjalizację komponentów oraz utworzenie wspólnego środowiska deweloperskiego.

Przedstawione funkcjonalności i architektura opisują docelowe założenia projektu, a nie aktualny stan implementacji.