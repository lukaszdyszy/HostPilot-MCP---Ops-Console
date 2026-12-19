import pytest
from pydantic import ValidationError

from hostpilot_mcp.errors import (
    AccessDeniedError,
    InvalidArgumentsError,
    NotFoundError,
    UpstreamUnavailableError,
    from_http_status,
    from_validation_error,
)
from hostpilot_mcp.schemas import ServiceRef


@pytest.mark.parametrize(
    ("status", "expected"),
    [
        (400, InvalidArgumentsError),
        (403, AccessDeniedError),
        (404, NotFoundError),
        (422, InvalidArgumentsError),
        (503, UpstreamUnavailableError),
    ],
)
def test_from_http_status(status: int, expected: type[Exception]) -> None:
    assert isinstance(from_http_status(status), expected)


def test_validation_error_does_not_leak_input() -> None:
    malicious_input = "'; DROP TABLE users; --"
    with pytest.raises(ValidationError) as exc_info:
        ServiceRef.model_validate({"hosting_service_id": malicious_input})
    error = from_validation_error(exc_info.value)
    assert "hosting_service_id" in error.public_message
    assert malicious_input not in error.public_message


def test_service_ref_rejects_unknown_fields() -> None:
    with pytest.raises(ValidationError):
        ServiceRef.model_validate(
            {"hosting_service_id": "7f0c6a8e-6a3b-4c8e-9d1e-2b3c4d5e6f70", "force": True}
        )
