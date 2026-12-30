use scoring_rs::build_router;
use std::net::SocketAddr;
use tokio::net::TcpListener;

#[tokio::main]
async fn main() {
    let port: u16 = std::env::var("SCORING_PORT")
        .ok()
        .and_then(|value| value.parse().ok())
        .unwrap_or(8081);

    let addr = SocketAddr::from(([127, 0, 0, 1], port));
    let app = build_router();

    let listener = TcpListener::bind(addr)
        .await
        .expect("Gagal membuka port server scoring");

    println!("Scoring service berjalan di http://{addr}");

    axum::serve(listener, app)
        .await
        .expect("Server scoring berhenti karena error");
}
