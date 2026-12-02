from fastapi.testclient import TestClient

from app.main import app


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
