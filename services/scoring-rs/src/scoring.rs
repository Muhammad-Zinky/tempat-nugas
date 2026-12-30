use crate::models::{
    ClosedPlaceOutput, PlaceInput, RankedPlaceOutput, ScoreRequest, ScoreResponse,
};
use std::time::{SystemTime, UNIX_EPOCH};

#[derive(Debug, PartialEq, Eq)]
pub enum ScoringError {
    InvalidInput(String),
}

struct EvaluatedOpenPlace<'a> {
    input: &'a PlaceInput,
    distance: Option<f64>,
    status_label: &'static str,
}

/// Hitung jarak dua koordinat dalam kilometer menggunakan rumus Haversine (identik dengan PHP).
pub fn calculate_haversine(lat1: f64, lon1: f64, lat2: f64, lon2: f64) -> f64 {
    let earth_radius_km = 6371.0_f64;

    let d_lat = (lat2 - lat1).to_radians();
    let d_lon = (lon2 - lon1).to_radians();

    let a = (d_lat / 2.0).sin() * (d_lat / 2.0).sin()
        + lat1.to_radians().cos()
            * lat2.to_radians().cos()
            * (d_lon / 2.0).sin()
            * (d_lon / 2.0).sin();

    let c = 2.0 * a.sqrt().atan2((1.0 - a).sqrt());

    earth_radius_km * c
}

/// Normalisasi waktu target ke format "HH:MM:SS" (Asia/Jakarta / WIB jika kosong).
pub fn normalize_current_time_hms(current_time: Option<&str>) -> Result<String, ScoringError> {
    match current_time.map(str::trim).filter(|s| !s.is_empty()) {
        Some(raw) => parse_to_hms(raw),
        None => Ok(current_jakarta_hms()),
    }
}

fn parse_to_hms(raw: &str) -> Result<String, ScoringError> {
    let parts: Vec<&str> = raw.split(':').collect();
    if parts.len() != 2 && parts.len() != 3 {
        return Err(ScoringError::InvalidInput(
            "Format current_time harus HH:MM atau HH:MM:SS.".to_string(),
        ));
    }

    let hour: u8 = parts[0].parse().map_err(|_| {
        ScoringError::InvalidInput("Jam pada current_time tidak valid.".to_string())
    })?;
    let minute: u8 = parts[1].parse().map_err(|_| {
        ScoringError::InvalidInput("Menit pada current_time tidak valid.".to_string())
    })?;
    let second: u8 = if parts.len() == 3 {
        parts[2].parse().map_err(|_| {
            ScoringError::InvalidInput("Detik pada current_time tidak valid.".to_string())
        })?
    } else {
        0
    };

    if hour > 23 || minute > 59 || second > 59 {
        return Err(ScoringError::InvalidInput(
            "Nilai waktu current_time berada di luar rentang 00:00:00 - 23:59:59.".to_string(),
        ));
    }

    Ok(format!("{hour:02}:{minute:02}:{second:02}"))
}

fn current_jakarta_hms() -> String {
    // WIB (Asia/Jakarta) selalu UTC+7 tanpa Daylight Saving Time
    let utc_secs = SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap_or_default()
        .as_secs();
    let jakarta_secs = (utc_secs + 7 * 3600) % 86_400;
    let hour = jakarta_secs / 3600;
    let minute = (jakarta_secs % 3600) / 60;
    let second = jakarta_secs % 60;

    format!("{hour:02}:{minute:02}:{second:02}")
}

/// Evaluasi status buka/tutup tempat nugas mengikuti aturan RecommendationService.php.
pub fn evaluate_open_status(
    open_time: Option<&str>,
    close_time: Option<&str>,
    current_time_hms: &str,
) -> (bool, &'static str) {
    let open = open_time.unwrap_or("").trim();
    let close = close_time.unwrap_or("").trim();

    if open.is_empty() || close.is_empty() {
        return (true, "Jam buka belum diketahui");
    }

    if open == close {
        // Buka 24 jam
        return (true, "Buka");
    }

    let is_open = if open < close {
        // Jam operasional normal di hari yang sama
        current_time_hms >= open && current_time_hms < close
    } else {
        // Jam operasional melewati tengah malam (overnight)
        current_time_hms >= open || current_time_hms < close
    };

    if is_open {
        (true, "Buka")
    } else {
        (false, "Tutup")
    }
}

fn min_max(values: impl Iterator<Item = f64>) -> (f64, f64) {
    let mut min_val: Option<f64> = None;
    let mut max_val: Option<f64> = None;

    for v in values {
        min_val = Some(match min_val {
            Some(curr) => curr.min(v),
            None => v,
        });
        max_val = Some(match max_val {
            Some(curr) => curr.max(v),
            None => v,
        });
    }

    match (min_val, max_val) {
        (Some(min_v), Some(max_v)) => (min_v, max_v),
        _ => (0.0, 0.0),
    }
}

/// Hitung skor rekomendasi dan urutkan tempat buka dari skor tertinggi (identik dengan PHP).
pub fn calculate_recommendations(req: &ScoreRequest) -> Result<ScoreResponse, ScoringError> {
    // 1. Validasi bobot negatif / tidak valid
    for &w in &req.weights {
        if !w.is_finite() || w < 0.0 {
            return Err(ScoringError::InvalidInput(
                "Bobot tidak boleh bernilai negatif.".to_string(),
            ));
        }
    }

    if let Some(lat) = req.user_lat
        && (!lat.is_finite() || !(-90.0..=90.0).contains(&lat))
    {
        return Err(ScoringError::InvalidInput(
            "Koordinat user_lat tidak valid.".to_string(),
        ));
    }

    if let Some(lng) = req.user_lng
        && (!lng.is_finite() || !(-180.0..=180.0).contains(&lng))
    {
        return Err(ScoringError::InvalidInput(
            "Koordinat user_lng tidak valid.".to_string(),
        ));
    }

    let current_time_hms = normalize_current_time_hms(req.current_time.as_deref())?;

    let mut open_places: Vec<EvaluatedOpenPlace<'_>> = Vec::new();
    let mut closed_places: Vec<ClosedPlaceOutput> = Vec::new();

    // 2. Pisahkan tempat yang buka dan tutup + hitung jarak Haversine
    for place in &req.places {
        let distance = match (req.user_lat, req.user_lng, place.latitude, place.longitude) {
            (Some(u_lat), Some(u_lng), Some(p_lat), Some(p_lng)) => {
                Some(calculate_haversine(u_lat, u_lng, p_lat, p_lng))
            }
            _ => None,
        };

        let (is_open, status_label) = evaluate_open_status(
            place.open_time.as_deref(),
            place.close_time.as_deref(),
            &current_time_hms,
        );

        if is_open {
            open_places.push(EvaluatedOpenPlace {
                input: place,
                distance,
                status_label,
            });
        } else {
            closed_places.push(ClosedPlaceOutput {
                id: place.id.clone(),
                distance,
                status_label: status_label.to_string(),
            });
        }
    }

    if open_places.is_empty() {
        return Ok(ScoreResponse {
            ranked_places: Vec::new(),
            closed_places,
        });
    }

    // 3. Hitung min & max dinamis khusus dari tempat buka yang datanya tidak kosong (null dikecualikan)
    let (min_dist, max_dist) = min_max(open_places.iter().filter_map(|p| p.distance));
    let (min_price, max_price) = min_max(open_places.iter().filter_map(|p| p.input.harga_min));
    let (min_wifi, max_wifi) = min_max(open_places.iter().filter_map(|p| p.input.wifi_speed));

    let mut w_dist = req.weights.first().copied().unwrap_or(0.0);
    let w_price = req.weights.get(1).copied().unwrap_or(0.0);
    let w_wifi = req.weights.get(2).copied().unwrap_or(0.0);
    let w_outlets = req.weights.get(3).copied().unwrap_or(0.0);
    let w_noise = req.weights.get(4).copied().unwrap_or(0.0);

    // Jika koordinat user tidak diberikan, bobot jarak dinonaktifkan
    if req.user_lat.is_none() || req.user_lng.is_none() {
        w_dist = 0.0;
    }

    // 4. Normalisasi kriteria & hitung rata-rata berbobot tiap tempat buka
    let mut ranked_places: Vec<RankedPlaceOutput> = open_places
        .into_iter()
        .map(|place| {
            let mut scores: Vec<f64> = Vec::with_capacity(5);
            let mut active_weights: Vec<f64> = Vec::with_capacity(5);

            // Jarak (semakin dekat semakin baik)
            if w_dist > 0.0 {
                let norm_dist = match place.distance {
                    Some(d) if max_dist != min_dist => 1.0 - ((d - min_dist) / (max_dist - min_dist)),
                    _ => 1.0,
                };
                scores.push(w_dist * norm_dist);
                active_weights.push(w_dist);
            }

            // Harga minimum (semakin murah semakin baik; data kosong bernilai netral 0.5)
            if w_price > 0.0 {
                match place.input.harga_min {
                    Some(price) => {
                        let norm_price = if max_price != min_price {
                            1.0 - ((price - min_price) / (max_price - min_price))
                        } else {
                            1.0
                        };
                        scores.push(w_price * norm_price);
                    }
                    None => scores.push(w_price * 0.5),
                }
                active_weights.push(w_price);
            }

            // Kecepatan WiFi (semakin cepat semakin baik; data kosong bernilai netral 0.5)
            if w_wifi > 0.0 {
                match place.input.wifi_speed {
                    Some(wifi) => {
                        let norm_wifi = if max_wifi != min_wifi {
                            (wifi - min_wifi) / (max_wifi - min_wifi)
                        } else {
                            1.0
                        };
                        scores.push(w_wifi * norm_wifi);
                    }
                    None => scores.push(w_wifi * 0.5),
                }
                active_weights.push(w_wifi);
            }

            // Colokan listrik (skala 1-3, default 2 jika kosong)
            if w_outlets > 0.0 {
                let outlets = place.input.power_outlets.unwrap_or(2.0);
                let norm_outlets = (outlets - 1.0) / 2.0;
                scores.push(w_outlets * norm_outlets);
                active_weights.push(w_outlets);
            }

            // Tingkat kebisingan (skala 1-3, semakin tenang/kecil semakin baik, default 2 jika kosong)
            if w_noise > 0.0 {
                let noise = place.input.noise_level.unwrap_or(2.0);
                let norm_noise = 1.0 - ((noise - 1.0) / 2.0);
                scores.push(w_noise * norm_noise);
                active_weights.push(w_noise);
            }

            let sum_weights: f64 = active_weights.iter().sum();
            let score = if sum_weights > 0.0 {
                scores.iter().sum::<f64>() / sum_weights
            } else {
                0.5
            };

            RankedPlaceOutput {
                id: place.input.id.clone(),
                distance: place.distance,
                status_label: place.status_label.to_string(),
                score,
            }
        })
        .collect();

    // 5. Urutkan menurun berdasarkan skor menggunakan stable sort (`sort_by`)
    // agar urutan saat skor seri sama persis dengan `usort` di PHP 8+.
    ranked_places.sort_by(|a, b| b.score.total_cmp(&a.score));

    Ok(ScoreResponse {
        ranked_places,
        closed_places,
    })
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::models::PlaceId;

    fn sample_place(id: PlaceId) -> PlaceInput {
        PlaceInput {
            id,
            latitude: Some(-6.2),
            longitude: Some(106.8),
            open_time: Some("08:00:00".to_string()),
            close_time: Some("22:00:00".to_string()),
            harga_min: Some(20_000.0),
            wifi_speed: Some(50.0),
            power_outlets: Some(2.0),
            noise_level: Some(2.0),
        }
    }

    #[test]
    fn rejects_negative_weights() {
        let req = ScoreRequest {
            places: vec![],
            weights: vec![-0.1, 0.2, 0.2, 0.2, 0.3],
            user_lat: None,
            user_lng: None,
            current_time: Some("12:00:00".to_string()),
        };

        let err = calculate_recommendations(&req).unwrap_err();
        assert_eq!(
            err,
            ScoringError::InvalidInput("Bobot tidak boleh bernilai negatif.".to_string())
        );
    }

    #[test]
    fn handles_open_closed_overnight_24h_and_unknown_hours() {
        let places = vec![
            PlaceInput {
                id: PlaceId::Int(1),
                open_time: Some("08:00:00".to_string()),
                close_time: Some("22:00:00".to_string()),
                ..sample_place(PlaceId::Int(1))
            },
            PlaceInput {
                id: PlaceId::Int(2),
                open_time: Some("20:00:00".to_string()),
                close_time: Some("04:00:00".to_string()),
                ..sample_place(PlaceId::Int(2))
            },
            PlaceInput {
                id: PlaceId::Int(3),
                open_time: Some("10:00:00".to_string()),
                close_time: Some("10:00:00".to_string()),
                ..sample_place(PlaceId::Int(3))
            },
            PlaceInput {
                id: PlaceId::Int(4),
                open_time: None,
                close_time: None,
                ..sample_place(PlaceId::Int(4))
            },
        ];

        let req = ScoreRequest {
            places,
            weights: vec![0.2, 0.2, 0.2, 0.2, 0.2],
            user_lat: Some(-6.1),
            user_lng: Some(106.8),
            current_time: Some("23:30:00".to_string()),
        };

        let res = calculate_recommendations(&req).unwrap();
        let ranked_ids: Vec<PlaceId> = res.ranked_places.iter().map(|p| p.id.clone()).collect();
        let closed_ids: Vec<PlaceId> = res.closed_places.iter().map(|p| p.id.clone()).collect();

        assert!(ranked_ids.contains(&PlaceId::Int(2)));
        assert!(ranked_ids.contains(&PlaceId::Int(3)));
        assert!(ranked_ids.contains(&PlaceId::Int(4)));
        assert_eq!(closed_ids, vec![PlaceId::Int(1)]);
        assert_eq!(res.closed_places[0].status_label, "Tutup");

        let unknown_place = res
            .ranked_places
            .iter()
            .find(|p| p.id == PlaceId::Int(4))
            .unwrap();
        assert_eq!(unknown_place.status_label, "Jam buka belum diketahui");
    }

    #[test]
    fn handles_missing_data_with_neutral_value_excluded_from_min_max() {
        let places = vec![
            PlaceInput {
                id: PlaceId::Int(1),
                harga_min: Some(10_000.0),
                wifi_speed: None, // Data kosong -> bernilai netral 0.5
                power_outlets: Some(3.0),
                noise_level: Some(1.0),
                ..sample_place(PlaceId::Int(1))
            },
            PlaceInput {
                id: PlaceId::Int(2),
                harga_min: Some(20_000.0),
                wifi_speed: Some(50.0), // Satu-satunya data wifi -> min=max=50 -> norm=1.0
                power_outlets: Some(2.0),
                noise_level: Some(2.0),
                ..sample_place(PlaceId::Int(2))
            },
        ];

        let req = ScoreRequest {
            places,
            weights: vec![0.2, 0.2, 0.2, 0.2, 0.2],
            user_lat: Some(-6.1),
            user_lng: Some(106.8),
            current_time: Some("12:00:00".to_string()),
        };

        let res = calculate_recommendations(&req).unwrap();
        assert_eq!(res.ranked_places.len(), 2);

        // Place 1: dist=1.0, price=1.0, wifi=0.5, outlets=1.0, noise=1.0 -> rata-rata = 4.5 / 5 = 0.9
        // Place 2: dist=1.0, price=0.0, wifi=1.0, outlets=0.5, noise=0.5 -> rata-rata = 3.0 / 5 = 0.6
        assert_eq!(res.ranked_places[0].id, PlaceId::Int(1));
        assert!((res.ranked_places[0].score - 0.9).abs() < 1e-12);
        assert_eq!(res.ranked_places[1].id, PlaceId::Int(2));
        assert!((res.ranked_places[1].score - 0.6).abs() < 1e-12);
    }

    #[test]
    fn matches_three_places_example_calculation_from_php() {
        let places = vec![
            PlaceInput {
                id: PlaceId::Str("A".to_string()),
                latitude: Some(-6.20),
                longitude: Some(106.80),
                open_time: Some("08:00:00".to_string()),
                close_time: Some("23:00:00".to_string()),
                harga_min: Some(20_000.0),
                wifi_speed: Some(50.0),
                power_outlets: Some(3.0),
                noise_level: Some(1.0),
            },
            PlaceInput {
                id: PlaceId::Str("B".to_string()),
                latitude: Some(-6.25),
                longitude: Some(106.85),
                open_time: Some("20:00:00".to_string()),
                close_time: Some("04:00:00".to_string()),
                harga_min: Some(15_000.0),
                wifi_speed: Some(20.0),
                power_outlets: Some(2.0),
                noise_level: Some(2.0),
            },
            PlaceInput {
                id: PlaceId::Str("C".to_string()),
                latitude: Some(-6.18),
                longitude: Some(106.78),
                open_time: Some("09:00:00".to_string()),
                close_time: Some("17:00:00".to_string()),
                harga_min: Some(40_000.0),
                wifi_speed: Some(80.0),
                power_outlets: Some(3.0),
                noise_level: Some(3.0),
            },
        ];

        let req = ScoreRequest {
            places,
            weights: vec![0.3, 0.2, 0.2, 0.1, 0.1],
            user_lat: Some(-6.21),
            user_lng: Some(106.81),
            current_time: Some("21:00:00".to_string()),
        };

        let res = calculate_recommendations(&req).unwrap();

        assert_eq!(res.closed_places.len(), 1);
        assert_eq!(res.closed_places[0].id, PlaceId::Str("C".to_string()));
        assert_eq!(res.closed_places[0].status_label, "Tutup");

        assert_eq!(res.ranked_places.len(), 2);
        assert_eq!(res.ranked_places[0].id, PlaceId::Str("A".to_string()));
        assert_eq!(res.ranked_places[1].id, PlaceId::Str("B".to_string()));
        assert!((res.ranked_places[0].score - (0.7 / 0.9)).abs() < 1e-12);
        assert!((res.ranked_places[1].score - (0.3 / 0.9)).abs() < 1e-12);
    }

    #[test]
    fn preserves_input_order_when_scores_are_tied() {
        // Tiga tempat dengan skor akhir identik tetapi urutan ID tidak berurutan (30, 10, 20)
        // Harus mempertahankan urutan input [30, 10, 20] sama seperti stable usort di PHP 8+.
        let places = vec![
            PlaceInput {
                id: PlaceId::Int(30),
                harga_min: Some(15_000.0), // termurah (norm=1.0)
                wifi_speed: Some(20.0),    // terlambat (norm=0.0)
                ..sample_place(PlaceId::Int(30))
            },
            PlaceInput {
                id: PlaceId::Int(10),
                harga_min: Some(25_000.0), // termahal (norm=0.0)
                wifi_speed: Some(60.0),    // tercepat (norm=1.0)
                ..sample_place(PlaceId::Int(10))
            },
            PlaceInput {
                id: PlaceId::Int(20),
                harga_min: Some(20_000.0), // tengah (norm=0.5)
                wifi_speed: Some(40.0),    // tengah (norm=0.5)
                ..sample_place(PlaceId::Int(20))
            },
        ];

        let req = ScoreRequest {
            places,
            weights: vec![0.0, 0.5, 0.5, 0.0, 0.0],
            user_lat: None,
            user_lng: None,
            current_time: Some("14:00:00".to_string()),
        };

        let res = calculate_recommendations(&req).unwrap();
        let ids: Vec<PlaceId> = res.ranked_places.iter().map(|p| p.id.clone()).collect();

        assert_eq!(
            ids,
            vec![PlaceId::Int(30), PlaceId::Int(10), PlaceId::Int(20)]
        );
        for p in &res.ranked_places {
            assert!((p.score - 0.5).abs() < 1e-12);
        }
    }

    #[test]
    fn falls_back_to_neutral_score_when_all_active_weights_are_zero() {
        // Hanya bobot jarak yang > 0, tetapi user_lat/user_lng kosong -> semua bobot aktif = 0 -> skor = 0.5
        let req = ScoreRequest {
            places: vec![sample_place(PlaceId::Int(1))],
            weights: vec![0.8, 0.0, 0.0, 0.0, 0.0],
            user_lat: None,
            user_lng: None,
            current_time: Some("10:00".to_string()),
        };

        let res = calculate_recommendations(&req).unwrap();
        assert_eq!(res.ranked_places.len(), 1);
        assert_eq!(res.ranked_places[0].distance, None);
        assert!((res.ranked_places[0].score - 0.5).abs() < 1e-12);
    }
}
