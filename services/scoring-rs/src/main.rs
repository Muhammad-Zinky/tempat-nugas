use axum::{Json, Router, routing::get};
use serde::Serialize;
use std::net::SocketAddr;
use tokio::net::TcpListener;

#[derive(Serialize)]
struct HealthResponse {
    status: &'static str,
}

async fn health() -> Json<HealthResponse> {
    Json(HealthResponse { status: "ok" })
}

#[tokio::main]
async fn main() {
    let port: u16 = std::env::var("SCORING_PORT")
        .ok()
        .and_then(|value| value.parse().ok())
        .unwrap_or(8081);

    let addr = SocketAddr::from(([127, 0, 0, 1], port));
    let app = Router::new().route("/health", get(health));

    let listener = TcpListener::bind(addr)
        .await
        .expect("Gagal membuka port server scoring");

    println!("Scoring service berjalan di http://{addr}");

    axum::serve(listener, app)
        .await
        .expect("Server scoring berhenti karena error");
}
