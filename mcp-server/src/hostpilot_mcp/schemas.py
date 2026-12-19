"""Schematy wejścia/wyjścia narzędzi MCP (Pydantic).

Walidacja tutaj jest pierwszą linią obrony; ostateczna walidacja domenowa
i sprawdzenie uprawnień odbywa się w backendzie Symfony.
"""

from datetime import datetime
from enum import StrEnum
from typing import Any
from uuid import UUID

from pydantic import BaseModel, ConfigDict


class StrictModel(BaseModel):
    """Bazowy model: odrzuca nieznane pola i jest niemutowalny."""

    model_config = ConfigDict(extra="forbid", frozen=True, str_strip_whitespace=True)


class ServiceStatus(StrEnum):
    HEALTHY = "healthy"
    DEGRADED = "degraded"
    MAINTENANCE = "maintenance"
    SUSPENDED = "suspended"


class ServiceType(StrEnum):
    WEB_HOSTING = "web_hosting"
    WOOCOMMERCE = "woocommerce"
    CUSTOM_APP = "custom_app"


class ServiceRef(StrictModel):
    """Identyfikator usługi przekazywany przez LLM."""

    hosting_service_id: UUID


class HostingServiceOut(StrictModel):
    id: UUID
    client_account_id: UUID
    domain_name: str
    service_type: ServiceType
    status: ServiceStatus
    ssl_expires_at: datetime | None
    php_version: str | None


class ApprovalRequiredOut(StrictModel):
    """Odpowiedź, gdy akcja trafiła do kolejki pending_approvals."""

    pending_approval_id: UUID
    risk_level: str
    expires_at: datetime
    proposed_arguments: dict[str, Any]
