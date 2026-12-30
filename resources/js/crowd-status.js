const BADGE_STYLES = {
    1: {
        icon: '🟢',
        classes: 'bg-emerald-100 text-emerald-800 border-emerald-200',
    },
    2: {
        icon: '🟡',
        classes: 'bg-amber-100 text-amber-800 border-amber-200',
    },
    3: {
        icon: '🔴',
        classes: 'bg-rose-100 text-rose-800 border-rose-200',
    },
    default: {
        icon: '⚪',
        classes: 'bg-gray-100 text-gray-600 border-gray-200',
    },
};

const ALL_BADGE_CLASSES = [
    'bg-emerald-100', 'text-emerald-800', 'border-emerald-200',
    'bg-amber-100', 'text-amber-800', 'border-amber-200',
    'bg-rose-100', 'text-rose-800', 'border-rose-200',
    'bg-gray-100', 'text-gray-600', 'border-gray-200',
];

function formatRelativeMinutes(isoTimestamp) {
    if (!isoTimestamp) {
        return '';
    }

    const reportedTime = new Date(isoTimestamp).getTime();
    if (Number.isNaN(reportedTime)) {
        return '';
    }

    const diffMinutes = Math.max(0, Math.floor((Date.now() - reportedTime) / 60000));
    if (diffMinutes < 1) {
        return 'baru saja';
    }

    return `${diffMinutes} menit lalu`;
}

export function applyCrowdStatusToDom(placeId, status) {
    if (!placeId || !status) {
        return;
    }

    const level = status.level ? Number(status.level) : null;
    const label = status.label || 'Belum ada laporan terbaru';
    const count = Number(status.active_reports_count || 0);
    const style = BADGE_STYLES[level] || BADGE_STYLES.default;

    document.querySelectorAll(`[data-crowd-badge="${placeId}"]`).forEach((badge) => {
        badge.classList.remove(...ALL_BADGE_CLASSES);
        badge.classList.add(...style.classes.split(' '));

        if (badge.dataset.crowdVariant === 'detail') {
            badge.textContent = `${style.icon} ${label}`;
        } else if (level) {
            badge.textContent = `${style.icon} ${label} (${count} laporan)`;
        } else {
            badge.textContent = `${style.icon} Belum ada laporan terbaru`;
        }
    });

    document.querySelectorAll(`[data-crowd-meta="${placeId}"]`).forEach((meta) => {
        if (level && count > 0) {
            const rel = formatRelativeMinutes(status.last_reported_at);
            meta.textContent = rel
                ? `${count} pelapor aktif · diperbarui ${rel}`
                : `${count} pelapor aktif`;
        } else {
            meta.textContent = 'Belum ada laporan dalam 60 menit terakhir';
        }
    });
}

function setFeedback(el, message, tone = 'info') {
    if (!el) {
        return;
    }

    const tones = {
        info: 'bg-blue-50 text-blue-800 border-blue-200',
        success: 'bg-emerald-50 text-emerald-800 border-emerald-200',
        error: 'bg-rose-50 text-rose-800 border-rose-200',
        warning: 'bg-amber-50 text-amber-800 border-amber-200',
    };

    el.className = `mt-4 p-3 rounded-md border text-sm ${tones[tone] || tones.info}`;
    el.textContent = message;
    el.classList.remove('hidden');
}

function initDetailPage(panel) {
    const placeId = Number(panel.dataset.placeId);
    const reportUrl = panel.dataset.reportUrl;
    const statusUrl = panel.dataset.statusUrl;
    const loginUrl = panel.dataset.loginUrl;
    const isAuthenticated = panel.dataset.authenticated === '1';
    const feedbackEl = document.getElementById('crowd-report-feedback');
    const buttons = panel.querySelectorAll('[data-crowd-report-btn]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const setButtonsDisabled = (disabled) => {
        buttons.forEach((btn) => {
            btn.disabled = disabled;
            btn.classList.toggle('opacity-60', disabled);
            btn.classList.toggle('cursor-not-allowed', disabled);
        });
    };

    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!isAuthenticated) {
                window.location.href = loginUrl;
                return;
            }

            if (!navigator.geolocation) {
                setFeedback(
                    feedbackEl,
                    'Browser Anda tidak mendukung fitur lokasi (Geolocation), sehingga laporan tidak dapat dikirim.',
                    'error'
                );
                return;
            }

            const crowdLevel = Number(btn.dataset.level);
            setButtonsDisabled(true);
            setFeedback(feedbackEl, 'Mendeteksi lokasi Anda untuk memverifikasi jarak...', 'info');

            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    setFeedback(feedbackEl, 'Mengirim laporan status keramaian...', 'info');

                    try {
                        const response = await fetch(reportUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                crowd_level: crowdLevel,
                                latitude: position.coords.latitude,
                                longitude: position.coords.longitude,
                            }),
                        });

                        if (response.status === 401) {
                            window.location.href = loginUrl;
                            return;
                        }

                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            let message = data.message || 'Gagal mengirim laporan status keramaian.';
                            if (response.status === 429 && message === 'Too Many Attempts.') {
                                message = 'Terlalu banyak percobaan laporan. Silakan tunggu beberapa menit sebelum mencoba lagi.';
                            }
                            setFeedback(feedbackEl, message, response.status === 429 ? 'warning' : 'error');
                            return;
                        }

                        if (data.crowd_status) {
                            applyCrowdStatusToDom(placeId, data.crowd_status);
                        }

                        setFeedback(
                            feedbackEl,
                            data.message || 'Terima kasih! Laporan status ramai berhasil dikirim.',
                            'success'
                        );
                    } catch (err) {
                        setFeedback(
                            feedbackEl,
                            'Tidak dapat terhubung ke server. Periksa koneksi internet Anda lalu coba lagi.',
                            'error'
                        );
                    } finally {
                        setButtonsDisabled(false);
                    }
                },
                (geoError) => {
                    setButtonsDisabled(false);

                    let message = 'Gagal mendeteksi lokasi Anda. Silakan coba lagi.';
                    if (geoError.code === 1) {
                        message = 'Izin lokasi ditolak. Aktifkan izin akses lokasi di browser Anda untuk melaporkan status keramaian.';
                    } else if (geoError.code === 2) {
                        message = 'Lokasi Anda tidak dapat dideteksi saat ini. Pastikan GPS atau layanan lokasi perangkat aktif.';
                    } else if (geoError.code === 3) {
                        message = 'Waktu pendeteksian lokasi habis. Silakan coba lagi.';
                    }

                    setFeedback(feedbackEl, message, 'error');
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0,
                }
            );
        });
    });

    // Real-time listener via Laravel Echo (aman jika Reverb mati)
    if (window.Echo) {
        try {
            window.Echo.channel(`tempat-nugas.${placeId}`)
                .listen('CrowdStatusUpdated', (payload) => {
                    applyCrowdStatusToDom(payload.tempat_nugas_id, payload);
                });
        } catch (err) {
            console.warn('Gagal berlangganan channel Reverb detail:', err);
        }
    }

    // Penyegaran berkala tiap 1 menit agar laporan kedaluwarsa otomatis diperbarui
    if (statusUrl) {
        window.setInterval(async () => {
            try {
                const response = await fetch(statusUrl, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                if (data.crowd_status) {
                    applyCrowdStatusToDom(placeId, data.crowd_status);
                }
            } catch (_) {
                // Abaikan error jaringan sementara; penyegaran berikutnya tetap berjalan
            }
        }, 60000);
    }
}

function initListPage(listContainer) {
    const statusesUrl = listContainer.dataset.crowdStatusesUrl;
    const badges = document.querySelectorAll('[data-crowd-badge]');
    if (badges.length === 0) {
        return;
    }

    const placeIds = Array.from(
        new Set(Array.from(badges).map((el) => el.dataset.crowdBadge).filter(Boolean))
    );

    // Real-time listener via Laravel Echo (aman jika Reverb mati)
    if (window.Echo) {
        try {
            window.Echo.channel('tempat-nugas')
                .listen('CrowdStatusUpdated', (payload) => {
                    applyCrowdStatusToDom(payload.tempat_nugas_id, payload);
                });
        } catch (err) {
            console.warn('Gagal berlangganan channel Reverb daftar:', err);
        }
    }

    // Penyegaran berkala tiap 1 menit (1 request batch untuk seluruh kartu di halaman)
    if (statusesUrl && placeIds.length > 0) {
        window.setInterval(async () => {
            try {
                const url = `${statusesUrl}?ids=${encodeURIComponent(placeIds.join(','))}`;
                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                if (data.statuses && typeof data.statuses === 'object') {
                    Object.entries(data.statuses).forEach(([id, status]) => {
                        applyCrowdStatusToDom(Number(id), status);
                    });
                }
            } catch (_) {
                // Abaikan error jaringan sementara
            }
        }, 60000);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const detailPanel = document.getElementById('crowd-report-panel');
    if (detailPanel) {
        initDetailPage(detailPanel);
    }

    const listContainer = document.querySelector('[data-crowd-statuses-url]');
    if (listContainer) {
        initListPage(listContainer);
    }
});
