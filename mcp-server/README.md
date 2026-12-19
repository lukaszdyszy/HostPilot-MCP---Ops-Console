# hostpilot-mcp

Serwer MCP pośredniczący między agentem AI a backendem Symfony. Każde wejście z LLM jest
walidowane schematem Pydantic, a decyzje domenowe i autoryzacyjne podejmuje backend.

```bash
python -m venv .venv && . .venv/bin/activate
pip install -e '.[dev]'
pytest && ruff check . && mypy src
```
