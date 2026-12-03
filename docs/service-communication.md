# Komunikacja frontend–backend (MealMind)

Dokument opisuje kontrakt komunikacji pomiędzy frontendem
a backendem MealMind: format odpowiedzi API, kody błędów, CORS
oraz zachowanie współdzielonego klienta HTTP. Powstał w ramach
realizacji zadania #9 (Service Communication).

Komunikacja backendu z usługą Python oraz asynchroniczne
przetwarzanie zadań opisane w tabeli kodów błędów poniżej
zostaną zaimplementowane w kolejnym Pull Requeście w ramach
tego samego zadania.

## Format odpowiedzi API

Wszystkie odpowiedzi tras `api/*` są zwracane w formacie JSON,
niezależnie od nagłówka `Accept` żądania.

Wyjątkiem jest istniejący wcześniej endpoint `GET /api/health`,
który z przyczyn wstecznej zgodności zwraca płaski JSON
(`{"status": "ok"}`) bez koperty opisanej poniżej.

### Odpowiedź poprawna

```json
{
  "data": { }
}
```

### Odpowiedź błędna

```json
{
  "error": {
    "code": "nazwa_kodu_bledu",
    "message": "Czytelny opis błędu."
  }
}
```

Dla błędów walidacji (422) odpowiedź zawiera dodatkowo pole
`error.details` — mapę nazw pól na listy komunikatów:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "details": {
      "name": ["The name field is required."]
    }
  }
}
```

## Kody błędów

| Status HTTP | `error.code` | Znaczenie | Status implementacji |
| --- | --- | --- | --- |
| 422 | `validation_failed` | Dane wejściowe nie przeszły walidacji | Zaimplementowane |
| 404 | `not_found` | Nieznana trasa lub zasób pod `api/*` | Zaimplementowane |
| 405 | `method_not_allowed` | Metoda HTTP niedozwolona dla danej trasy | Zaimplementowane |
| 500 | `internal_error` | Nieoczekiwany błąd serwera | Zaimplementowane |
| 502 | `upstream_error` | Usługa Python zwróciła błąd | Planowane (PR integrujący usługę Python) |
| 503 | `upstream_unavailable` | Usługa Python jest niedostępna | Planowane (PR integrujący usługę Python) |
| 504 | `upstream_timeout` | Przekroczono limit czasu żądania do usługi Python | Planowane (PR integrujący usługę Python) |

Logika obsługi błędów jest skonfigurowana w `backend/bootstrap/app.php`
i obejmuje wyłącznie trasy `api/*` — trasy webowe oraz
`GET /api/health` pozostają bez zmian.

## CORS

Zmienna `FRONTEND_URL` (domyślnie `http://localhost:5173`)
określa jedyny dozwolony origin dla tras `api/*`, zgodnie
z konfiguracją `backend/config/cors.php`:

- dozwolone metody: `GET`, `POST`, `OPTIONS`,
- dozwolone nagłówki: `Accept`, `Content-Type`,
- brak obsługi poświadczeń (`supports_credentials: false`),
- brak wildcardu originów.

### Zaobserwowane zachowanie middleware CORS

Przy jednym skonfigurowanym originie middleware CORS Laravela
zawsze zwraca nagłówek `Access-Control-Allow-Origin` z dokładnie
tą jedną, skonfigurowaną wartością — niezależnie od wartości
nagłówka `Origin` w żądaniu (również gdy nagłówek `Origin` nie
został w ogóle wysłany). Mechanizm nie odzwierciedla nigdy
originu podanego przez klienta.

Zostało to zweryfikowane empirycznie (curl, z i bez nagłówka
`Origin`, z originem zgodnym i niezgodnym z konfiguracją) zarówno
dla żądań `OPTIONS` (preflight), jak i zwykłych żądań.

Zachowanie to jest bezpieczne — przeglądarka samodzielnie
porównuje zwróconą wartość nagłówka ze swoim originem i blokuje
żądanie przy niezgodności — ale oznacza to, że nie da się
przetestować „braku nagłówka” dla niedozwolonego originu.
Testy backendowe (`backend/tests/Feature/CorsTest.php`) sprawdzają
więc, że nagłówek nigdy nie odzwierciedla dowolnego, obcego
originu, zamiast sprawdzać jego brak.

## Klient HTTP (frontend)

`frontend/src/services/apiClient.ts` to współdzielony klient
oparty o natywne `fetch`, bez dodatkowych bibliotek HTTP.

- limit czasu żądania: domyślnie 10 s, realizowany przez
  `AbortController`. Limit obejmuje **cały** cykl życia żądania,
  łącznie z odczytem treści odpowiedzi (`response.text()`) — wolny
  lub zawieszony strumień body, nawet jeśli nagłówki już dotarły,
  nadal liczy się do limitu czasu i zostanie przerwany,
- opcjonalny zewnętrzny `signal` (`AbortSignal`) pozwala wywołującemu
  anulować żądanie niezależnie od timeoutu. Sygnał już anulowany
  przed startem żądania jest wykrywany synchronicznie na wejściu do
  funkcji — żądanie w ogóle nie jest wysyłane,
- brak automatycznego ponawiania żądań — w szczególności `POST`
  nigdy nie jest ponawiany automatycznie,
- klasyfikacja wyniku na pięć rodzajów błędów:
  - `network_error` — żądanie nie dotarło do serwera,
  - `request_timeout` — przekroczono limit czasu (obejmujący też
    odczyt treści odpowiedzi),
  - `request_aborted` — żądanie zostało anulowane przez
    wywołującego (zewnętrzny `signal`), odróżniane od timeoutu i
    błędu sieciowego; przyda się przy pollingu statusu zadań
    w kolejnym PR-ze,
  - `invalid_response` — odpowiedź serwera nie pasuje do
    oczekiwanej koperty (`data`/`error`) **lub** pole `data` nie
    przechodzi walidacji kształtu właściwej dla danego wywołania
    (np. `{"data": null}` lub `{"data": {}}` dla endpointu
    zwracającego `StatusPayload`) — sama obecność klucza `data`
    nie jest traktowana jako wystarczający dowód poprawności,
  - `api_error` — serwer zwrócił poprawnie sformatowaną kopertę
    błędu zgodną z kontraktem opisanym wyżej.

Walidacja kształtu `data` jest opcjonalna i podawana per wywołanie
(parametr `validateData`) — np. `getStatus()` używa predykatu
`isStatusPayload`, który wymaga niepustego pola `status` typu
`string`.

## Demonstracyjny endpoint

`GET /api/status` zwraca `{"data": {"status": "ok"}}` i służy
wyłącznie do weryfikacji komunikacji frontend–backend (przycisk
„Sprawdź połączenie z backendem” na stronie głównej). Nie zawiera
logiki biznesowej.
