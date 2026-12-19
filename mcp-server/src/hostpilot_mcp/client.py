"""Klient HTTP do Symfony API, przekazujący token i kontekst wywołania MCP."""

from types import TracebackType
from typing import Any, Self

import httpx

from hostpilot_mcp.config import Settings
from hostpilot_mcp.errors import UpstreamUnavailableError, from_http_status


class BackendClient:
    def __init__(
        self, settings: Settings, transport: httpx.AsyncBaseTransport | None = None
    ) -> None:
        self._http = httpx.AsyncClient(
            base_url=str(settings.api_base_url),
            timeout=settings.request_timeout_seconds,
            headers={
                "Authorization": f"Bearer {settings.api_token.get_secret_value()}",
                "Accept": "application/json",
                "X-Actor-Type": "ai_agent_mcp",
            },
            transport=transport,
        )

    async def get_json(self, path: str) -> Any:  # noqa: ANN401 - surowy JSON, walidowany przez wywołującego
        try:
            response = await self._http.get(path)
        except httpx.HTTPError as exc:
            raise UpstreamUnavailableError() from exc
        if response.is_error:
            raise from_http_status(response.status_code)
        return response.json()

    async def aclose(self) -> None:
        await self._http.aclose()

    async def __aenter__(self) -> Self:
        return self

    async def __aexit__(
        self,
        exc_type: type[BaseException] | None,
        exc: BaseException | None,
        tb: TracebackType | None,
    ) -> None:
        await self.aclose()
