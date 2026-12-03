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

## Automatyczne odświeżanie kodu

Katalog `frontend/src` jest montowany w kontenerze za pomocą
bind mount.

Vite wykorzystuje Hot Module Replacement (HMR), dzięki czemu
zmiany kodu są automatycznie widoczne w przeglądarce.

Zależności npm pozostają wewnątrz obrazu Docker.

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
