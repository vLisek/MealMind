from fastapi.testclient import TestClient

from app.main import app


def test_echo_returns_the_same_message() -> None:
    with TestClient(app) as client:
        response = client.post("/echo", json={"message": "Hello"})

    assert response.status_code == 200
    assert response.json() == {"message": "Hello"}


def test_echo_preserves_exact_content_for_valid_messages() -> None:
    # Leading/trailing whitespace and internal newlines are part of the
    # content, not noise to clean up - the service must not alter it.
    message = "  Hello, world!  \nSecond line."

    with TestClient(app) as client:
        response = client.post("/echo", json={"message": message})

    assert response.status_code == 200
    assert response.json() == {"message": message}


def test_echo_requires_a_message_field() -> None:
    with TestClient(app) as client:
        response = client.post("/echo", json={})

    assert response.status_code == 422
    body = response.json()
    assert body["error"] == "Validation Error"
    assert len(body["detail"]) == 1
    assert body["detail"][0]["loc"] == ["body", "message"]


def test_echo_rejects_non_string_message() -> None:
    with TestClient(app) as client:
        response = client.post("/echo", json={"message": 12345})

    assert response.status_code == 422


def test_echo_rejects_empty_string() -> None:
    with TestClient(app) as client:
        response = client.post("/echo", json={"message": ""})

    assert response.status_code == 422


def test_echo_rejects_whitespace_only_message() -> None:
    # Satisfies the length bound (>= 1 char) but carries no real content,
    # and must not leak the raw (here whitespace-shaped) input back out.
    whitespace_only = "   \n\t  "

    with TestClient(app) as client:
        response = client.post("/echo", json={"message": whitespace_only})

    assert response.status_code == 422
    body = response.json()
    assert set(body["detail"][0].keys()) == {"loc", "type", "msg"}


def test_echo_rejects_message_over_1000_characters() -> None:
    with TestClient(app) as client:
        response = client.post("/echo", json={"message": "a" * 1001})

    assert response.status_code == 422


def test_echo_accepts_message_of_exactly_1000_characters() -> None:
    message = "a" * 1000

    with TestClient(app) as client:
        response = client.post("/echo", json={"message": message})

    assert response.status_code == 200
    assert response.json() == {"message": message}


def test_echo_validation_error_does_not_leak_raw_input() -> None:
    secret_like_value = "sensitive-token-abc123"

    with TestClient(app) as client:
        # Trigger a validation error via the type check (not the length/blank
        # checks) so this exercises a different path through Pydantic's
        # error reporting than the whitespace test above.
        response = client.post("/echo", json={"message": [secret_like_value]})

    assert response.status_code == 422
    assert secret_like_value not in response.text
