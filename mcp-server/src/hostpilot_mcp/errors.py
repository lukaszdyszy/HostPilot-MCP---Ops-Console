"""Spójne mapowanie błędów walidacji i uprawnień na bezpieczne komunikaty."""

from typing import Final

from pydantic import ValidationError


class HostPilotError(Exception):
    """Błąd zwracany do klienta MCP. Komunikat nie zawiera szczegółów wewnętrznych."""

    code: str = "internal_error"
    public_message: str = "Wystąpił błąd wewnętrzny."

    def __init__(self, public_message: str | None = None) -> None:
        if public_message is not None:
            self.public_message = public_message
        super().__init__(self.public_message)


class InvalidArgumentsError(HostPilotError):
    code = "validation_failed"
    public_message = "Nieprawidłowe parametry wywołania narzędzia."


class AccessDeniedError(HostPilotError):
    code = "access_denied"
    public_message = "Brak uprawnień do wykonania tej operacji."


class NotFoundError(HostPilotError):
    code = "not_found"
    public_message = "Nie znaleziono zasobu."


class UpstreamUnavailableError(HostPilotError):
    code = "upstream_unavailable"
    public_message = "Backend jest chwilowo niedostępny."


_STATUS_MAP: Final[dict[int, type[HostPilotError]]] = {
    400: InvalidArgumentsError,
    401: AccessDeniedError,
    403: AccessDeniedError,
    404: NotFoundError,
    422: InvalidArgumentsError,
}


def from_http_status(status_code: int) -> HostPilotError:
    """Mapuje status HTTP z backendu na błąd publiczny (bez treści odpowiedzi)."""
    if status_code >= 500:
        return UpstreamUnavailableError()
    return _STATUS_MAP.get(status_code, HostPilotError)()


def from_validation_error(exc: ValidationError) -> InvalidArgumentsError:
    """Zwraca listę błędnych pól bez wartości wejściowych (mogą pochodzić z LLM)."""
    fields = sorted({".".join(str(p) for p in err["loc"]) or "<root>" for err in exc.errors()})
    return InvalidArgumentsError(f"Nieprawidłowe parametry: {', '.join(fields)}.")
