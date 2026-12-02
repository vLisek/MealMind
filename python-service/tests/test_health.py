from fastapi import HTTPException
from fastapi.testclient import TestClient

from app.main import app, create_app


def test_health_check_returns_ok() -> None:
    with TestClient(app) as client:
        response = client.get("/health")

    assert response.status_code == 200
    data = response.json()
    assert data["status"] == "ok"
    assert "service" in data
    assert "environment" in data
    assert "version" in data


def test_unknown_route_returns_json_404() -> None:
    with TestClient(app) as client:
        response = client.get("/non-existent")

    assert response.status_code == 404
    assert response.json() == {"error": "HTTP Error", "detail": "Not Found"}


def test_http_exception_preserves_headers() -> None:
    test_app = create_app()

    @test_app.get("/protected")
    async def protected_route() -> None:
        raise HTTPException(
            status_code=401,
            detail="Unauthorized",
            headers={"WWW-Authenticate": "Bearer"},
        )

    with TestClient(test_app) as client:
        response = client.get("/protected")

    assert response.status_code == 401
    assert response.headers["www-authenticate"] == "Bearer"
    assert response.json() == {"error": "HTTP Error", "detail": "Unauthorized"}


def test_validation_error_omits_input_and_ctx() -> None:
    test_app = create_app()

    @test_app.get("/items/{item_id}")
    async def get_item(item_id: int) -> dict[str, int]:
        return {"item_id": item_id}

    with TestClient(test_app) as client:
        response = client.get("/items/sensitive-raw-value")

    assert response.status_code == 422
    body = response.json()
    assert body["error"] == "Validation Error"
    assert len(body["detail"]) == 1
    assert set(body["detail"][0].keys()) == {"loc", "type", "msg"}
    assert "sensitive-raw-value" not in response.text
