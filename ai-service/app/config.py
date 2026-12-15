
from functools import lru_cache

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    app_name: str = "AI Risk Management Service"
    app_env: str = "development"
    app_debug: bool = False

    ai_api_base_url: str = "https://api.openai.com/v1"
    ai_api_key: str = ""
    ai_model: str = ""

    ai_request_timeout: int = Field(default=60, ge=5, le=300)
    ai_temperature: float = Field(default=0.2, ge=0, le=2)
    ai_max_tokens: int = Field(default=2500, ge=500, le=8000)

    # Shared secret used only for Laravel-to-FastAPI communication.
    service_token: str = ""

    allowed_origins: str = (
        "http://localhost:8000,http://127.0.0.1:8000"
    )

    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
    )

    @property
    def cors_origins(self) -> list[str]:
        return [
            origin.strip()
            for origin in self.allowed_origins.split(",")
            if origin.strip()
        ]


@lru_cache
def get_settings() -> Settings:
    return Settings()


settings = get_settings()
