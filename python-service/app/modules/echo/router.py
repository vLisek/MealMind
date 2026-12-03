"""Demo echo endpoint used to verify Laravel <-> Python service communication.

This endpoint has no side effects (it does not write any data), so it is
always safe to retry. It is the Python-side half of the contract consumed
by the Laravel ``PythonServiceClient`` (see ``backend/app/Services``) and
documented in ``docs/service-communication.md``.
"""

from fastapi import APIRouter
from pydantic import BaseModel, Field, field_validator

router = APIRouter(tags=["echo"])


class EchoRequest(BaseModel):
    """Input contract for POST /echo.

    ``message`` must be a string between 1 and 1000 characters. A string
    made up entirely of whitespace is rejected even though it technically
    satisfies the length bound, since it carries no real content. Valid
    content is never altered (not stripped, not truncated) - the response
    echoes back exactly what was sent.
    """

    message: str = Field(min_length=1, max_length=1000)

    @field_validator("message")
    @classmethod
    def reject_blank_message(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("message must not be blank")

        return value


class EchoResponse(BaseModel):
    message: str


@router.post("/echo", response_model=EchoResponse)
async def echo(payload: EchoRequest) -> EchoResponse:
    return EchoResponse(message=payload.message)
