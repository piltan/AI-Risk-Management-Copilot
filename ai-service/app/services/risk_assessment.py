
import json
import re

import httpx
from pydantic import ValidationError

from app.config import settings
from app.prompts import get_system_prompt, build_user_prompt
from app.schemas import (
    RiskAssessmentRequest,
    RiskAnalysisResult,
)


class AIServiceError(Exception):
    pass


def extract_json(content: str) -> dict:
    content = content.strip()

    # Remove optional Markdown code fences.
    content = re.sub(
        r"^```(?:json)?\s*",
        "",
        content,
        flags=re.IGNORECASE,
    )

    content = re.sub(r"\s*```$", "", content)

    try:
        result = json.loads(content)
    except json.JSONDecodeError as exc:
        raise AIServiceError(
            "The AI provider returned invalid JSON."
        ) from exc

    if not isinstance(result, dict):
        raise AIServiceError(
            "The AI response must be a JSON object."
        )

    return result


async def assess_risk(
    request: RiskAssessmentRequest,
) -> RiskAnalysisResult:

    if not settings.ai_api_key or not settings.ai_model:
        raise AIServiceError(
            "AI provider configuration is incomplete."
        )

    endpoint = (
        settings.ai_api_base_url.rstrip("/")
        + "/chat/completions"
    )

    headers = {
        "Authorization": f"Bearer {settings.ai_api_key}",
        "Content-Type": "application/json",
    }

    payload = {
        "model": settings.ai_model,
        "temperature": settings.ai_temperature,
        "max_tokens": settings.ai_max_tokens,
        "response_format": {
            "type": "json_object"
        },
        "messages": [
            {
                "role": "system",
                "content": get_system_prompt(request.locale),
            },
            {
                "role": "user",
                "content": build_user_prompt(
                    request.description,
                    request.context,
                    request.locale,
                ),
            },
        ],
    }

    try:
        async with httpx.AsyncClient(
            timeout=settings.ai_request_timeout
        ) as client:

            response = await client.post(
                endpoint,
                headers=headers,
                json=payload,
            )

            response.raise_for_status()

            provider_result = response.json()

    except httpx.TimeoutException as exc:
        raise AIServiceError(
            "AI provider request timed out."
        ) from exc

    except httpx.HTTPStatusError as exc:
        raise AIServiceError(
            f"AI provider returned HTTP {exc.response.status_code}."
        ) from exc

    except httpx.RequestError as exc:
        raise AIServiceError(
            "Could not connect to the AI provider."
        ) from exc

    except ValueError as exc:
        raise AIServiceError(
            "AI provider returned an invalid response."
        ) from exc

    try:
        content = provider_result["choices"][0]["message"]["content"]

        if not isinstance(content, str) or not content.strip():
            raise AIServiceError(
                "AI provider returned an empty response."
            )

        data = extract_json(content)

        return RiskAnalysisResult.model_validate(data)

    except (KeyError, IndexError, TypeError) as exc:
        raise AIServiceError(
            "Unexpected AI provider response structure."
        ) from exc

    except ValidationError as exc:
        raise AIServiceError(
            "AI output did not match the required risk schema."
        ) from exc
