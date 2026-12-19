# CLAUDE.md — HostPilot MCP & Ops Console

## Cel projektu
Aplikacja wspierająca obsługę usług hostingowych i e-commerce z bezpiecznym serwerem MCP (Python),
backendem w PHP/Symfony, bazą PostgreSQL oraz panelem administracyjnym w React + TypeScript.

## Zasady pracy z kodem i agentami AI
1. **Mały, kontrolowany zakres zmian (small diffs):** realizuj wyłącznie to, o co proszono w bieżącym zadaniu. Nie refaktoryzuj niepowiązanych plików ani nie zmieniaj konfiguracji bez wyraźnej potrzeby.
2. **Brak zaufania do wejść z LLM:** każde wywołanie narzędzia MCP musi przechodzić przez walidację schematu (Pydantic w Pythonie) oraz twardą walidację domenową i sprawdzenie uprawnień w backendzie Symfony.
3. **Bezpieczeństwo operacji:** akcje zmieniające stan usługi (`maintenance`, zmiana konfiguracji, zadania ciężkie) muszą respektować rolę użytkownika, przynależność do `client_account` oraz mechanizm `pending_approvals` (human-in-the-loop).
4. **Auditability:** każda istotna operacja i każda odmowa dostępu lub błąd walidacji powinna mieć odzwierciedlenie w `audit_logs`.
5. **Weryfikacja przed zakończeniem:** po każdej zmianie uruchom odpowiednie testy i narzędzia statycznej analizy (PHPUnit/PHPStan, pytest/ruff/mypy, tsc/vitest). Nie uznawaj zadania za ukończone bez przejścia testów.

## Konwencje techniczne
- **Backend (PHP/Symfony):** ścisłe typowanie (`declare(strict_types=1);`), logika domenowa w serwisach i Voterach, migracje bazy w `backend/migrations/`.
- **MCP Server (Python):** pełne typowanie, jawne schematy parametrów, brak sekretów w kodzie, czytelne komunikaty błędów bez wycieku szczegółów wewnętrznych.
- **Frontend (React + TypeScript):** brak `any` bez uzasadnienia, wyraźne rozdzielenie stanów ładowania, błędów oraz akceptacji akcji (`pending_approvals`).

## Czego unikać
- Nie dodawaj nowych zależności zewnętrznych bez uzasadnienia i sprawdzenia ich utrzymania.
- Nie omijaj warstw autoryzacji ani walidacji „na skróty” w testach lub endpointach pomocniczych.
- Nie generuj fikcyjnych danych produkcyjnych ani nie commituj plików `.env` z sekretami.