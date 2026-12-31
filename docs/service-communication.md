# Komunikacja frontend–backend (MealMind)

Dokument opisuje kontrakt komunikacji pomiędzy frontendem
a backendem MealMind: format odpowiedzi API, kody błędów, CORS
oraz zachowanie współdzielonego klienta HTTP. Powstał w ramach
realizacji zadania #9 (Service Communication).

Dokument obejmuje również komunikację backendu z usługą
Python (`PythonServiceClient`) oraz asynchroniczne przetwarzanie
zadań (kolejka Laravel, `POST /api/tasks`, `GET /api/tasks/{id}`),
zaimplementowane w ramach drugiego Pull Requestu tego samego
zadania (#9).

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
| 502 | `upstream_error` | Usługa Python zwróciła błąd (5xx) lub odpowiedź łamiąca kontrakt (4xx, błędny JSON/kształt) | Zaimplementowane |
| 503 | `upstream_unavailable` | Usługa Python jest niedostępna (odmowa połączenia, błąd DNS) | Zaimplementowane |
| 504 | `upstream_timeout` | Przekroczono limit czasu połączenia lub odpowiedzi usługi Python | Zaimplementowane |

Issue #23 rozszerza format błędów API o błędy uwierzytelniania,
sesji, CSRF, nieprawidłowego JSON oraz przekroczenia limitu żądań
(HTTP 400, 401, 403 i 429).

Pełny katalog kodów błędów wraz ze stanem implementacji znajduje się
w [security-contract.md](security-contract.md#katalog-kodów-błędów).

Odpowiedzi 401 dla chronionych endpointów zawierają
`WWW-Authenticate`, a odpowiedzi 429 zawierają `Retry-After`.

Powyższe kody `error.code` są też używane jako `error.code` wewnątrz
obiektu zadania asynchronicznego (`GET /api/tasks/{id}`) — patrz
niżej. Status HTTP ma tam jednak zawsze wartość 200, nawet dla
zadania zakończonego niepowodzeniem; patrz sekcja „Status zadania”.

Logika obsługi błędów jest skonfigurowana w `backend/bootstrap/app.php`
i obejmuje wyłącznie trasy `api/*` — trasy webowe oraz
`GET /api/health` pozostają bez zmian.

## CORS

Zmienna `FRONTEND_URL` (domyślnie `http://localhost:5173`)
określa jedyny dozwolony origin dla tras `api/*`, zgodnie
z konfiguracją `backend/config/cors.php`:

- dozwolone metody: `GET`, `POST`, `PATCH`, `DELETE`, `OPTIONS`,
- dozwolone nagłówki: `Accept`, `Content-Type`, `Authorization`,
  `X-MealMind-CSRF`,
- udostępniane nagłówki odpowiedzi: `Retry-After`, `WWW-Authenticate`,
- obsługa poświadczeń (`supports_credentials: true`),
- brak wildcardu originów,
- niepoprawny `FRONTEND_URL` skutkuje pustą listą zaufanych originów.

Endpointy logowania, weryfikacji 2FA (`POST /api/auth/2fa/verify`),
odnowienia sesji i wylogowania dodatkowo weryfikują `Origin`,
`Content-Type: application/json` oraz `X-MealMind-CSRF: 1`.

Integrację klienta HTTP z access JWT, refresh cookie oraz koordynacją
odnowień między kartami (zaimplementowaną w #29) opisuje
[frontend/README.md](../frontend/README.md#komunikacja-z-backendem).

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
- brak automatycznego ponawiania dla błędów sieciowych i timeoutów;
  dla żądań chronionych (`auth: 'bearer'`) obsługiwane jest wyłącznie
  pojedyncze, kontrolowane ponowienie po odświeżeniu access JWT
  w odpowiedzi na wybrane błędy uwierzytelnienia HTTP 401, w obrębie
  tej samej generacji sesji (`sessionEpoch`),
- klasyfikacja wyniku na sześć rodzajów błędów:
  - `network_error` — żądanie nie dotarło do serwera,
  - `request_timeout` — przekroczono limit czasu (obejmujący też
    odczyt treści odpowiedzi),
  - `request_aborted` — żądanie zostało anulowane przez
    wywołującego (zewnętrzny `signal`) lub odrzucone po zmianie
    generacji sesji (`sessionEpoch`), odróżniane od timeoutu i
    błędu sieciowego,
  - `invalid_response` — odpowiedź serwera nie pasuje do
    oczekiwanej koperty (`data`/`error`) **lub** pole `data` nie
    przechodzi walidacji kształtu właściwej dla danego wywołania
    (np. `{"data": null}` lub `{"data": {}}` dla endpointu
    zwracającego `StatusPayload`) — sama obecność klucza `data`
    nie jest traktowana jako wystarczający dowód poprawności,
  - `api_error` — serwer zwrócił poprawnie sformatowaną kopertę
    błędu zgodną z kontraktem opisanym wyżej,
  - `auth_coordination_error` — brak lub błąd mechanizmu koordynacji
    odnawiania sesji między kartami (Web Locks API w trybie
    fail-closed).

Walidacja kształtu `data` jest opcjonalna i podawana per wywołanie
(parametr `validateData`) — np. `getStatus()` używa predykatu
`isStatusPayload`, który wymaga niepustego pola `status` typu
`string`.

## Demonstracyjny endpoint

`GET /api/status` zwraca `{"data": {"status": "ok"}}` i służy
wyłącznie do weryfikacji komunikacji frontend–backend (przycisk
„Sprawdź połączenie z backendem” na stronie głównej). Nie zawiera
logiki biznesowej.


## Usługa Python — demonstracyjny endpoint echo

`POST /echo` (wewnątrz sieci Docker: `http://python-service:8000/echo`,
nigdy niewystawiane na hosta) przyjmuje `{"message": "..."}` i zwraca
`200 {"message": "..."}` z dokładnie tą samą treścią — bez modyfikacji,
obcinania czy normalizacji. Treść musi być stringiem o długości 1–1000
znaków i nie może składać się wyłącznie z białych znaków. Endpoint nie ma
efektów ubocznych (niczego nie zapisuje), więc jest bezpieczny do
dowolnego ponawiania.

## Klient Python (backend/queue-worker)

`backend/app/Services/PythonServiceClient.php` to jedyne miejsce, z którego
backend i queue-worker wywołują usługę Python. Nigdy nie jest wystawiany
jako publiczne proxy, a adres docelowy jest stały — wywołujący nie
przekazuje URL.

Konfiguracja (`backend/config/services.php`, zmienne `PYTHON_SERVICE_URL`
i `PYTHON_SERVICE_TIMEOUT`):

- `timeout` — łączny czas na połączenie i odpowiedź, domyślnie 5 s,
  konfigurowalny przez `PYTHON_SERVICE_TIMEOUT`,
- `connect_timeout` — czas na samo nawiązanie połączenia TCP, na stałe 2 s
  (celowo niekonfigurowalne: w wewnętrznej sieci Docker wolne połączenie
  niemal zawsze oznacza niedostępność usługi, a nie potrzebę dłuższego
  czasu),
- przekierowania HTTP są wyłączone (`allow_redirects: false`) — adres
  usługi jest stały, więc przekierowanie mogłoby tylko maskować błędną
  konfigurację.

Klasyfikacja wyniku wywołania `echo()`:

| Sytuacja | `error.code` | Ponawiane przez job? |
| --- | --- | --- |
| Sukces (HTTP 200, poprawny JSON z polem `message`) | — | — |
| Timeout połączenia lub odpowiedzi | `upstream_timeout` | Tak |
| Inny brak połączenia (odmowa połączenia, błąd DNS) | `upstream_unavailable` | Tak |
| HTTP 5xx | `upstream_error` | Tak |
| HTTP 4xx | `upstream_error` | Nie |
| Niepoprawny JSON lub brak/zły typ pola `message` | `upstream_error` | Nie |

Laravel opakowuje każdy błąd transportu Guzzle (odmowa połączenia, błąd
DNS, timeout, przerwany transfer) w ten sam
`Illuminate\Http\Client\ConnectionException`, tracąc informację o typie
pierwotnego wyjątku poza `->getPrevious()`. Rozróżnienie timeout/inne
oparte jest więc o typ wyjątku Guzzle 8
(`ConnectTimeoutException`/`NetworkTimeoutException`/`ResponseTimeoutException`
→ timeout), nie o treść komunikatu błędu.

## Zadania asynchroniczne

### Tworzenie zadania — `POST /api/tasks`

Wymaga nagłówka `Authorization: Bearer <access_token>` (#24). Właściciel
zadania jest ustalany z uwierzytelnionego użytkownika; pole `user_id`
przesłane w treści jest ignorowane. Limit: 10 żądań na minutę na
użytkownika (`429 too_many_requests` z `Retry-After`). Brak lub
nieprawidłowy token → `401` (sprawdzane przed walidacją i przed zapisem
jakiegokolwiek rekordu lub joba).

Żądanie: `{"message": "Hello"}` (ta sama reguła 1–1000 znaków, bez samej
białej przestrzeni, co w `/echo`). Odpowiedź `202`:

```json
{
  "data": {
    "id": "0199...-uuid",
    "status": "queued"
  }
}
```

Zapis rekordu `task_runs` (status `queued`) oraz dispatch
`App\Jobs\RunEchoTask` (z samym UUID, nie całym modelem) są atomowe —
wykonywane w jednej transakcji bazodanowej (`DB::transaction()`).
Kolejka `database` korzysta z tego samego, domyślnego połączenia bazy co
Eloquent (`config/queue.php`, `connection => null`), więc wpis do
`task_runs` i wpis do tabeli `jobs` commitują się lub wycofują razem —
nieudany dispatch (np. awaria sterownika kolejki) powoduje rollback całej
transakcji i nie zostawia osieroconego rekordu `task_runs`. Pokrywa to
test `test_a_failed_dispatch_does_not_leave_an_orphaned_task_run`
(mock fasady `Queue` rzucający wyjątkiem przy `push()`). Python nigdy nie
jest wywoływany synchronicznie w kontrolerze.

### Status zadania — `GET /api/tasks/{id}`

Wymaga `Authorization: Bearer <access_token>` (#24) i dostępny jest
wyłącznie dla właściciela zadania. Zadanie cudze, nieistniejące, bez
właściciela (historyczne z M01) oraz niepoprawny identyfikator dają tę samą
odpowiedź `404 not_found`. Brak tokena → `401` (nie `404`), także dla
nieistniejącego UUID. Limit: 60 żądań na minutę na użytkownika.

Dla zadania, do którego użytkownik ma dostęp, zawsze HTTP 200 (również dla
zadania zakończonego niepowodzeniem — błąd zadania nie jest błędem
żądania HTTP):

```json
{
  "data": {
    "id": "0199...-uuid",
    "status": "succeeded",
    "result": { "message": "Hello" },
    "error": null,
    "attempts": 1,
    "created_at": "...",
    "updated_at": "...",
    "started_at": "...",
    "finished_at": "..."
  }
}
```

Dla `queued`/`running` pola `result` i `error` są `null`. Dla `failed`
`result` jest `null`, a `error` to `{"code": "...", "message": "..."}` z
jednym z kodów `upstream_*`/`internal_error` opisanych wyżej. Nieznane lub
niepoprawne UUID → `404 not_found`.

### Kolejka, ponowienia i timeouty

`App\Jobs\RunEchoTask` (`database` queue, kontener `queue-worker`,
`php artisan queue:work`): maksymalnie 3 próby łącznie, odstępy 5 s i
15 s między próbami, timeout pojedynczej próby 30 s
(`#[Tries(3)]`/`#[Backoff([5, 15])]`/`#[Timeout(30)]`).

- Kontener uruchamia `queue:work` (proces ciągły), nie `queue:listen`.
  Mechanizm egzekwujący `#[Timeout(30)]` (sygnał `SIGALRM`) jest
  rejestrowany wyłącznie wewnątrz pętli `Worker::daemon()`, a więc tylko
  pod `queue:work`; `queue:listen` uruchamia dla każdego zadania osobny
  proces `queue:work --once`, który tej pętli nie używa, więc atrybut
  `#[Timeout(30)]` pod `queue:listen` nigdy by się nie uruchomił (jedynym
  realnym ograniczeniem byłby zewnętrzny, 60-sekundowy timeout procesu).
  Zweryfikowano bezpośrednio w źródłach frameworka
  (`Illuminate\Queue\Worker`, `Illuminate\Queue\Listener`) — szczegóły
  w `backend/README.md`.
- Konsekwencja dla developmentu: `queue:work` ładuje aplikację raz przy
  starcie, więc zmiana kodu w katalogach zamontowanych bind mountami
  wymaga `docker compose restart queue-worker`.
- Błąd przejściowy (`upstream_timeout`, `upstream_unavailable`, 5xx) jest
  ponownie rzucany, dopóki zostały próby — Laravel sam zastosuje backoff;
  status zadania pozostaje `running` aż do wyczerpania prób.
- Błąd trwały (4xx, zły kontrakt odpowiedzi) kończy zadanie od razu przez
  `fail()`, bez zużywania pozostałych prób.
- Po wyczerpaniu prób lub twardym timeoucie Laravel wywołuje `failed()`,
  które jako jedyne miejsce zapisuje końcowy stan `failed` — atomową,
  warunkową aktualizacją SQL (`WHERE status NOT IN (<terminalne>)`), by
  nie nadpisać rekordu zakończonego przez inne (duplikat/spóźnione)
  dostarczenie tego samego zadania; to samo dotyczy zapisu stanów
  `running`/`succeeded` w `handle()`.
- Twardy timeout zabija cały proces workera (zamierzone zachowanie
  Laravela) — `failed()` jest wywoływane synchronicznie tylko wtedy, gdy
  to była ostatnia próba; w pozostałych przypadkach rekord w tabeli
  `jobs` pozostaje zarezerwowany do upływu `retry_after` (90 s). Stąd
  `restart: on-failure` dla `queue-worker` w `docker-compose.yaml` —
  Docker odtwarza kontener automatycznie. Pełny opis w
  `backend/README.md`.
- Semantyka kolejki to „co najmniej raz”, nie „dokładnie raz”; `/echo` nie
  ma efektów ubocznych, więc powtórne wykonanie jest bezpieczne.

### Demonstracja we frontendzie i polling

`frontend/src/hooks/useTaskPolling.ts` prowadzi cykl
utworzenie → odpytywanie → stan końcowy: po `202` odpytuje
`GET /api/tasks/{id}` co ok. 1 s (kolejne odpytanie dopiero po zakończeniu
poprzedniego), aż do `succeeded`/`failed`, przekroczenia limitu 120 s lub
przerwania przez użytkownika. Limit 120 s jest egzekwowany pojedynczym,
absolutnym `setTimeout` zaplanowanym raz na początku pollingu — obejmuje
więc również aktualnie wykonywane żądanie HTTP, nie tylko odstępy między
odpytaniami; po jego upływie trwające żądanie jest przerywane przez
`AbortController`. Polling zawsze zatrzymuje się przy odmontowaniu
komponentu, nowym zadaniu, zmianie generacji sesji (`sessionEpoch`) lub
stanie końcowym. Formularz na stronie głównej (`src/views/HomeView.tsx`,
sekcja „Zadanie asynchroniczne (demo)”) blokuje ponowne wysłanie w trakcie
trwania zadania, pokazuje wynik lub bezpieczny komunikat błędu, a przycisk
„Przerwij oczekiwanie” tylko przerywa polling po stronie frontendu (nie
anuluje samego zadania w backendzie, które może zostać dokończone przez
`queue-worker`).

## Import przepisów TheMealDB (#52)

Oba endpointy wymagają JWT i mają własne limity na użytkownika.

| Endpoint | Żądanie | Odpowiedź | Limit |
| :--- | :--- | :--- | :--- |
| `GET /api/themealdb/meals` | `?q=` (2–100 znaków) | `200 {"data":{"items":[{external_id,title,category,area,catalog_recipe_id,my_recipe_id}]}}`; błędy źródła: `502`, `503`, `504` | 30/min |
| `POST /api/recipe-imports` | `{"external_id":"52772"}` (tylko to pole) | `200 {"data":{recipe_id,already_exists:true}}` gdy kopia istnieje, inaczej `202 {"data":{id,status}}` | 10/min |

Stan zadania zwraca `GET /api/tasks/{id}` (HTTP 200 także dla `failed`). Wynik:
`{recipe_id, already_exists}`. Kody błędów zadania: `not_found`,
`invalid_source_data`, `upstream_timeout`, `upstream_unavailable`,
`upstream_error`, `internal_error`. Powtórne żądanie w trakcie zadania zwraca to
samo zadanie. Szczegóły przepisu (`GET /api/recipes/{id}`) mają dodatkowe pola
`provenance` i `missing`. Reguły importu: [themealdb-import.md](themealdb-import.md).

## Ograniczenia lokalnej implementacji (demo)

- Trasy `POST /api/tasks`/`GET /api/tasks/{id}` wymagają uwierzytelnienia
  Bearer JWT i kontroli własności (#24); UUID nie jest mechanizmem
  autoryzacji. Od #29 frontend wysyła nagłówek
  `Authorization: Bearer` dla zalogowanego użytkownika. Polling co ok. 1 s
  zbliża się jednak do limitu 60 żądań na minutę dla `GET /api/tasks/{id}`,
  więc długo trwające zadanie może wyczerpać limit.
- Brak endpointu ręcznego retry/cancel; nowe żądanie `POST /api/tasks`
  zawsze tworzy nowe zadanie z nowym UUID.
- Testy PHPUnit weryfikują zachowanie joba i klasyfikację błędów przez
  `Http::fake`/kontrolowane wyjątki; nie odtwarzają rzeczywistego
  harmonogramu backoff kolejki — to zweryfikowano ręcznie (zatrzymanie
  `python-service` i obserwacja logów `queue-worker`), patrz commit/PR.
