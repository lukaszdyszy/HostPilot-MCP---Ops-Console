# HostPilot MCP & Ops Console

Obsługa usług hostingowych i e-commerce z bezpiecznym serwerem MCP.

| Katalog       | Technologia                         |
|---------------|-------------------------------------|
| `backend/`    | PHP 8.5, Symfony 8.2, Doctrine      |
| `mcp-server/` | Python, MCP SDK 2.x, Pydantic, httpx |
| `frontend/`   | React 19, TypeScript, Vite, Vitest  |

Zasady pracy (także dla agentów AI): [CLAUDE.md](CLAUDE.md).

## Start lokalny

```bash
cp .env.example .env        # uzupełnij POSTGRES_PASSWORD i HOSTPILOT_API_TOKEN
docker compose up -d database redis
docker compose run --rm backend php bin/console doctrine:migrations:migrate --no-interaction
docker compose up -d backend frontend
```

- Backend: http://127.0.0.1:8000
- Panel: http://127.0.0.1:5173
- PostgreSQL: 127.0.0.1:5432

Serwer MCP działa po stdio: `docker compose run --rm -i mcp`.

## Baza danych

Schemat jest w migracji [backend/migrations/Version20261213000000.php](backend/migrations/Version20261213000000.php)
(źródło: [db.sql](db.sql)). Baza testowa (`hostpilot_test`):

```bash
docker compose run --rm backend php bin/console doctrine:database:create --env=test --if-not-exists
docker compose run --rm backend php bin/console doctrine:migrations:migrate --env=test --no-interaction
```

Nowe migracje piszemy ręcznie w `backend/migrations/`. Dopóki nie ma encji Doctrine,
nie używaj `doctrine:migrations:diff` / `make:migration`: wygenerowałoby DROP TABLE dla całego schematu.

## Testy i analiza statyczna

```bash
# backend
docker compose run --rm backend vendor/bin/phpunit
docker compose run --rm backend vendor/bin/phpstan analyse

# mcp-server
cd mcp-server && python -m venv .venv && .venv/bin/pip install -e '.[dev]'
.venv/bin/pytest && .venv/bin/ruff check . && .venv/bin/mypy src tests

# frontend
cd frontend && npm ci && npm run lint && npm run typecheck && npm test
```
