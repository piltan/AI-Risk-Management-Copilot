
import secrets

from fastapi import Header, HTTPException, status

from app.config import settings


async def require_service_token(
    x_service_token: str | None = Header(
        default=None,
        alias="X-Service-Token",
    ),
) -> None:

    configured_token = settings.service_token

    if not configured_token:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Service authentication is not configured.",
        )

    if not x_service_token:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Missing service authentication token.",
        )

    if not secrets.compare_digest(
        x_service_token,
        configured_token,
    ):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Invalid service authentication token.",
        )
