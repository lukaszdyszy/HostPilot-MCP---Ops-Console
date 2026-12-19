"""Konfiguracja z zmiennych środowiskowych (bez sekretów w kodzie)."""

from pydantic import AnyHttpUrl, SecretStr
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="HOSTPILOT_", frozen=True)

    api_base_url: AnyHttpUrl
    api_token: SecretStr
    request_timeout_seconds: float = 10.0
