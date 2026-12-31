# Tempat Nugas
Web rekomendasi tempat nugas. Stack Laravel, mesin skor pakai Rust (Axum).

## Aturan
- Saya mahasiswa, jelaskan kode yang kamu buat.
- Kerjakan satu fitur per tahap.
- Jangan commit atau push tanpa persetujuan saya.
- Jangan pernah commit file .env.

## Tahap 1
Login, data tempat nugas, dan review.

## Progres
- Selesai: login/role admin, data tempat, review, peta,
  skor rekomendasi (RecommendationService),
  tahap 3 status ramai real-time (Laravel Reverb),
  tahap 4 skor di Rust (Axum) dengan fallback ke PHP,
  tahap 5 ringkasan review AI (Gemini API via Laravel Queue)
