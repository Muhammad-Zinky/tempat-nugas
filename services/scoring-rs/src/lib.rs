pub mod models;
pub mod scoring;

use axum::{
    Json, Router,
    http::StatusCode,
    response::{IntoResponse, Response},
    routing::{get, post},
};
use models::{ErrorResponse, HealthResponse, ScoreRequest};
use scoring::{ScoringError, calculate_recommendations};

async fn health() -> Json<HealthResponse> {
    Json(HealthResponse { status: "ok" })
}

async fn score(Json(payload): Json<ScoreRequest>) -> Response {
    match calculate_recommendations(&payload) {
        Ok(result) => (StatusCode::OK, Json(result)).into_response(),
        Err(ScoringError::InvalidInput(message)) => (
            StatusCode::BAD_REQUEST,
            Json(ErrorResponse { error: message }),
        )
            .into_response(),
    }
}

pub fn build_router() -> Router {
    Router::new()
        .route("/health", get(health))
        .route("/score", post(score))
}

#[cfg(test)]
mod http_tests {
    use super::*;
    use axum::body::Body;
    use axum::http::{Request, StatusCode};
    use http_body_util::BodyExt;
    use models::{PlaceId, ScoreResponse};
    use serde_json::json;
    use tower::ServiceExt;

    #[tokio::test]
    async fn get_health_returns_ok() {
        let app = build_router();

        let response = app
            .oneshot(
                Request::builder()
                    .method("GET")
                    .uri("/health")
                    .body(Body::empty())
                    .unwrap(),
            )
            .await
            .unwrap();

        assert_eq!(response.status(), StatusCode::OK);
        let bytes = response.into_body().collect().await.unwrap().to_bytes();
        let body: serde_json::Value = serde_json::from_slice(&bytes).unwrap();
        assert_eq!(body, json!({ "status": "ok" }));
    }

    #[tokio::test]
    async fn post_score_returns_ranked_and_closed_places() {
        let app = build_router();

        let payload = json!({
            "places": [
                {
                    "id": 1,
                    "latitude": -6.20,
                    "longitude": 106.80,
                    "open_time": "08:00:00",
                    "close_time": "23:00:00",
                    "harga_min": 20000,
                    "wifi_speed": 50.0,
                    "power_outlets": 3,
                    "noise_level": 1
                },
                {
                    "id": 2,
                    "latitude": -6.18,
                    "longitude": 106.78,
                    "open_time": "09:00:00",
                    "close_time": "17:00:00",
                    "harga_min": 40000,
                    "wifi_speed": 80.0,
                    "power_outlets": 3,
                    "noise_level": 3
                }
            ],
            "weights": [0.3, 0.2, 0.2, 0.1, 0.1],
            "user_lat": -6.21,
            "user_lng": 106.81,
            "current_time": "21:00:00"
        });

        let response = app
            .oneshot(
                Request::builder()
                    .method("POST")
                    .uri("/score")
                    .header("content-type", "application/json")
                    .body(Body::from(payload.to_string()))
                    .unwrap(),
            )
            .await
            .unwrap();

        assert_eq!(response.status(), StatusCode::OK);
        let bytes = response.into_body().collect().await.unwrap().to_bytes();
        let parsed: ScoreResponse = serde_json::from_slice(&bytes).unwrap();

        assert_eq!(parsed.ranked_places.len(), 1);
        assert_eq!(parsed.ranked_places[0].id, PlaceId::Int(1));
        assert_eq!(parsed.ranked_places[0].status_label, "Buka");
        assert!((parsed.ranked_places[0].score - 1.0).abs() < 1e-12);

        assert_eq!(parsed.closed_places.len(), 1);
        assert_eq!(parsed.closed_places[0].id, PlaceId::Int(2));
        assert_eq!(parsed.closed_places[0].status_label, "Tutup");
    }

    #[tokio::test]
    async fn post_score_rejects_negative_weight_with_400() {
        let app = build_router();

        let payload = json!({
            "places": [],
            "weights": [-0.2, 0.2, 0.2, 0.2, 0.2],
            "current_time": "12:00:00"
        });

        let response = app
            .oneshot(
                Request::builder()
                    .method("POST")
                    .uri("/score")
                    .header("content-type", "application/json")
                    .body(Body::from(payload.to_string()))
                    .unwrap(),
            )
            .await
            .unwrap();

        assert_eq!(response.status(), StatusCode::BAD_REQUEST);
        let bytes = response.into_body().collect().await.unwrap().to_bytes();
        let body: ErrorResponse = serde_json::from_slice(&bytes).unwrap();
        assert_eq!(body.error, "Bobot tidak boleh bernilai negatif.");
    }
}
