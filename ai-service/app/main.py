
from fastapi import FastAPI, HTTPException, status
from fastapi.middleware.cors import CORSMiddleware

from app.config import settings
from app.schemas import (
    RiskAssessmentRequest,
    RiskAssessmentResponse,
)
from app.services.risk_assessment import (
    AIServiceError,
    assess_risk,
)


app = FastAPI(
    title=settings.app_name,
    version="0.1.0",
    description=(
        "AI-powered Enterprise Risk Management "
        "and GRC assessment service."
    ),
    debug=settings.app_debug,
)


app.add_middleware(
    CORSMiddleware,
    allow_origins=settings.cors_origins,
    allow_credentials=False,
    allow_methods=["GET", "POST"],
    allow_headers=["Content-Type", "Authorization"],
)


@app.get("/health")
async def health_check():
    return {
        "status": "healthy",
        "service": settings.app_name,
        "version": "0.1.0",
    }


@app.post(
    "/api/v1/risk-assessment",
    response_model=RiskAssessmentResponse,
)
async def risk_assessment(
    request: RiskAssessmentRequest,
):
    try:
        result = await assess_risk(request)

        return RiskAssessmentResponse(
            success=True,
            data=result,
        )

    except AIServiceError as exc:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail=str(exc),
        ) from exc

    except Exception as exc:
        raise HTTPException(
            status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
            detail="An unexpected error occurred.",
        ) from exc
