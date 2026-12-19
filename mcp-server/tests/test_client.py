import httpx
import pytest

from hostpilot_mcp.client import BackendClient
from hostpilot_mcp.config import Settings
from hostpilot_mcp.errors import AccessDeniedError


def _settings() -> Settings:
    return Settings.model_validate(
        {"api_base_url": "http://backend.test/api/", "api_token": "test-token"}
    )


async def test_sends_auth_and_actor_headers() -> None:
    seen: dict[str, str] = {}

    def handler(request: httpx.Request) -> httpx.Response:
        seen.update(request.headers)
        return httpx.Response(200, json={"ok": True})

    async with BackendClient(_settings(), transport=httpx.MockTransport(handler)) as client:
        assert await client.get_json("health") == {"ok": True}

    assert seen["authorization"] == "Bearer test-token"
    assert seen["x-actor-type"] == "ai_agent_mcp"


async def test_maps_forbidden_to_access_denied() -> None:
    transport = httpx.MockTransport(lambda _: httpx.Response(403, json={"detail": "internal"}))
    async with BackendClient(_settings(), transport=transport) as client:
        with pytest.raises(AccessDeniedError):
            await client.get_json("services")
