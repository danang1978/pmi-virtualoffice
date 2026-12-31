<?php
use App\Services\PresensiPoskoService;

$csrfToken = \App\Core\CSRF::token();
$isVerified = !empty($session);
$namaPosko = (string) ($settings['nama_posko'] ?? 'Posko PMI Provinsi Jawa Tengah');
$radiusMeter = (int) ($settings['radius_meter'] ?? 100);
$geofenceOn = !empty($settings['geofence_enabled']);
$hasCheckIn = !empty($todayLog['checkin_at']);
$hasCheckOut = !empty($todayLog['checkout_at']);
$logoPath = trim((string) ($appSettings['official_logo_path'] ?? ''));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
  <title><?= e($pageTitle ?? 'Presensi Petugas Piket Posko — PMI Jawa Tengah') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    :root {
      --pmi-red: #D71920;
      --pmi-dark: #991B1B;
      --pmi-soft: #FEF2F2;
    }
    body {
      background: #f4f6f9;
      font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      color: #0f172a;
      min-height: 100vh;
    }
    .presensi-shell {
      max-width: 500px;
      margin: 0 auto;
      padding: 16px 14px 36px;
    }
    .pmi-header {
      background: linear-gradient(135deg, #991B1B 0%, #D71920 65%, #EF4444 100%);
      color: #fff;
      border-radius: 18px;
      padding: 18px 20px;
      box-shadow: 0 10px 26px rgba(215, 25, 32, .22);
      margin-bottom: 14px;
    }
    .pmi-logo-pill {
      width: 52px;
      height: 52px;
      border-radius: 12px;
      background: #fff;
      color: var(--pmi-red);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 4px;
      overflow: hidden;
      flex-shrink: 0;
    }
    .card-clean {
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 16px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, .04);
      margin-bottom: 12px;
    }
    .avatar-circle {
      width: 52px;
      height: 52px;
      border-radius: 50%;
      background: var(--pmi-soft);
      color: var(--pmi-red);
      font-weight: 800;
      font-size: 1.25rem;
      display: flex;
      align-items: center;
      justify-content: center;
      border: 2px solid #fecaca;
      flex-shrink: 0;
    }
    .btn-wa-verify {
      background: #16A34A;
      border: none;
      color: #fff;
      font-weight: 700;
      padding: 14px 18px;
      border-radius: 14px;
      font-size: 1rem;
      box-shadow: 0 8px 20px rgba(22, 163, 74, .25);
    }
    .btn-wa-verify:hover { background: #15803D; color: #fff; }
    .btn-presensi-main {
      width: 100%;
      padding: 16px 20px;
      font-size: 1.08rem;
      font-weight: 800;
      border-radius: 14px;
      letter-spacing: .02em;
    }
    .clock-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 12px;
      text-align: center;
    }
    .clock-time {
      font-size: 1.85rem;
      font-weight: 800;
      color: var(--pmi-red);
      font-variant-numeric: tabular-nums;
      line-height: 1.1;
    }
    .gps-metric {
      background: #f8fafc;
      border-radius: 10px;
      padding: 8px 10px;
      border: 1px solid #e2e8f0;
    }
    .gps-metric .lbl { font-size: 0.7rem; color: #64748b; text-transform: uppercase; font-weight: 600; }
    .gps-metric .val { font-size: 0.86rem; font-weight: 700; color: #0f172a; }
  </style>
</head>
<body>
  <div class="presensi-shell">
    <!-- Top Branding -->
    <div class="pmi-header">
      <div class="d-flex align-items-center gap-3">
        <div class="pmi-logo-pill">
          <?php if ($logoPath !== ''): ?>
            <img src="<?= e(url($logoPath)) ?>" alt="Logo Resmi PMI" style="width:100%;height:100%;object-fit:contain;">
          <?php else: ?>
            <svg viewBox="0 0 100 100" width="40" height="40" aria-label="Logo PMI">
              <g fill="none" stroke="#D71920" stroke-width="5" stroke-linejoin="round">
                <circle cx="50" cy="24" r="16"/>
                <circle cx="75" cy="42" r="16"/>
                <circle cx="65" cy="72" r="16"/>
                <circle cx="35" cy="72" r="16"/>
                <circle cx="25" cy="42" r="16"/>
              </g>
              <circle cx="50" cy="50" r="24" fill="#fff"/>
              <path d="M43 32 H57 V43 H68 V57 H57 V68 H43 V57 H32 V43 H43 Z" fill="#D71920"/>
            </svg>
          <?php endif; ?>
        </div>
        <div>
          <div class="fw-bold" style="font-size:1.06rem;letter-spacing:.02em;">PRESENSI PETUGAS PIKET POSKO</div>
          <div class="opacity-90" style="font-size:0.84rem;">PMI Provinsi Jawa Tengah</div>
        </div>
      </div>
    </div>

    <?php if (!$isVerified): ?>
      <!-- STATE A: BELUM TERVERIFIKASI WHATSAPP -->
      <div class="card-clean">
        <div class="text-center mb-3">
          <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success mb-2" style="width:62px;height:62px;font-size:1.9rem;">
            <i class="fa-brands fa-whatsapp"></i>
          </div>
          <h5 class="fw-bold mb-1">Verifikasi Identitas Petugas</h5>
          <p class="text-muted small mb-0">
            Verifikasi cukup dilakukan <strong>1 kali</strong> melalui WhatsApp untuk mengenali identitas pegawai Anda secara otomatis tanpa login dan tanpa mengisi form manual.
          </p>
        </div>

        <div class="alert alert-light border small mb-3">
          <div class="fw-semibold text-dark mb-1"><i class="fa-solid fa-circle-info text-danger me-1"></i>Cara Verifikasi:</div>
          <ol class="mb-0 ps-3 text-muted">
            <li>Tekan tombol <strong>VERIFIKASI MELALUI WHATSAPP</strong> di bawah ini.</li>
            <li>Kirim pesan otomatis yang sudah terisi (jangan ubah kode verifikasi).</li>
            <li>Kembali ke halaman ini — sistem akan membuka halaman presensi secara otomatis.</li>
          </ol>
        </div>

        <a href="<?= e($challenge['wa_link']) ?>" target="_blank" rel="noopener" id="btnOpenWaVerify" class="btn btn-wa-verify w-100 mb-3 d-flex align-items-center justify-content-center gap-2">
          <i class="fa-brands fa-whatsapp fs-4"></i>
          <span>VERIFIKASI MELALUI WHATSAPP</span>
        </a>

        <div class="p-2 rounded bg-light border text-center mb-3">
          <div class="text-muted" style="font-size:0.74rem;">Kode Verifikasi Sesi Browser:</div>
          <div class="fw-bold text-dark font-monospace fs-5" id="verifCodeDisplay"><?= e($challenge['challenge_code']) ?></div>
          <div class="mt-2 d-flex align-items-center justify-content-center gap-2" id="verifPollBadge">
            <span class="spinner-border spinner-border-sm text-success" role="status"></span>
            <span class="small fw-semibold text-success" id="verifPollText">Menunggu konfirmasi pesan WhatsApp...</span>
          </div>
        </div>

        <div id="verifErrorBox" class="alert alert-danger small d-none mb-2"></div>

        <div class="d-flex justify-content-between align-items-center">
          <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRefreshCode" onclick="refreshChallenge()">
            <i class="fa-solid fa-rotate me-1"></i>Muat Ulang Kode
          </button>
          <span class="text-muted" style="font-size:0.74rem;">Berlaku <?= PresensiPoskoService::CHALLENGE_TTL_MINUTES ?> menit</span>
        </div>
      </div>

      <script>
      (function () {
        var pollToken = <?= json_encode($challenge['poll_token']) ?>;
        var pollTimer = null;

        function pollStatus() {
          fetch('<?= e(url('/presensi/verify-status')) ?>?poll_token=' + encodeURIComponent(pollToken), {
            credentials: 'same-origin'
          })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res.status === 'verified') {
              clearInterval(pollTimer);
              document.getElementById('verifPollText').textContent = 'Verifikasi berhasil! Memuat halaman presensi...';
              window.location.reload();
              return;
            }
            if (res.status === 'failed' || res.status === 'expired') {
              clearInterval(pollTimer);
              var errBox = document.getElementById('verifErrorBox');
              errBox.textContent = res.message || 'Verifikasi gagal atau kode kedaluwarsa. Silakan muat ulang kode.';
              errBox.classList.remove('d-none');
              document.getElementById('verifPollBadge').classList.add('d-none');
            }
          })
          .catch(function () {});
        }

        pollTimer = setInterval(pollStatus, 2500);

        window.refreshChallenge = function () {
          var btn = document.getElementById('btnRefreshCode');
          btn.disabled = true;
          fetch('<?= e(url('/presensi/verify-refresh')) ?>', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
              'X-CSRF-TOKEN': <?= json_encode($csrfToken) ?>,
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: '_csrf_token=' + encodeURIComponent(<?= json_encode($csrfToken) ?>)
          })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            btn.disabled = false;
            if (res.success && res.challenge) {
              pollToken = res.challenge.poll_token;
              document.getElementById('verifCodeDisplay').textContent = res.challenge.challenge_code;
              document.getElementById('btnOpenWaVerify').href = res.challenge.wa_link;
              document.getElementById('verifErrorBox').classList.add('d-none');
              document.getElementById('verifPollBadge').classList.remove('d-none');
              document.getElementById('verifPollText').textContent = 'Menunggu konfirmasi pesan WhatsApp...';
              clearInterval(pollTimer);
              pollTimer = setInterval(pollStatus, 2500);
            }
          })
          .catch(function () { btn.disabled = false; });
        };
      })();
      </script>

    <?php else: ?>
      <!-- STATE B: PETUGAS SUDAH TERVERIFIKASI -->
      <?php
        $initials = '';
        foreach (preg_split('/\s+/', trim((string) $session['name'])) ?: [] as $w) {
            if ($w !== '') {
                $initials .= mb_strtoupper(mb_substr($w, 0, 1));
                if (mb_strlen($initials) >= 2) break;
            }
        }
        $unitStr = PresensiPoskoService::formatEmployeeUnit($session);
        $maskedWa = PresensiPoskoService::maskPhone((string) ($session['phone_wa'] ?? ''));
      ?>

      <!-- Identitas Petugas (Otomatis dari WhatsApp) -->
      <div class="card-clean">
        <div class="d-flex align-items-center gap-3">
          <div class="avatar-circle"><?= e($initials ?: 'P') ?></div>
          <div class="flex-grow-1 min-w-0">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <span class="fw-bold text-dark" style="font-size:1rem;"><?= e((string) $session['name']) ?></span>
              <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="fa-solid fa-circle-check me-1"></i>Terverifikasi WA</span>
              <?php if (($session['person_type'] ?? 'pegawai') === 'relawan'): ?>
                <span class="badge bg-info-subtle text-dark border">Relawan</span>
              <?php endif; ?>
            </div>
            <div class="text-muted small text-truncate"><?= e($unitStr) ?></div>
            <div class="text-muted" style="font-size:0.76rem;">
              <i class="fa-brands fa-whatsapp text-success me-1"></i><?= e($maskedWa) ?>
            </div>
          </div>
          <form method="POST" action="<?= e(url('/presensi/logout-session')) ?>" onsubmit="return confirm('Ganti akun / keluar sesi presensi di perangkat ini?');">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-secondary btn-sm" title="Ganti Perangkat / Verifikasi Ulang">
              <i class="fa-solid fa-right-from-bracket"></i>
            </button>
          </form>
        </div>
      </div>

      <!-- Lokasi GPS & Geofencing Posko -->
      <div class="card-clean">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div class="fw-bold small text-dark">
            <i class="fa-solid fa-location-dot text-danger me-1"></i><?= e($namaPosko) ?>
          </div>
          <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="fetchGpsLocation()">
            <i class="fa-solid fa-crosshairs me-1"></i>Ambil GPS
          </button>
        </div>

        <div id="gpsStatusBanner" class="alert alert-secondary py-2 px-3 small mb-2">
          <i class="fa-solid fa-spinner fa-spin me-1"></i>Menunggu izin akses lokasi GPS...
        </div>

        <div class="row g-2">
          <div class="col-6">
            <div class="gps-metric">
              <div class="lbl">Koordinat Anda</div>
              <div class="val font-monospace" id="gpsCoords">-</div>
            </div>
          </div>
          <div class="col-3">
            <div class="gps-metric">
              <div class="lbl">Akurasi</div>
              <div class="val" id="gpsAccuracy">-</div>
            </div>
          </div>
          <div class="col-3">
            <div class="gps-metric">
              <div class="lbl">Jarak Posko</div>
              <div class="val" id="gpsDistance">-</div>
            </div>
          </div>
        </div>
        <div class="text-muted mt-2" style="font-size:0.74rem;">
          <?php if ($geofenceOn): ?>
            <i class="fa-solid fa-shield-halved text-danger me-1"></i>Batas radius geofencing: <strong><?= $radiusMeter ?> meter</strong> dari titik posko.
          <?php else: ?>
            <i class="fa-solid fa-circle-info me-1"></i>Geofencing radius sedang nonaktif (lokasi tetap dicatat).
          <?php endif; ?>
        </div>
      </div>

      <!-- Waktu Server & Status Presensi Hari Ini -->
      <?php
        $curShift = !empty($todayLog['shift_type'])
            ? ['shift_type' => (string) $todayLog['shift_type'], 'label' => PresensiPoskoService::getShiftLabel((string) $todayLog['shift_type'])]
            : PresensiPoskoService::determineShiftInfo();
      ?>
      <div class="card-clean">
        <div class="clock-box mb-3">
          <div class="text-muted small fw-semibold"><?= e(format_date_id(date('Y-m-d'))) ?></div>
          <div class="clock-time" id="serverClockDisplay"><?= date('H:i:s') ?> WIB</div>
          <div class="mt-1">
            <span class="badge <?= $curShift['shift_type'] === 'malam' ? 'bg-dark' : 'bg-warning text-dark' ?>">
              <?= $curShift['shift_type'] === 'malam' ? '🌙' : '☀️' ?> <?= e($curShift['label']) ?>
            </span>
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <div class="p-2 rounded border bg-light text-center">
              <div class="text-muted" style="font-size:0.72rem;">CHECK-IN</div>
              <div class="fw-bold <?= $hasCheckIn ? 'text-success' : 'text-muted' ?>" id="uiCheckInTime">
                <?= $hasCheckIn ? e(substr((string) $todayLog['checkin_at'], 11, 8)) . ' WIB' : 'Belum Check-In' ?>
              </div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded border bg-light text-center">
              <div class="text-muted" style="font-size:0.72rem;">CHECK-OUT</div>
              <div class="fw-bold <?= $hasCheckOut ? 'text-primary' : 'text-muted' ?>" id="uiCheckOutTime">
                <?= $hasCheckOut ? e(substr((string) $todayLog['checkout_at'], 11, 8)) . ' WIB' : 'Belum Check-Out' ?>
              </div>
            </div>
          </div>
        </div>

        <?php if ($hasCheckIn && $hasCheckOut): ?>
          <div class="alert alert-success text-center mb-0 fw-semibold">
            <i class="fa-solid fa-circle-check me-1"></i>SUDAH SELESAI PRESENSI HARI INI
            <div class="small fw-normal mt-1">
              Durasi Piket: <strong><?= e(PresensiPoskoService::formatDuration(isset($todayLog['duration_seconds']) ? (int) $todayLog['duration_seconds'] : null)) ?></strong>
            </div>
          </div>
        <?php else: ?>
          <div id="actionAlertBox" class="alert d-none small mb-2"></div>
          <?php if (!$hasCheckIn): ?>
            <button type="button" id="btnPresensiAction" class="btn btn-danger btn-presensi-main" disabled onclick="submitPresensi('checkin')">
              <i class="fa-solid fa-right-to-bracket me-2"></i>CHECK-IN PIKET POSKO
            </button>
          <?php else: ?>
            <button type="button" id="btnPresensiAction" class="btn btn-primary btn-presensi-main" disabled onclick="submitPresensi('checkout')">
              <i class="fa-solid fa-right-from-bracket me-2"></i>CHECK-OUT PIKET POSKO
            </button>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <script>
      (function () {
        var csrfToken = <?= json_encode($csrfToken) ?>;
        var serverEpochMs = <?= time() * 1000 ?>;
        var clientStartMs = Date.now();
        var latestCoords = null;
        var locationValid = false;

        function pad2(n) { return n < 10 ? '0' + n : '' + n; }
        setInterval(function () {
          var now = new Date(serverEpochMs + (Date.now() - clientStartMs));
          var wib = new Date(now.getTime() + (7 * 3600 * 1000));
          var el = document.getElementById('serverClockDisplay');
          if (el) {
            el.textContent = pad2(wib.getUTCHours()) + ':' + pad2(wib.getUTCMinutes()) + ':' + pad2(wib.getUTCSeconds()) + ' WIB';
          }
        }, 1000);

        function setBanner(cls, html) {
          var el = document.getElementById('gpsStatusBanner');
          if (!el) return;
          el.className = 'alert py-2 px-3 small mb-2 ' + cls;
          el.innerHTML = html;
        }

        function setActionEnabled(enabled) {
          var btn = document.getElementById('btnPresensiAction');
          if (btn) btn.disabled = !enabled;
        }

        window.fetchGpsLocation = function () {
          locationValid = false;
          setActionEnabled(false);

          if (!navigator.geolocation) {
            setBanner('alert-danger', '<i class="fa-solid fa-triangle-exclamation me-1"></i>Browser Anda tidak mendukung GPS / Geolocation.');
            return;
          }

          setBanner('alert-info', '<i class="fa-solid fa-spinner fa-spin me-1"></i>Mengambil koordinat GPS perangkat...');
          navigator.geolocation.getCurrentPosition(
            function (pos) {
              latestCoords = {
                lat: pos.coords.latitude,
                lng: pos.coords.longitude,
                acc: pos.coords.accuracy
              };
              document.getElementById('gpsCoords').textContent = latestCoords.lat.toFixed(5) + ', ' + latestCoords.lng.toFixed(5);
              document.getElementById('gpsAccuracy').textContent = Math.round(latestCoords.acc) + ' m';

              setBanner('alert-info', '<i class="fa-solid fa-spinner fa-spin me-1"></i>Memeriksa radius lokasi posko di server...');
              fetch('<?= e(url('/presensi/check-location')) ?>', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                  'Content-Type': 'application/x-www-form-urlencoded',
                  'X-CSRF-TOKEN': csrfToken,
                  'X-Requested-With': 'XMLHttpRequest'
                },
                body: '_csrf_token=' + encodeURIComponent(csrfToken)
                  + '&latitude=' + encodeURIComponent(latestCoords.lat)
                  + '&longitude=' + encodeURIComponent(latestCoords.lng)
                  + '&accuracy=' + encodeURIComponent(latestCoords.acc)
              })
              .then(function (r) { return r.json(); })
              .then(function (res) {
                if (res.session_expired) {
                  window.location.reload();
                  return;
                }
                var loc = res.location || {};
                if (typeof loc.distance === 'number') {
                  document.getElementById('gpsDistance').textContent = Math.round(loc.distance) + ' m';
                }
                if (loc.valid) {
                  locationValid = true;
                  setActionEnabled(true);
                  setBanner('alert-success', '<i class="fa-solid fa-circle-check me-1"></i>' + (loc.message || 'Lokasi valid di dalam radius posko.'));
                } else {
                  locationValid = false;
                  setActionEnabled(false);
                  setBanner('alert-danger', '<i class="fa-solid fa-location-crosshairs me-1"></i>' + (loc.message || 'Lokasi di luar radius posko.'));
                }
              })
              .catch(function () {
                setBanner('alert-warning', '<i class="fa-solid fa-wifi me-1"></i>Gagal terhubung ke server untuk validasi lokasi. Coba lagi.');
              });
            },
            function (err) {
              var msg = 'Gagal mengambil lokasi GPS.';
              if (err && err.code === 1) {
                msg = 'Izin lokasi ditolak. Mohon izinkan akses lokasi/GPS di browser untuk melakukan presensi.';
              } else if (err && err.code === 2) {
                msg = 'Sinyal GPS tidak tersedia. Pastikan GPS/Lokasi aktif.';
              } else if (err && err.code === 3) {
                msg = 'Waktu pengambilan GPS habis. Silakan tekan tombol Ambil GPS kembali.';
              }
              setBanner('alert-danger', '<i class="fa-solid fa-triangle-exclamation me-1"></i>' + msg);
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
          );
        };

        window.submitPresensi = function (action) {
          if (!latestCoords || !locationValid) {
            alert('Lokasi GPS belum valid. Silakan tekan tombol Ambil GPS terlebih dahulu.');
            return;
          }
          var btn = document.getElementById('btnPresensiAction');
          var alertBox = document.getElementById('actionAlertBox');
          var oldHtml = btn.innerHTML;
          btn.disabled = true;
          btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Menyimpan Presensi...';
          alertBox.classList.add('d-none');

          var endpoint = action === 'checkout' ? '<?= e(url('/presensi/checkout')) ?>' : '<?= e(url('/presensi/checkin')) ?>';
          fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
              'X-CSRF-TOKEN': csrfToken,
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: '_csrf_token=' + encodeURIComponent(csrfToken)
              + '&latitude=' + encodeURIComponent(latestCoords.lat)
              + '&longitude=' + encodeURIComponent(latestCoords.lng)
              + '&accuracy=' + encodeURIComponent(latestCoords.acc)
          })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res.session_expired) {
              window.location.reload();
              return;
            }
            if (res.success) {
              alertBox.className = 'alert alert-success small mb-2';
              alertBox.textContent = res.message || 'Presensi berhasil dicatat.';
              alertBox.classList.remove('d-none');
              setTimeout(function () { window.location.reload(); }, 900);
            } else {
              btn.disabled = false;
              btn.innerHTML = oldHtml;
              alertBox.className = 'alert alert-danger small mb-2';
              alertBox.textContent = res.message || 'Presensi gagal disimpan.';
              alertBox.classList.remove('d-none');
            }
          })
          .catch(function () {
            btn.disabled = false;
            btn.innerHTML = oldHtml;
            alertBox.className = 'alert alert-danger small mb-2';
            alertBox.textContent = 'Gangguan koneksi internet. Periksa jaringan Anda lalu coba lagi.';
            alertBox.classList.remove('d-none');
          });
        };

        document.addEventListener('DOMContentLoaded', fetchGpsLocation);
      })();
      </script>
    <?php endif; ?>

    <!-- Informasi & Tata Cara Presensi -->
    <div class="card-clean mt-2">
      <a class="d-flex justify-content-between align-items-center text-decoration-none text-dark fw-bold small" data-bs-toggle="collapse" href="#tataCaraPresensi" role="button" aria-expanded="false">
        <span><i class="fa-solid fa-circle-question text-danger me-1"></i>Informasi &amp; Tata Cara Presensi</span>
        <i class="fa-solid fa-chevron-down text-muted"></i>
      </a>
      <div class="collapse mt-2" id="tataCaraPresensi">
        <div class="small text-muted border-top pt-2" style="line-height:1.55;">
          <div class="mb-2">
            <strong>1. Verifikasi Identitas (Cukup 1x):</strong>
            Petugas cukup verifikasi melalui WhatsApp pada penggunaan pertama atau saat sesi berakhir. Identitas tampil otomatis dari data Pegawai/Relawan PMI Jateng.
          </div>
          <div class="mb-2">
            <strong>2. Izin Lokasi &amp; Geofencing:</strong>
            Aktifkan GPS HP dan izinkan akses lokasi browser. Presensi hanya dapat dilakukan jika posisi Anda berada dalam radius <strong><?= $radiusMeter ?> meter</strong> dari <strong><?= e($namaPosko) ?></strong><?= !$geofenceOn ? ' (geofencing sedang nonaktif)' : '' ?>.
          </div>
          <div class="mb-0">
            <strong>3. Check-In &amp; Check-Out:</strong>
            Tekan <strong>CHECK-IN</strong> saat mulai bertugas dan tekan <strong>CHECK-OUT</strong> saat selesai bertugas pada halaman yang sama. Durasi piket dihitung otomatis oleh server.
          </div>
        </div>
      </div>
    </div>

    <div class="text-center text-muted mt-3" style="font-size:0.74rem;">
      &copy; <?= date('Y') ?> PMI Provinsi Jawa Tengah &bull; Virtual Office Presensi Piket Posko
    </div>
  </div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
