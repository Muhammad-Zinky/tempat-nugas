use serde::{Deserialize, Serialize};

/// Mendukung ID berupa angka (1, 2, 3) maupun teks ("A", "B") agar 100% kompatibel dengan PHP.
#[derive(Clone, Debug, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(untagged)]
pub enum PlaceId {
    Int(i64),
    Str(String),
}

#[derive(Clone, Debug, Deserialize)]
pub struct PlaceInput {
    pub id: PlaceId,
    #[serde(default)]
    pub latitude: Option<f64>,
    #[serde(default)]
    pub longitude: Option<f64>,
    #[serde(default)]
    pub open_time: Option<String>,
    #[serde(default)]
    pub close_time: Option<String>,
    #[serde(default)]
    pub harga_min: Option<f64>,
    #[serde(default)]
    pub wifi_speed: Option<f64>,
    #[serde(default)]
    pub power_outlets: Option<f64>,
    #[serde(default)]
    pub noise_level: Option<f64>,
}

#[derive(Clone, Debug, Deserialize)]
pub struct ScoreRequest {
    pub places: Vec<PlaceInput>,
    pub weights: Vec<f64>,
    #[serde(default)]
    pub user_lat: Option<f64>,
    #[serde(default)]
    pub user_lng: Option<f64>,
    #[serde(default)]
    pub current_time: Option<String>,
}

#[derive(Clone, Debug, Serialize, Deserialize, PartialEq)]
pub struct RankedPlaceOutput {
    pub id: PlaceId,
    pub distance: Option<f64>,
    pub status_label: String,
    pub score: f64,
}

#[derive(Clone, Debug, Serialize, Deserialize, PartialEq)]
pub struct ClosedPlaceOutput {
    pub id: PlaceId,
    pub distance: Option<f64>,
    pub status_label: String,
}

#[derive(Clone, Debug, Serialize, Deserialize, PartialEq)]
pub struct ScoreResponse {
    pub ranked_places: Vec<RankedPlaceOutput>,
    pub closed_places: Vec<ClosedPlaceOutput>,
}

#[derive(Clone, Debug, Serialize, Deserialize)]
pub struct HealthResponse {
    pub status: &'static str,
}

#[derive(Clone, Debug, Serialize, Deserialize)]
pub struct ErrorResponse {
    pub error: String,
}
