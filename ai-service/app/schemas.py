
from typing import Literal

from pydantic import BaseModel, Field, ConfigDict, field_validator


RiskResponseType = Literal[
    "avoid",
    "mitigate",
    "transfer",
    "accept",
]


class RiskAssessmentRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")

    description: str = Field(
        min_length=10,
        max_length=10000,
    )

    context: str = Field(
        default="",
        max_length=10000,
    )

    locale: Literal["fa", "en"] = "fa"

    @field_validator("description")
    @classmethod
    def validate_description(cls, value: str) -> str:
        value = value.strip()

        if len(value) < 10:
            raise ValueError(
                "Risk description must contain at least 10 characters."
            )

        return value


class RiskAnalysisResult(BaseModel):
    model_config = ConfigDict(extra="forbid")

    title: str = Field(min_length=3, max_length=250)
    description: str = Field(min_length=10, max_length=5000)

    category: str = Field(
        min_length=2,
        max_length=100,
    )

    context: str = Field(default="", max_length=3000)
    cause: str = Field(min_length=3, max_length=3000)
    consequence: str = Field(min_length=3, max_length=3000)

    likelihood: int = Field(ge=1, le=5)
    impact: int = Field(ge=1, le=5)

    existingControls: str = Field(
        default="",
        max_length=3000,
    )

    recommendedControls: list[str] = Field(
        min_length=1,
        max_length=15,
    )

    treatmentPlan: str = Field(
        min_length=3,
        max_length=5000,
    )

    response: RiskResponseType

    confidence: int = Field(ge=0, le=100)

    assumptions: list[str] = Field(
        default_factory=list,
        max_length=15,
    )


class RiskAssessmentResponse(BaseModel):
    success: bool = True
    data: RiskAnalysisResult
