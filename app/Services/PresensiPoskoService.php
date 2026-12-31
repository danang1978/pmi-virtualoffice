<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\EmployeesController;
use App\Controllers\NataruPoskoController;
use App\Controllers\WhatsAppBotController;
use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\RateLimiter;
use Throwable;

final class PresensiPoskoService
{
    public const CHALLENGE_TTL_MINUTES = 10;
    public const VERIF_CODE_REGEX = '/\b(VERIF-[A-F0-9]{8})\b/i';

    public static function ensureTablesExist(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            Database::fetchColumn('SELECT 1 FROM presensi_settings LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM presensi_petugas LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM presensi_sessions LIMIT 1');
            Database::fetchColumn('SELECT magic_token_hash FROM presensi_verif_challenges LIMIT 1');
            Database::fetchColumn('SELECT shift_type FROM presensi_log LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM presensi_verification_logs LIMIT 1');
            return;
        } catch (Throwable) {
            // Create any missing tables or columns idempotently
        }

        $pdo = Database::connect();
        $ddlList = [
            "CREATE TABLE IF NOT EXISTS presensi_settings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nama_posko VARCHAR(190) NOT NULL DEFAULT 'Posko PMI Provinsi Jawa Tengah',
                latitude DECIMAL(10,7) NOT NULL DEFAULT -7.0301750,
                longitude DECIMAL(10,7) NOT NULL DEFAULT 110.4553370,
                radius_meter INT UNSIGNED NOT NULL DEFAULT 100,
                max_gps_accuracy INT UNSIGNED NOT NULL DEFAULT 150,
                session_expiry_days INT UNSIGNED NOT NULL DEFAULT 30,
                geofence_enabled TINYINT(1) NOT NULL DEFAULT 1,
                jadwal_enabled TINYINT(1) NOT NULL DEFAULT 0,
                jadwal_mulai TIME NOT NULL DEFAULT '08:00:00',
                jadwal_selesai TIME NOT NULL DEFAULT '16:00:00',
                toleransi_terlambat_menit INT UNSIGNED NOT NULL DEFAULT 15,
                restrict_to_petugas_list TINYINT(1) NOT NULL DEFAULT 0,
                bot_wa_number VARCHAR(32) NOT NULL DEFAULT '',
                wa_verify_template TEXT NULL,
                wa_reply_success_template TEXT NULL,
                geocoder_provider VARCHAR(40) NOT NULL DEFAULT 'nominatim',
                geocoder_url VARCHAR(255) NOT NULL DEFAULT 'https://nominatim.openstreetmap.org/reverse',
                n8n_webhook_url VARCHAR(255) NOT NULL DEFAULT '',
                updated_by INT UNSIGNED NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS presensi_petugas (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                pegawai_id INT UNSIGNED NOT NULL,
                status_aktif TINYINT(1) NOT NULL DEFAULT 1,
                catatan VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_presensi_petugas_emp (pegawai_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS presensi_sessions (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                pegawai_id INT UNSIGNED NOT NULL,
                token_hash CHAR(64) NOT NULL,
                device_identifier VARCHAR(255) NULL,
                ip_address VARCHAR(45) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL,
                last_used_at DATETIME NULL,
                revoked_at DATETIME NULL,
                revoked_by INT UNSIGNED NULL,
                status ENUM('active', 'expired', 'revoked') NOT NULL DEFAULT 'active',
                UNIQUE KEY uq_presensi_sess_token (token_hash),
                INDEX idx_presensi_sess_emp_status (pegawai_id, status),
                INDEX idx_presensi_sess_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS presensi_verif_challenges (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                challenge_code VARCHAR(32) NOT NULL,
                poll_token_hash CHAR(64) NOT NULL,
                magic_token_hash CHAR(64) NULL,
                pegawai_id INT UNSIGNED NULL,
                session_id BIGINT UNSIGNED NULL,
                claim_token_encrypted TEXT NULL,
                status ENUM('pending', 'verified', 'failed', 'claimed', 'expired') NOT NULL DEFAULT 'pending',
                status_message VARCHAR(255) NULL,
                ip_address VARCHAR(45) NULL,
                user_agent VARCHAR(255) NULL,
                expires_at DATETIME NOT NULL,
                magic_claimed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_presensi_chal_code (challenge_code),
                UNIQUE KEY uq_presensi_chal_poll (poll_token_hash),
                INDEX idx_presensi_chal_magic (magic_token_hash),
                INDEX idx_presensi_chal_status (status, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS presensi_log (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                pegawai_id INT UNSIGNED NOT NULL,
                snapshot_nama VARCHAR(150) NOT NULL,
                snapshot_unit VARCHAR(190) NULL,
                snapshot_jabatan VARCHAR(150) NULL,
                snapshot_phone_wa VARCHAR(32) NULL,
                tanggal_presensi DATE NOT NULL,
                shift_type ENUM('pagi', 'malam') NOT NULL DEFAULT 'pagi',
                checkin_at DATETIME NULL,
                checkin_latitude DECIMAL(10,7) NULL,
                checkin_longitude DECIMAL(10,7) NULL,
                checkin_accuracy DECIMAL(8,2) NULL,
                checkin_address TEXT NULL,
                checkin_distance DECIMAL(10,2) NULL,
                checkout_at DATETIME NULL,
                checkout_latitude DECIMAL(10,7) NULL,
                checkout_longitude DECIMAL(10,7) NULL,
                checkout_accuracy DECIMAL(8,2) NULL,
                checkout_address TEXT NULL,
                checkout_distance DECIMAL(10,2) NULL,
                duration_seconds INT UNSIGNED NULL,
                status ENUM('SEDANG_BERTUGAS', 'SELESAI', 'TERLAMBAT', 'PERLU_VERIFIKASI') NOT NULL DEFAULT 'SEDANG_BERTUGAS',
                anomaly_notes VARCHAR(255) NULL,
                corrected_by INT UNSIGNED NULL,
                corrected_at DATETIME NULL,
                correction_reason TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_presensi_pegawai_tgl_shift (pegawai_id, tanggal_presensi, shift_type),
                INDEX idx_presensi_log_tgl (tanggal_presensi),
                INDEX idx_presensi_log_shift (tanggal_presensi, shift_type),
                INDEX idx_presensi_log_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS presensi_verification_logs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nomor_whatsapp VARCHAR(40) NOT NULL,
                pegawai_id INT UNSIGNED NULL,
                challenge_code VARCHAR(32) NULL,
                status_verifikasi ENUM('verified', 'not_found', 'duplicate', 'inactive', 'not_petugas', 'rate_limited', 'invalid_code', 'invalid_signature') NOT NULL,
                sumber_verifikasi VARCHAR(40) NOT NULL DEFAULT 'wagw',
                waktu_verifikasi DATETIME NOT NULL,
                keterangan VARCHAR(255) NULL,
                ip_address VARCHAR(45) NULL,
                INDEX idx_presensi_vlog_waktu (waktu_verifikasi),
                INDEX idx_presensi_vlog_phone (nomor_whatsapp),
                INDEX idx_presensi_vlog_status (status_verifikasi)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($ddlList as $ddl) {
            $pdo->exec($ddl);
        }

        // Upgrade existing presensi_verif_challenges table if magic_token_hash column was not present
        try {
            $pdo->exec('ALTER TABLE presensi_verif_challenges ADD COLUMN magic_token_hash CHAR(64) NULL AFTER poll_token_hash, ADD COLUMN magic_claimed_at DATETIME NULL AFTER expires_at, ADD INDEX idx_presensi_chal_magic (magic_token_hash)');
        } catch (Throwable) {
        }

        // Default unedited installations to selected picket personnel only
        try {
            $pdo->exec('UPDATE presensi_settings SET restrict_to_petugas_list = 1 WHERE id = 1 AND updated_by IS NULL AND restrict_to_petugas_list = 0');
        } catch (Throwable) {
        }

        // Upgrade existing presensi_log table with shift_type and per-shift unique key
        try {
            $pdo->exec("ALTER TABLE presensi_log ADD COLUMN shift_type ENUM('pagi', 'malam') NOT NULL DEFAULT 'pagi' AFTER tanggal_presensi");
        } catch (Throwable) {
        }
        try {
            $pdo->exec('ALTER TABLE presensi_log DROP INDEX uq_presensi_pegawai_tgl, ADD UNIQUE KEY uq_presensi_pegawai_tgl_shift (pegawai_id, tanggal_presensi, shift_type), ADD INDEX idx_presensi_log_shift (tanggal_presensi, shift_type)');
        } catch (Throwable) {
        }

        // Seed default settings row if missing
        try {
            $exists = Database::fetchColumn('SELECT id FROM presensi_settings WHERE id = 1 LIMIT 1');
            if (!$exists) {
                Database::insert('presensi_settings', [
                    'id' => 1,
                    'nama_posko' => 'Posko PMI Provinsi Jawa Tengah',
                    'latitude' => -7.0301750,
                    'longitude' => 110.4553370,
                    'radius_meter' => 100,
                    'max_gps_accuracy' => 150,
                    'session_expiry_days' => 30,
                    'geofence_enabled' => 1,
                    'jadwal_enabled' => 0,
                    'jadwal_mulai' => '08:00:00',
                    'jadwal_selesai' => '16:00:00',
                    'toleransi_terlambat_menit' => 15,
                    'restrict_to_petugas_list' => 1,
                    'bot_wa_number' => '',
                    'wa_verify_template' => 'Halo PMI Jateng, saya ingin verifikasi presensi piket posko dengan kode: {KODE}',
                    'wa_reply_success_template' => "✅ Verifikasi Presensi Berhasil!\n\nNama: *{NAMA}*\nUnit/Jabatan: {UNIT}\nMasa aktif sesi: {EXPIRY} hari.\n\nSilakan kembali ke browser/halaman presensi Anda untuk melakukan Check-In atau Check-Out.",
                    'geocoder_provider' => 'nominatim',
                    'geocoder_url' => 'https://nominatim.openstreetmap.org/reverse',
                    'n8n_webhook_url' => '',
                ]);
            }
        } catch (Throwable) {
        }
    }

    public static function getSettings(): array
    {
        self::ensureTablesExist();
        $row = Database::fetch('SELECT * FROM presensi_settings WHERE id = 1 LIMIT 1');
        if (!$row) {
            Database::insert('presensi_settings', [
                'id' => 1,
                'nama_posko' => 'Posko PMI Provinsi Jawa Tengah',
                'latitude' => -7.0301750,
                'longitude' => 110.4553370,
                'radius_meter' => 100,
                'max_gps_accuracy' => 150,
                'session_expiry_days' => 30,
                'geofence_enabled' => 1,
                'jadwal_enabled' => 0,
                'jadwal_mulai' => '08:00:00',
                'jadwal_selesai' => '16:00:00',
                'toleransi_terlambat_menit' => 15,
                'restrict_to_petugas_list' => 1,
                'bot_wa_number' => '',
                'wa_verify_template' => 'Halo PMI Jateng, saya ingin verifikasi presensi piket posko dengan kode: {KODE}',
                'wa_reply_success_template' => "✅ Verifikasi Presensi Berhasil!\n\nNama: *{NAMA}*\nUnit/Jabatan: {UNIT}\nMasa aktif sesi: {EXPIRY} hari.\n\nSilakan kembali ke browser/halaman presensi Anda untuk melakukan Check-In atau Check-Out.",
                'geocoder_provider' => 'nominatim',
                'geocoder_url' => 'https://nominatim.openstreetmap.org/reverse',
                'n8n_webhook_url' => '',
            ]);
            $row = Database::fetch('SELECT * FROM presensi_settings WHERE id = 1 LIMIT 1') ?: [];
        }
        return $row;
    }

    public static function saveSettings(array $input, int $userId): void
    {
        self::ensureTablesExist();
        $old = self::getSettings();

        $botPhone = trim((string) ($input['bot_wa_number'] ?? ''));
        if ($botPhone !== '') {
            $botPhone = EmployeesController::normalizeWaPhone($botPhone) ?? preg_replace('/[^0-9]/', '', $botPhone);
        }

        $data = [
            'nama_posko' => mb_substr(trim((string) ($input['nama_posko'] ?? 'Posko PMI Provinsi Jawa Tengah')), 0, 190) ?: 'Posko PMI Provinsi Jawa Tengah',
            'latitude' => round((float) ($input['latitude'] ?? -7.0301750), 7),
            'longitude' => round((float) ($input['longitude'] ?? 110.4553370), 7),
            'radius_meter' => max(10, min(50000, (int) ($input['radius_meter'] ?? 100))),
            'max_gps_accuracy' => max(10, min(5000, (int) ($input['max_gps_accuracy'] ?? 150))),
            'session_expiry_days' => max(1, min(365, (int) ($input['session_expiry_days'] ?? 30))),
            'geofence_enabled' => !empty($input['geofence_enabled']) ? 1 : 0,
            'jadwal_enabled' => !empty($input['jadwal_enabled']) ? 1 : 0,
            'jadwal_mulai' => self::normalizeTime((string) ($input['jadwal_mulai'] ?? '08:00'), '08:00:00'),
            'jadwal_selesai' => self::normalizeTime((string) ($input['jadwal_selesai'] ?? '16:00'), '16:00:00'),
            'toleransi_terlambat_menit' => max(0, min(240, (int) ($input['toleransi_terlambat_menit'] ?? 15))),
            'restrict_to_petugas_list' => !empty($input['restrict_to_petugas_list']) ? 1 : 0,
            'bot_wa_number' => $botPhone,
            'wa_verify_template' => trim((string) ($input['wa_verify_template'] ?? '')) ?: 'Halo PMI Jateng, saya ingin verifikasi presensi piket posko dengan kode: {KODE}',
            'wa_reply_success_template' => trim((string) ($input['wa_reply_success_template'] ?? '')) ?: ($old['wa_reply_success_template'] ?? ''),
            'geocoder_provider' => in_array((string) ($input['geocoder_provider'] ?? 'nominatim'), ['nominatim', 'disabled'], true)
                ? (string) $input['geocoder_provider']
                : 'nominatim',
            'geocoder_url' => trim((string) ($input['geocoder_url'] ?? 'https://nominatim.openstreetmap.org/reverse')) ?: 'https://nominatim.openstreetmap.org/reverse',
            'n8n_webhook_url' => trim((string) ($input['n8n_webhook_url'] ?? '')),
            'updated_by' => $userId,
        ];

        Database::update('presensi_settings', $data, 'id = 1');
        AuditLogger::log('presensi_settings_updated', 'presensi_posko', 'presensi_settings', '1', 'Memperbarui pengaturan Posko & Geofencing Presensi', $old, $data);
    }

    private static function normalizeTime(string $raw, string $fallback): string
    {
        $raw = trim($raw);
        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $raw, $m)) {
            $h = min(23, (int) $m[1]);
            $i = min(59, (int) $m[2]);
            $s = isset($m[3]) ? min(59, (int) $m[3]) : 0;
            return sprintf('%02d:%02d:%02d', $h, $i, $s);
        }
        return $fallback;
    }

    /**
     * Haversine distance in meters between two WGS84 coordinates.
     */
    public static function haversineDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
        return round($earthRadius * $c, 2);
    }

    /**
     * Server-side GPS, accuracy, geofence, and anomaly validation.
     */
    public static function validateLocation(float $lat, float $lng, float $accuracy, array $settings, ?array $previousCheckin = null): array
    {
        if (!is_finite($lat) || !is_finite($lng) || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return ['valid' => false, 'message' => 'Koordinat GPS tidak valid.', 'distance' => 0.0, 'anomaly' => 'Invalid coordinates'];
        }
        if (abs($lat) < 0.0001 && abs($lng) < 0.0001) {
            return ['valid' => false, 'message' => 'Koordinat GPS (0, 0) tidak valid. Aktifkan GPS perangkat Anda.', 'distance' => 0.0, 'anomaly' => 'Zero coordinates'];
        }

        $maxAcc = max(10, (int) ($settings['max_gps_accuracy'] ?? 150));
        if (!is_finite($accuracy) || $accuracy < 0.0) {
            return ['valid' => false, 'message' => 'Nilai akurasi GPS tidak valid. Silakan ambil lokasi ulang.', 'distance' => 0.0, 'anomaly' => 'Negative/invalid accuracy'];
        }
        if ($accuracy > $maxAcc) {
            return [
                'valid' => false,
                'message' => sprintf('Akurasi GPS terlalu rendah (%.0f m, batas maksimal %d m). Silakan berpindah ke area terbuka dan ambil lokasi kembali.', $accuracy, $maxAcc),
                'distance' => 0.0,
                'accuracy_too_low' => true,
                'anomaly' => null,
            ];
        }

        $poskoLat = (float) ($settings['latitude'] ?? -7.0301750);
        $poskoLng = (float) ($settings['longitude'] ?? 110.4553370);
        $radius = max(10, (int) ($settings['radius_meter'] ?? 100));
        $geofenceOn = !empty($settings['geofence_enabled']);
        $distance = self::haversineDistanceMeters($lat, $lng, $poskoLat, $poskoLng);

        $anomalies = [];
        if ($accuracy == 0.0) {
            $anomalies[] = 'Akurasi GPS tepat 0m (indikasi mock/emulasi)';
        }
        if ($previousCheckin && !empty($previousCheckin['checkin_latitude']) && !empty($previousCheckin['checkin_at'])) {
            $dtSec = max(1, time() - strtotime((string) $previousCheckin['checkin_at']));
            $jumpMeters = self::haversineDistanceMeters(
                (float) $previousCheckin['checkin_latitude'],
                (float) $previousCheckin['checkin_longitude'],
                $lat,
                $lng
            );
            // Flag impossible travel (> 150 km/h within short window)
            if ($dtSec < 3600 && ($jumpMeters / $dtSec) > 42.0) {
                $anomalies[] = sprintf('Perpindahan lokasi tidak wajar (%.0f m dalam %d detik)', $jumpMeters, $dtSec);
            }
        }

        if ($geofenceOn && $distance > $radius) {
            return [
                'valid' => false,
                'in_radius' => false,
                'distance' => $distance,
                'radius' => $radius,
                'geofence_enabled' => true,
                'message' => sprintf('Lokasi Anda berada %.0f meter dari %s (batas radius %d meter). Presensi hanya dapat dilakukan di area posko.', $distance, $settings['nama_posko'] ?? 'posko', $radius),
                'anomaly' => !empty($anomalies) ? implode('; ', $anomalies) : null,
            ];
        }

        return [
            'valid' => true,
            'in_radius' => $distance <= $radius,
            'distance' => $distance,
            'radius' => $radius,
            'geofence_enabled' => $geofenceOn,
            'message' => $geofenceOn
                ? sprintf('Lokasi valid (%.0f meter dari posko, batas %d m).', $distance, $radius)
                : sprintf('Lokasi tercatat (%.0f meter dari posko — geofencing nonaktif).', $distance),
            'anomaly' => !empty($anomalies) ? implode('; ', $anomalies) : null,
        ];
    }

    /**
     * Best-effort reverse geocoding; never throws or blocks attendance if service is down.
     */
    public static function reverseGeocode(float $lat, float $lng, array $settings): ?string
    {
        if (($settings['geocoder_provider'] ?? 'nominatim') === 'disabled') {
            return null;
        }
        if (!function_exists('curl_init')) {
            return null;
        }

        $baseUrl = trim((string) ($settings['geocoder_url'] ?? 'https://nominatim.openstreetmap.org/reverse'));
        if ($baseUrl === '' || !str_starts_with($baseUrl, 'http')) {
            return null;
        }

        $sep = str_contains($baseUrl, '?') ? '&' : '?';
        $url = $baseUrl . $sep . http_build_query([
            'format' => 'jsonv2',
            'lat' => $lat,
            'lon' => $lng,
            'zoom' => 18,
            'addressdetails' => 1,
            'accept-language' => 'id',
        ]);

        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_USERAGENT => 'PMI-Jateng-VirtualOffice/1.0 (+https://virtualoffice.pmi-jateng.or.id)',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($resp && $code >= 200 && $code < 300) {
                $json = json_decode((string) $resp, true);
                $display = trim((string) ($json['display_name'] ?? ''));
                if ($display !== '') {
                    return mb_substr($display, 0, 500);
                }
            }
        } catch (Throwable) {
            // Silently ignore so attendance never fails because of geocoding
        }

        return null;
    }

    public static function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone) ?? '';
        $len = strlen($digits);
        if ($len <= 6) {
            return $digits !== '' ? substr($digits, 0, 2) . '****' : '-';
        }
        return substr($digits, 0, 4) . str_repeat('*', max(3, $len - 7)) . substr($digits, -3);
    }

    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null || $seconds <= 0) {
            return '-';
        }
        $hours = intdiv($seconds, 3600);
        $mins = intdiv($seconds % 3600, 60);
        if ($hours > 0) {
            return "{$hours} jam {$mins} menit";
        }
        return "{$mins} menit";
    }

    public static function isVerificationMessage(string $content): bool
    {
        return (bool) preg_match(self::VERIF_CODE_REGEX, $content);
    }

    public static function extractVerificationCode(string $content): ?string
    {
        if (preg_match(self::VERIF_CODE_REGEX, $content, $m)) {
            return strtoupper($m[1]);
        }
        return null;
    }

    public static function resolveBotWaNumber(array $settings): string
    {
        $num = trim((string) ($settings['bot_wa_number'] ?? ''));
        if ($num !== '') {
            return EmployeesController::normalizeWaPhone($num) ?? preg_replace('/[^0-9]/', '', $num);
        }
        $envBot = trim((string) \App\Core\Env::get('WAGW_BOT_NUMBER', ''));
        if ($envBot !== '') {
            return EmployeesController::normalizeWaPhone($envBot) ?? preg_replace('/[^0-9]/', '', $envBot);
        }
        try {
            $mention = trim((string) (Database::fetchColumn('SELECT bot_mention_id FROM wa_bot_settings WHERE id = 1 LIMIT 1') ?: ''));
            if ($mention !== '' && preg_match('/^62\d{8,14}$/', $mention)) {
                return $mention;
            }
        } catch (Throwable) {
        }
        // Fallback to Posko PMI Jateng official WA contact
        $waPmi = NataruPoskoController::getPmiWaContact();
        return (string) ($waPmi['nataru'] ?? '6285181857175');
    }

    /**
     * Create one-time WhatsApp verification challenge bound to browser polling token.
     */
    public static function createVerificationChallenge(string $ip, string $ua): array
    {
        self::ensureTablesExist();
        $settings = self::getSettings();

        // Mark stale challenges expired
        try {
            Database::execute("UPDATE presensi_verif_challenges SET status = 'expired' WHERE status = 'pending' AND expires_at < NOW()");
        } catch (Throwable) {
        }

        $code = 'VERIF-' . strtoupper(bin2hex(random_bytes(4)));
        $pollToken = bin2hex(random_bytes(32));
        $pollHash = hash('sha256', $pollToken);
        $expiresAt = date('Y-m-d H:i:s', time() + (self::CHALLENGE_TTL_MINUTES * 60));

        Database::insert('presensi_verif_challenges', [
            'challenge_code' => $code,
            'poll_token_hash' => $pollHash,
            'status' => 'pending',
            'ip_address' => substr($ip, 0, 45),
            'user_agent' => substr($ua, 0, 255),
            'expires_at' => $expiresAt,
        ]);

        $template = trim((string) ($settings['wa_verify_template'] ?? ''));
        if ($template === '') {
            $template = 'Halo PMI Jateng, saya ingin verifikasi presensi piket posko dengan kode: {KODE}';
        }
        $waText = str_replace('{KODE}', $code, $template);
        $botNum = self::resolveBotWaNumber($settings);
        $waLink = 'https://wa.me/' . $botNum . '?text=' . rawurlencode($waText);

        return [
            'challenge_code' => $code,
            'poll_token' => $pollToken,
            'wa_text' => $waText,
            'wa_link' => $waLink,
            'bot_number' => $botNum,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Process inbound WhatsApp verification from WAGW / n8n.
     * NEVER trusts browser-supplied phone numbers; uses verified sender from WAGW payload.
     */
    public static function processWebhookVerification(
        string $rawSenderPhone,
        string $content,
        string $source = 'wagw',
        array $extraCandidates = []
    ): array {
        self::ensureTablesExist();
        $settings = self::getSettings();
        $now = date('Y-m-d H:i:s');
        $ip = client_ip();

        $code = self::extractVerificationCode($content);
        $candidates = [];
        $allRaw = array_merge([$rawSenderPhone], $extraCandidates);
        foreach ($allRaw as $raw) {
            $clean = trim((string) $raw);
            if ($clean === '' || str_contains($clean, '@g.us')) {
                continue;
            }
            $base = explode(':', explode('@', $clean)[0])[0];
            $digits = preg_replace('/[^0-9]/', '', $base) ?? '';
            if (strlen($digits) >= 8) {
                $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
                $candidates[$norm] = true;
            }
        }
        $normPhones = array_map('strval', array_keys($candidates));
        $primaryPhone = $normPhones[0] ?? (preg_replace('/[^0-9]/', '', $rawSenderPhone) ?: 'unknown');

        // Rate limit per sender phone (max 10 verification attempts per 5 minutes)
        if (!RateLimiter::check('presensi_verif_wa_' . $primaryPhone, 10, 300)) {
            self::logVerification($primaryPhone, null, $code, 'rate_limited', $source, 'Terlalu banyak percobaan verifikasi dalam 5 menit', $ip);
            return [
                'success' => false,
                'status' => 'rate_limited',
                'reply_text' => "⏳ *Terlalu Banyak Percobaan*\n\nMohon tunggu beberapa menit sebelum mencoba verifikasi kembali.",
            ];
        }

        if ($code === null) {
            self::logVerification($primaryPhone, null, null, 'invalid_code', $source, 'Kode verifikasi tidak ditemukan pada pesan', $ip);
            return [
                'success' => false,
                'status' => 'invalid_code',
                'reply_text' => "❌ *Kode Verifikasi Tidak Valid*\n\nPastikan Anda mengirim pesan verifikasi langsung dari tombol *Verifikasi Melalui WhatsApp* di halaman presensi tanpa mengubah kode.",
            ];
        }

        $challenge = Database::fetch('SELECT * FROM presensi_verif_challenges WHERE challenge_code = ? LIMIT 1', [$code]);
        if (!$challenge || $challenge['status'] !== 'pending' || strtotime((string) $challenge['expires_at']) < time()) {
            if ($challenge && $challenge['status'] === 'pending') {
                Database::update('presensi_verif_challenges', ['status' => 'expired', 'status_message' => 'Kode verifikasi kedaluwarsa'], 'id = ?', [(int) $challenge['id']]);
            }
            self::logVerification($primaryPhone, null, $code, 'invalid_code', $source, 'Kode verifikasi tidak ditemukan atau sudah kedaluwarsa', $ip);
            return [
                'success' => false,
                'status' => 'invalid_code',
                'reply_text' => "⌛ *Kode Verifikasi Kedaluwarsa / Tidak Berlaku*\n\nSilakan tekan tombol *Muat Ulang Kode* di halaman presensi dan kirim pesan verifikasi yang baru.",
            ];
        }

        if (empty($normPhones)) {
            Database::update('presensi_verif_challenges', [
                'status' => 'failed',
                'status_message' => 'Nomor WhatsApp pengirim tidak terbaca dari gateway.',
            ], 'id = ?', [(int) $challenge['id']]);
            self::logVerification($primaryPhone, null, $code, 'not_found', $source, 'Nomor WA pengirim kosong/tidak valid', $ip);
            return [
                'success' => false,
                'status' => 'not_found',
                'reply_text' => "❌ Nomor WhatsApp Anda tidak dapat dikenali oleh sistem. Hubungi administrator.",
            ];
        }

        // Lookup employee in master `employees` table (avoid duplicate master table)
        $allEmployees = Database::fetchAll(
            'SELECT id, name, person_type, position, unit_name, bagian_name, seksi_name, phone_wa, is_active
             FROM employees
             WHERE deleted_at IS NULL AND phone_wa IS NOT NULL AND phone_wa != ""'
        );

        $matches = [];
        foreach ($allEmployees as $emp) {
            $empNorm = EmployeesController::normalizeWaPhone((string) $emp['phone_wa']);
            if ($empNorm !== null && in_array($empNorm, $normPhones, true)) {
                $matches[] = $emp;
            }
        }

        if (count($matches) === 0) {
            $msgFail = 'Nomor WhatsApp Anda belum terdaftar di database pegawai/relawan Virtual Office. Silakan hubungi administrator.';
            Database::update('presensi_verif_challenges', [
                'status' => 'failed',
                'status_message' => $msgFail,
            ], 'id = ?', [(int) $challenge['id']]);
            self::logVerification($primaryPhone, null, $code, 'not_found', $source, 'Nomor WA tidak ditemukan di tabel employees', $ip);
            return [
                'success' => false,
                'status' => 'not_found',
                'reply_text' => "❌ *Nomor WhatsApp Belum Terdaftar*\n\nNomor `{$primaryPhone}` belum terdaftar pada data pegawai/relawan PMI Jateng. Silakan hubungi Administrator untuk mendaftarkan nomor WhatsApp Anda.",
            ];
        }

        if (count($matches) > 1) {
            $msgFail = 'Nomor WhatsApp terdaftar pada lebih dari satu pegawai/relawan. Silakan hubungi administrator untuk perbaikan data.';
            Database::update('presensi_verif_challenges', [
                'status' => 'failed',
                'status_message' => $msgFail,
            ], 'id = ?', [(int) $challenge['id']]);
            self::logVerification($primaryPhone, null, $code, 'duplicate', $source, 'Nomor WA ganda (' . count($matches) . ' pegawai)', $ip);
            return [
                'success' => false,
                'status' => 'duplicate',
                'reply_text' => "⚠️ *Data Nomor WhatsApp Ganda*\n\nNomor `{$primaryPhone}` tercatat pada lebih dari satu data pegawai. Demi keamanan, verifikasi ditolak sementara. Mohon hubungi Administrator.",
            ];
        }

        $emp = $matches[0];
        $empId = (int) $emp['id'];

        if (empty($emp['is_active'])) {
            $msgFail = 'Status kepegawaian Anda saat ini nonaktif. Silakan hubungi administrator.';
            Database::update('presensi_verif_challenges', [
                'status' => 'failed',
                'pegawai_id' => $empId,
                'status_message' => $msgFail,
            ], 'id = ?', [(int) $challenge['id']]);
            self::logVerification($primaryPhone, $empId, $code, 'inactive', $source, 'Pegawai berstatus nonaktif', $ip);
            return [
                'success' => false,
                'status' => 'inactive',
                'reply_text' => "⛔ *Akun Pegawai Nonaktif*\n\nData atas nama *{$emp['name']}* berstatus nonaktif. Silakan hubungi Administrator.",
            ];
        }

        // Optional check: restrict to active presensi_petugas roster
        if (!empty($settings['restrict_to_petugas_list'])) {
            $petugasRow = Database::fetch('SELECT id, status_aktif FROM presensi_petugas WHERE pegawai_id = ? LIMIT 1', [$empId]);
            if (!$petugasRow || empty($petugasRow['status_aktif'])) {
                $msgFail = 'Anda belum terdaftar sebagai petugas piket posko aktif. Silakan hubungi administrator.';
                Database::update('presensi_verif_challenges', [
                    'status' => 'failed',
                    'pegawai_id' => $empId,
                    'status_message' => $msgFail,
                ], 'id = ?', [(int) $challenge['id']]);
                self::logVerification($primaryPhone, $empId, $code, 'not_petugas', $source, 'Pegawai tidak aktif di presensi_petugas', $ip);
                return [
                    'success' => false,
                    'status' => 'not_petugas',
                    'reply_text' => "⛔ *Belum Terdaftar di Jadwal Piket*\n\nHalo *{$emp['name']}*, Anda belum terdaftar sebagai petugas piket posko aktif. Silakan hubungi Administrator.",
                ];
            }
        }

        // Create cryptographic session token & store SHA-256 hash
        $rawSessionToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawSessionToken);
        $expiryDays = max(1, (int) ($settings['session_expiry_days'] ?? 30));
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiryDays * 86400));

        $sessionId = Database::insert('presensi_sessions', [
            'pegawai_id' => $empId,
            'token_hash' => $tokenHash,
            'device_identifier' => substr((string) ($challenge['user_agent'] ?? ''), 0, 255),
            'ip_address' => (string) ($challenge['ip_address'] ?? $ip),
            'expires_at' => $expiresAt,
            'last_used_at' => $now,
            'status' => 'active',
        ]);

        $magicToken = bin2hex(random_bytes(24));
        $magicTokenHash = hash('sha256', $magicToken);

        Database::update('presensi_verif_challenges', [
            'pegawai_id' => $empId,
            'session_id' => $sessionId,
            'magic_token_hash' => $magicTokenHash,
            'claim_token_encrypted' => encrypt_secret($rawSessionToken),
            'status' => 'verified',
            'status_message' => 'Verifikasi berhasil untuk ' . $emp['name'],
        ], 'id = ?', [(int) $challenge['id']]);

        self::logVerification($primaryPhone, $empId, $code, 'verified', $source, 'Verifikasi berhasil -> session #' . $sessionId, $ip);

        $claimUrl = self::getPublicBaseUrl() . '/presensi/claim/' . $magicToken;
        $unitLabel = self::formatEmployeeUnit($emp);
        $replyTpl = trim((string) ($settings['wa_reply_success_template'] ?? ''));
        if ($replyTpl === '') {
            $replyTpl = "✅ Verifikasi Presensi Berhasil!\n\nNama: *{NAMA}*\nUnit/Jabatan: {UNIT}\nMasa aktif sesi: {EXPIRY} hari.\n\n🔗 *Klik link berikut untuk langsung presensi:*\n{LINK}";
        }
        $hasLinkPlaceholder = str_contains($replyTpl, '{LINK}');
        $replyMsg = str_replace(
            ['{NAMA}', '{UNIT}', '{EXPIRY}', '{POSKO}', '{LINK}'],
            [(string) $emp['name'], $unitLabel, (string) $expiryDays, (string) ($settings['nama_posko'] ?? 'Posko PMI Jateng'), $claimUrl],
            $replyTpl
        );
        if (!$hasLinkPlaceholder) {
            $replyMsg .= "\n\n🔗 *Klik untuk langsung presensi:*\n{$claimUrl}";
        }

        return [
            'success' => true,
            'status' => 'verified',
            'pegawai_id' => $empId,
            'session_id' => $sessionId,
            'claim_url' => $claimUrl,
            'reply_text' => $replyMsg,
        ];
    }

    /**
     * Poll verification status and atomically claim one-time session token for HttpOnly cookie.
     */
    public static function pollAndClaimChallenge(string $pollToken): array
    {
        self::ensureTablesExist();
        if (strlen($pollToken) < 32) {
            return ['status' => 'invalid', 'message' => 'Token polling tidak valid.'];
        }

        $pollHash = hash('sha256', $pollToken);
        $ch = Database::fetch('SELECT * FROM presensi_verif_challenges WHERE poll_token_hash = ? LIMIT 1', [$pollHash]);
        if (!$ch) {
            return ['status' => 'invalid', 'message' => 'Sesi verifikasi tidak ditemukan. Silakan muat ulang halaman.'];
        }

        if ($ch['status'] === 'pending' && strtotime((string) $ch['expires_at']) < time()) {
            Database::update('presensi_verif_challenges', ['status' => 'expired', 'status_message' => 'Kode verifikasi kedaluwarsa'], 'id = ?', [(int) $ch['id']]);
            return ['status' => 'expired', 'message' => 'Kode verifikasi sudah kedaluwarsa. Silakan muat ulang kode.'];
        }

        if ($ch['status'] === 'verified' && !empty($ch['claim_token_encrypted'])) {
            $rawToken = decrypt_secret((string) $ch['claim_token_encrypted']);
            if ($rawToken === '') {
                return ['status' => 'failed', 'message' => 'Gagal mendekripsi token sesi.'];
            }
            // Single-use claim: clear encrypted token immediately
            Database::update('presensi_verif_challenges', [
                'status' => 'claimed',
                'claim_token_encrypted' => null,
            ], 'id = ?', [(int) $ch['id']]);

            $settings = self::getSettings();
            return [
                'status' => 'verified',
                'session_token' => $rawToken,
                'expiry_days' => max(1, (int) ($settings['session_expiry_days'] ?? 30)),
                'message' => (string) ($ch['status_message'] ?? 'Verifikasi berhasil!'),
            ];
        }

        return [
            'status' => (string) $ch['status'],
            'message' => (string) ($ch['status_message'] ?? ''),
        ];
    }

    public static function getPublicBaseUrl(): string
    {
        $base = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
        if ($base === '' || !str_starts_with($base, 'http')) {
            return 'https://virtualoffice.pmi-jateng.or.id';
        }
        return $base;
    }

    /**
     * Claim 1-tap clickable link sent via WhatsApp and issue a fresh session cookie for this browser.
     */
    public static function claimByMagicToken(string $magicToken, string $ip, string $ua): array
    {
        self::ensureTablesExist();
        $magicToken = trim($magicToken);
        if (strlen($magicToken) < 32 || !ctype_xdigit($magicToken)) {
            return ['success' => false, 'message' => 'Link verifikasi tidak valid.'];
        }

        $magicHash = hash('sha256', $magicToken);
        $ch = Database::fetch(
            "SELECT * FROM presensi_verif_challenges
             WHERE magic_token_hash = ? AND status IN ('verified', 'claimed') AND magic_claimed_at IS NULL
             LIMIT 1",
            [$magicHash]
        );
        if (!$ch || empty($ch['pegawai_id']) || strtotime((string) $ch['expires_at']) < time()) {
            return ['success' => false, 'message' => 'Link verifikasi sudah kedaluwarsa atau telah digunakan.'];
        }

        $empId = (int) $ch['pegawai_id'];
        $emp = Database::fetch('SELECT id, name, is_active, deleted_at FROM employees WHERE id = ? LIMIT 1', [$empId]);
        if (!$emp || $emp['deleted_at'] !== null || empty($emp['is_active'])) {
            return ['success' => false, 'message' => 'Akun pegawai/relawan tidak aktif.'];
        }

        $settings = self::getSettings();
        $rawSessionToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawSessionToken);
        $expiryDays = max(1, (int) ($settings['session_expiry_days'] ?? 30));
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiryDays * 86400));

        Database::insert('presensi_sessions', [
            'pegawai_id' => $empId,
            'token_hash' => $tokenHash,
            'device_identifier' => substr($ua, 0, 255),
            'ip_address' => substr($ip, 0, 45),
            'expires_at' => $expiresAt,
            'last_used_at' => date('Y-m-d H:i:s'),
            'status' => 'active',
        ]);

        Database::update('presensi_verif_challenges', [
            'magic_claimed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $ch['id']]);

        return [
            'success' => true,
            'session_token' => $rawSessionToken,
            'expiry_days' => $expiryDays,
        ];
    }

    /**
     * Resolve active browser session from cookie token hash + verify active employee.
     */
    public static function resolveActiveSession(?string $rawCookieToken): ?array
    {
        self::ensureTablesExist();
        if (!$rawCookieToken || strlen($rawCookieToken) < 32) {
            return null;
        }

        $tokenHash = hash('sha256', $rawCookieToken);
        $row = Database::fetch(
            "SELECT s.id AS session_id, s.pegawai_id, s.expires_at, s.status AS session_status, s.revoked_at,
                    e.id, e.name, e.person_type, e.employment_status, e.position, e.unit_name, e.bagian_name, e.seksi_name,
                    e.phone_wa, e.is_active, e.deleted_at, e.nip
             FROM presensi_sessions s
             INNER JOIN employees e ON e.id = s.pegawai_id
             WHERE s.token_hash = ? LIMIT 1",
            [$tokenHash]
        );

        if (!$row) {
            return null;
        }
        if ($row['session_status'] !== 'active' || $row['revoked_at'] !== null) {
            return null;
        }
        if (strtotime((string) $row['expires_at']) <= time()) {
            Database::update('presensi_sessions', ['status' => 'expired'], 'id = ?', [(int) $row['session_id']]);
            return null;
        }
        if ($row['deleted_at'] !== null || empty($row['is_active'])) {
            return null;
        }

        $settings = self::getSettings();
        if (!empty($settings['restrict_to_petugas_list'])) {
            $petugas = Database::fetch('SELECT status_aktif FROM presensi_petugas WHERE pegawai_id = ? LIMIT 1', [(int) $row['pegawai_id']]);
            if (!$petugas || empty($petugas['status_aktif'])) {
                return null;
            }
        }

        Database::update('presensi_sessions', ['last_used_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $row['session_id']]);
        return $row;
    }

    public static function revokeSession(int $sessionId, ?int $adminId = null): bool
    {
        self::ensureTablesExist();
        $affected = Database::update(
            'presensi_sessions',
            [
                'status' => 'revoked',
                'revoked_at' => date('Y-m-d H:i:s'),
                'revoked_by' => $adminId,
            ],
            "id = ? AND status = 'active'",
            [$sessionId]
        );
        if ($affected > 0 && $adminId !== null) {
            AuditLogger::log('presensi_session_revoked', 'presensi_posko', 'presensi_sessions', (string) $sessionId, "Mencabut sesi verifikasi presensi #{$sessionId}");
        }
        return $affected > 0;
    }

    public static function revokeSessionByRawToken(?string $rawCookieToken): void
    {
        if (!$rawCookieToken || strlen($rawCookieToken) < 32) {
            return;
        }
        $hash = hash('sha256', $rawCookieToken);
        Database::update(
            'presensi_sessions',
            ['status' => 'revoked', 'revoked_at' => date('Y-m-d H:i:s')],
            "token_hash = ? AND status = 'active'",
            [$hash]
        );
    }

    public static function formatEmployeeUnit(array $emp): string
    {
        $parts = array_values(array_filter([
            trim((string) ($emp['position'] ?? '')),
            trim((string) ($emp['bagian_name'] ?? '')),
            trim((string) ($emp['unit_name'] ?? '')),
        ]));
        if (($emp['person_type'] ?? '') === 'relawan' || ($emp['employment_status'] ?? '') === 'relawan') {
            if (empty($parts)) {
                return 'Relawan Posko';
            }
            if (!preg_match('/relawan/i', implode(' ', $parts))) {
                array_unshift($parts, 'Relawan Posko');
            }
        }
        return !empty($parts) ? implode(' — ', array_unique($parts)) : 'Petugas Piket Posko';
    }

    /**
     * Determine current Posko picket shift:
     * - Shift Pagi: 07:00 - 18:59 WIB (same date)
     * - Shift Malam: 19:00 - 06:59 WIB (19:00-23:59 same date, 00:00-06:59 belongs to previous day's Shift Malam)
     */
    public static function determineShiftInfo(?int $timestamp = null): array
    {
        $ts = $timestamp ?? time();
        $hour = (int) date('G', $ts);
        if ($hour >= 7 && $hour < 19) {
            return [
                'shift_type' => 'pagi',
                'shift_date' => date('Y-m-d', $ts),
                'label' => 'Shift Pagi (07.00–19.00 WIB)',
            ];
        }
        $shiftDate = $hour < 7 ? date('Y-m-d', strtotime('-1 day', $ts)) : date('Y-m-d', $ts);
        return [
            'shift_type' => 'malam',
            'shift_date' => $shiftDate,
            'label' => 'Shift Malam (19.00–07.00 WIB)',
        ];
    }

    public static function getShiftLabel(string $shiftType): string
    {
        return $shiftType === 'malam'
            ? 'Shift Malam (19.00–07.00 WIB)'
            : 'Shift Pagi (07.00–19.00 WIB)';
    }

    public static function getTodayLog(int $pegawaiId, ?string $date = null): ?array
    {
        self::ensureTablesExist();
        if ($date !== null) {
            return Database::fetch(
                'SELECT * FROM presensi_log WHERE pegawai_id = ? AND tanggal_presensi = ? ORDER BY id DESC LIMIT 1',
                [$pegawaiId, $date]
            );
        }

        // First check if officer has an open unclosed shift (handles overnight Shift Malam checkout)
        $open = Database::fetch(
            "SELECT * FROM presensi_log
             WHERE pegawai_id = ? AND checkin_at IS NOT NULL AND checkout_at IS NULL
               AND checkin_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
             ORDER BY id DESC LIMIT 1",
            [$pegawaiId]
        );
        if ($open) {
            return $open;
        }

        $shiftInfo = self::determineShiftInfo();
        return Database::fetch(
            'SELECT * FROM presensi_log WHERE pegawai_id = ? AND tanggal_presensi = ? AND shift_type = ? LIMIT 1',
            [$pegawaiId, $shiftInfo['shift_date'], $shiftInfo['shift_type']]
        );
    }

    /**
     * Transactional server-time Check-In with row lock, shift detection & geofence check.
     */
    public static function performCheckIn(array $emp, float $lat, float $lng, float $accuracy): array
    {
        self::ensureTablesExist();
        $settings = self::getSettings();
        $loc = self::validateLocation($lat, $lng, $accuracy, $settings);
        if (!$loc['valid']) {
            return ['success' => false, 'message' => $loc['message'], 'location' => $loc];
        }

        $empId = (int) $emp['pegawai_id'];
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);
        $shiftInfo = self::determineShiftInfo($nowTs);
        $shiftDate = $shiftInfo['shift_date'];
        $shiftType = $shiftInfo['shift_type'];
        $address = self::reverseGeocode($lat, $lng, $settings);

        // Determine status based on optional schedule & anomaly
        $status = 'SEDANG_BERTUGAS';
        if (!empty($loc['anomaly'])) {
            $status = 'PERLU_VERIFIKASI';
        } elseif (!empty($settings['jadwal_enabled'])) {
            $mulai = $shiftType === 'malam' ? '19:00:00' : (string) ($settings['jadwal_mulai'] ?? '07:00:00');
            $tol = max(0, (int) ($settings['toleransi_terlambat_menit'] ?? 15));
            $deadlineTs = strtotime($shiftDate . ' ' . $mulai) + ($tol * 60);
            if ($nowTs > $deadlineTs) {
                $status = 'TERLAMBAT';
            }
        }

        try {
            Database::beginTransaction();
            $openShift = Database::fetch(
                "SELECT * FROM presensi_log
                 WHERE pegawai_id = ? AND checkin_at IS NOT NULL AND checkout_at IS NULL
                   AND checkin_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                 FOR UPDATE",
                [$empId]
            );
            if ($openShift) {
                Database::rollBack();
                return [
                    'success' => false,
                    'message' => 'Anda masih memiliki sesi piket aktif (' . self::getShiftLabel((string) ($openShift['shift_type'] ?? 'pagi')) . '). Silakan check-out terlebih dahulu.',
                ];
            }

            $existing = Database::fetch(
                'SELECT * FROM presensi_log WHERE pegawai_id = ? AND tanggal_presensi = ? AND shift_type = ? FOR UPDATE',
                [$empId, $shiftDate, $shiftType]
            );
            if ($existing) {
                Database::rollBack();
                return [
                    'success' => false,
                    'message' => 'Anda sudah melakukan check-in pada ' . $shiftInfo['label'] . ' (' . substr((string) $existing['checkin_at'], 11, 5) . ' WIB).',
                ];
            }

            $logId = Database::insert('presensi_log', [
                'pegawai_id' => $empId,
                'snapshot_nama' => (string) $emp['name'],
                'snapshot_unit' => self::formatEmployeeUnit($emp),
                'snapshot_jabatan' => (string) ($emp['position'] ?? ''),
                'snapshot_phone_wa' => (string) ($emp['phone_wa'] ?? ''),
                'tanggal_presensi' => $shiftDate,
                'shift_type' => $shiftType,
                'checkin_at' => $now,
                'checkin_latitude' => round($lat, 7),
                'checkin_longitude' => round($lng, 7),
                'checkin_accuracy' => round($accuracy, 2),
                'checkin_address' => $address,
                'checkin_distance' => $loc['distance'],
                'status' => $status,
                'anomaly_notes' => $loc['anomaly'] ?? null,
            ]);
            Database::commit();

            return [
                'success' => true,
                'log_id' => $logId,
                'message' => 'Check-In ' . $shiftInfo['label'] . ' berhasil tercatat pada ' . date('H:i:s', $nowTs) . ' WIB.',
                'log' => Database::fetch('SELECT * FROM presensi_log WHERE id = ? LIMIT 1', [$logId]),
            ];
        } catch (Throwable $e) {
            Database::rollBack();
            return ['success' => false, 'message' => 'Gagal menyimpan check-in: ' . $e->getMessage()];
        }
    }

    /**
     * Transactional server-time Check-Out with duration calculation & anomaly detection.
     */
    public static function performCheckOut(array $emp, float $lat, float $lng, float $accuracy): array
    {
        self::ensureTablesExist();
        $settings = self::getSettings();
        $empId = (int) $emp['pegawai_id'];
        $now = date('Y-m-d H:i:s');

        try {
            Database::beginTransaction();
            $existing = Database::fetch(
                "SELECT * FROM presensi_log
                 WHERE pegawai_id = ? AND checkin_at IS NOT NULL AND checkout_at IS NULL
                   AND checkin_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                 ORDER BY id DESC LIMIT 1 FOR UPDATE",
                [$empId]
            );
            if (!$existing) {
                Database::rollBack();
                return ['success' => false, 'message' => 'Tidak ditemukan sesi check-in aktif. Silakan check-in terlebih dahulu.'];
            }

            $loc = self::validateLocation($lat, $lng, $accuracy, $settings, $existing);
            if (!$loc['valid']) {
                Database::rollBack();
                return ['success' => false, 'message' => $loc['message'], 'location' => $loc];
            }

            $address = self::reverseGeocode($lat, $lng, $settings);
            $duration = max(0, strtotime($now) - strtotime((string) $existing['checkin_at']));

            $newAnomalies = array_filter([
                trim((string) ($existing['anomaly_notes'] ?? '')),
                trim((string) ($loc['anomaly'] ?? '')),
            ]);
            $newStatus = !empty($newAnomalies) ? 'PERLU_VERIFIKASI' : 'SELESAI';

            Database::update('presensi_log', [
                'checkout_at' => $now,
                'checkout_latitude' => round($lat, 7),
                'checkout_longitude' => round($lng, 7),
                'checkout_accuracy' => round($accuracy, 2),
                'checkout_address' => $address,
                'checkout_distance' => $loc['distance'],
                'duration_seconds' => $duration,
                'status' => $newStatus,
                'anomaly_notes' => !empty($newAnomalies) ? implode(' | ', $newAnomalies) : null,
            ], 'id = ?', [(int) $existing['id']]);
            Database::commit();

            return [
                'success' => true,
                'message' => 'Check-Out ' . self::getShiftLabel((string) ($existing['shift_type'] ?? 'pagi')) . ' berhasil tercatat pada ' . date('H:i:s') . ' WIB. Durasi piket: ' . self::formatDuration($duration) . '.',
                'log' => Database::fetch('SELECT * FROM presensi_log WHERE id = ? LIMIT 1', [(int) $existing['id']]),
            ];
        } catch (Throwable $e) {
            Database::rollBack();
            return ['success' => false, 'message' => 'Gagal menyimpan check-out: ' . $e->getMessage()];
        }
    }

    /**
     * Admin correction with mandatory reason and immutable audit trail.
     */
    public static function correctLog(int $logId, array $input, int $adminId): array
    {
        self::ensureTablesExist();
        $old = Database::fetch('SELECT * FROM presensi_log WHERE id = ? LIMIT 1', [$logId]);
        if (!$old) {
            return ['success' => false, 'message' => 'Data presensi tidak ditemukan.'];
        }
        $reason = trim((string) ($input['correction_reason'] ?? ''));
        if ($reason === '') {
            return ['success' => false, 'message' => 'Alasan koreksi wajib diisi.'];
        }

        $tgl = (string) $old['tanggal_presensi'];
        $checkinAt = trim((string) ($input['checkin_at'] ?? ''));
        $checkoutAt = trim((string) ($input['checkout_at'] ?? ''));

        $parseDt = static function (string $val) use ($tgl): ?string {
            if ($val === '') {
                return null;
            }
            if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $val)) {
                return $tgl . ' ' . (strlen($val) === 5 ? $val . ':00' : $val);
            }
            $ts = strtotime($val);
            return $ts ? date('Y-m-d H:i:s', $ts) : null;
        };

        $newIn = $parseDt($checkinAt) ?? $old['checkin_at'];
        $newOut = $checkoutAt === '' ? null : ($parseDt($checkoutAt) ?? $old['checkout_at']);
        $duration = ($newIn && $newOut) ? max(0, strtotime($newOut) - strtotime($newIn)) : null;

        $allowedStatuses = ['SEDANG_BERTUGAS', 'SELESAI', 'TERLAMBAT', 'PERLU_VERIFIKASI'];
        $newStatus = in_array((string) ($input['status'] ?? ''), $allowedStatuses, true)
            ? (string) $input['status']
            : ($newOut ? 'SELESAI' : (string) $old['status']);

        $newData = [
            'checkin_at' => $newIn,
            'checkout_at' => $newOut,
            'duration_seconds' => $duration,
            'status' => $newStatus,
            'corrected_by' => $adminId,
            'corrected_at' => date('Y-m-d H:i:s'),
            'correction_reason' => $reason,
        ];

        Database::update('presensi_log', $newData, 'id = ?', [$logId]);
        AuditLogger::log(
            'presensi_corrected',
            'presensi_posko',
            'presensi_log',
            (string) $logId,
            "Koreksi presensi #{$logId} ({$old['snapshot_nama']} - {$tgl}): {$reason}",
            $old,
            $newData
        );

        return ['success' => true, 'message' => 'Data presensi berhasil dikoreksi dan dicatat pada Audit Log.'];
    }

    public static function getDashboardSummary(?string $date = null): array
    {
        self::ensureTablesExist();
        $tgl = $date ?: date('Y-m-d');
        $settings = self::getSettings();

        if (!empty($settings['restrict_to_petugas_list'])) {
            $totalPetugas = (int) Database::fetchColumn(
                'SELECT COUNT(*) FROM presensi_petugas pp INNER JOIN employees e ON e.id = pp.pegawai_id WHERE pp.status_aktif = 1 AND e.deleted_at IS NULL AND e.is_active = 1'
            );
            $totalPegawai = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM presensi_petugas pp INNER JOIN employees e ON e.id = pp.pegawai_id WHERE pp.status_aktif = 1 AND e.deleted_at IS NULL AND e.is_active = 1 AND e.person_type = 'pegawai' AND COALESCE(e.employment_status,'') != 'relawan'"
            );
            $totalRelawan = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM presensi_petugas pp INNER JOIN employees e ON e.id = pp.pegawai_id WHERE pp.status_aktif = 1 AND e.deleted_at IS NULL AND e.is_active = 1 AND (e.person_type = 'relawan' OR e.employment_status = 'relawan')"
            );
        } else {
            $totalPetugas = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND (person_type IN ('pegawai', 'relawan') OR employment_status = 'relawan')"
            );
            $totalPegawai = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pegawai' AND COALESCE(employment_status,'') != 'relawan'"
            );
            $totalRelawan = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND (person_type = 'relawan' OR employment_status = 'relawan')"
            );
        }

        $checkedIn = (int) Database::fetchColumn('SELECT COUNT(*) FROM presensi_log WHERE tanggal_presensi = ? AND checkin_at IS NOT NULL', [$tgl]);
        $onDuty = (int) Database::fetchColumn("SELECT COUNT(*) FROM presensi_log WHERE tanggal_presensi = ? AND checkout_at IS NULL AND checkin_at IS NOT NULL", [$tgl]);
        $checkedOut = (int) Database::fetchColumn('SELECT COUNT(*) FROM presensi_log WHERE tanggal_presensi = ? AND checkout_at IS NOT NULL', [$tgl]);
        $totalDuration = (int) Database::fetchColumn('SELECT COALESCE(SUM(duration_seconds), 0) FROM presensi_log WHERE tanggal_presensi = ?', [$tgl]);

        return [
            'total_petugas' => $totalPetugas,
            'total_pegawai' => $totalPegawai,
            'total_relawan' => $totalRelawan,
            'checked_in' => $checkedIn,
            'on_duty' => $onDuty,
            'checked_out' => $checkedOut,
            'not_checked_in' => max(0, $totalPetugas - $checkedIn),
            'total_duration_seconds' => $totalDuration,
            'total_duration_label' => self::formatDuration($totalDuration),
        ];
    }

    public static function queryLogs(array $filters, int $page = 1, int $perPage = 25): array
    {
        self::ensureTablesExist();
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['q'])) {
            $q = '%' . trim((string) $filters['q']) . '%';
            $where[] = '(pl.snapshot_nama LIKE ? OR pl.snapshot_unit LIKE ? OR pl.snapshot_phone_wa LIKE ?)';
            array_push($params, $q, $q, $q);
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'pl.tanggal_presensi >= ?';
            $params[] = (string) $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'pl.tanggal_presensi <= ?';
            $params[] = (string) $filters['date_to'];
        }
        if (!empty($filters['pegawai_id'])) {
            $where[] = 'pl.pegawai_id = ?';
            $params[] = (int) $filters['pegawai_id'];
        }
        if (!empty($filters['unit'])) {
            $where[] = 'pl.snapshot_unit LIKE ?';
            $params[] = '%' . trim((string) $filters['unit']) . '%';
        }
        if (!empty($filters['status'])) {
            $where[] = 'pl.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['shift_type']) && in_array($filters['shift_type'], ['pagi', 'malam'], true)) {
            $where[] = 'pl.shift_type = ?';
            $params[] = (string) $filters['shift_type'];
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::fetchColumn("SELECT COUNT(*) FROM presensi_log pl WHERE {$whereSql}", $params);

        $perPage = max(1, min(500, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $rows = Database::fetchAll(
            "SELECT pl.*, u.name AS corrected_by_name
             FROM presensi_log pl
             LEFT JOIN users u ON u.id = pl.corrected_by
             WHERE {$whereSql}
             ORDER BY pl.tanggal_presensi DESC, pl.checkin_at DESC, pl.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public static function composeShareGuideMessage(?array $settings = null): string
    {
        $settings = $settings ?? self::getSettings();
        $link = self::getPublicBaseUrl() . '/presensi';
        $namaPosko = (string) ($settings['nama_posko'] ?? 'Posko PMI Provinsi Jawa Tengah');
        $radius = max(10, (int) ($settings['radius_meter'] ?? 100));
        $expiry = max(1, (int) ($settings['session_expiry_days'] ?? 30));
        $geofenceInfo = !empty($settings['geofence_enabled'])
            ? "Radius area posko: *{$radius} meter*"
            : 'Geofencing radius: *Fleksibel (koordinat tetap dicatat)*';
        $jadwalInfo = !empty($settings['jadwal_enabled'])
            ? "\n⏰ *Jam Piket:* " . substr((string) ($settings['jadwal_mulai'] ?? '08:00'), 0, 5) . ' – ' . substr((string) ($settings['jadwal_selesai'] ?? '16:00'), 0, 5) . ' WIB'
            : '';

        return "📍 *INFORMASI & TATA CARA PRESENSI PETUGAS PIKET POSKO*\n"
            . "*{$namaPosko}*\n"
            . "_Khusus Pegawai & Relawan PMI Provinsi Jawa Tengah_\n\n"
            . "🔗 *Link Presensi (1 Link untuk Semua Petugas):*\n{$link}\n\n"
            . "📌 *Ketentuan Lokasi & Sesi:*\n"
            . "• {$geofenceInfo}\n"
            . "• Sesi verifikasi berlaku *{$expiry} hari* per perangkat{$jadwalInfo}\n\n"
            . "📋 *TATA CARA PRESENSI:*\n"
            . "*A. Penggunaan Pertama Kali (Verifikasi 1x):*\n"
            . "1. Buka link presensi di atas.\n"
            . "2. Tekan tombol *VERIFIKASI MELALUI WHATSAPP*.\n"
            . "3. Kirim pesan kode verifikasi yang sudah terisi otomatis (jangan ubah kodenya).\n"
            . "4. Klik link balasan yang dikirim Bot WhatsApp PMI (atau kembali ke browser) — identitas Anda akan tampil otomatis.\n\n"
            . "*B. Check-In & Check-Out Piket:*\n"
            . "1. Pastikan GPS/Lokasi HP aktif dan izinkan akses lokasi di browser.\n"
            . "2. Pastikan berada di area posko (status *Lokasi Valid*).\n"
            . "3. Tekan *CHECK-IN PIKET POSKO* saat mulai bertugas.\n"
            . "4. Tekan *CHECK-OUT PIKET POSKO* saat selesai bertugas (durasi piket tercatat otomatis).\n\n"
            . "ℹ️ _Pada penggunaan berikutnya di HP/browser yang sama, tidak perlu verifikasi WhatsApp ulang selama sesi masih aktif._\n"
            . "⚠️ _Jika nomor WA belum terdaftar atau berganti nomor, silakan hubungi Admin Virtual Office._";
    }

    public static function getShareTargetConfig(): array
    {
        $rawGroups = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_share_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($rawGroups, true);
        if (!is_array($groups)) {
            $groups = [];
        }
        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_share_phones' LIMIT 1") ?: ''));
        return [
            'group_jids' => array_values(array_filter(array_map('strval', $groups))),
            'phones_raw' => $phones,
        ];
    }

    public static function saveShareTargetConfig(array $groupJids, string $manualGroupJids, string $manualPhones, int $adminId): void
    {
        $cleanGroups = [];
        foreach ($groupJids as $gj) {
            $gj = trim((string) $gj);
            if ($gj !== '') {
                $cleanGroups[$gj] = true;
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', $manualGroupJids) ?: []) as $mg) {
            $mg = trim($mg);
            if ($mg !== '') {
                if (!str_contains($mg, '@')) {
                    $mg .= '@g.us';
                }
                $cleanGroups[$mg] = true;
            }
        }
        $jsonGroups = json_encode(array_keys($cleanGroups));
        $phonesClean = trim($manualPhones);

        $upsert = static function (string $key, string $val) use ($adminId): void {
            $exists = Database::fetchColumn('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
            if ($exists) {
                Database::update('settings', ['setting_value' => $val, 'updated_by' => $adminId], 'setting_key = ?', [$key]);
            } else {
                Database::insert('settings', [
                    'setting_key' => $key,
                    'setting_value' => $val,
                    'setting_group' => 'presensi_posko',
                    'is_encrypted' => 0,
                    'updated_by' => $adminId,
                ]);
            }
        };

        $upsert('presensi_share_group_jids', (string) $jsonGroups);
        $upsert('presensi_share_phones', $phonesClean);
        AuditLogger::log('presensi_share_targets_updated', 'presensi_posko', 'settings', 'presensi_share_group_jids', 'Memperbarui daftar grup WA tujuan share link presensi');
    }

    public static function shareGuideToWa(
        array $groupJids,
        string $manualGroupJids,
        string $manualPhones,
        ?string $customMessage,
        int $adminId
    ): array {
        self::ensureTablesExist();
        $targets = [];

        foreach ($groupJids as $gj) {
            $gj = trim((string) $gj);
            if ($gj !== '') {
                $targets[$gj] = 'group';
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', $manualGroupJids) ?: []) as $mg) {
            $mg = trim($mg);
            if ($mg !== '') {
                if (!str_contains($mg, '@')) {
                    $mg .= '@g.us';
                }
                $targets[$mg] = 'group';
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', $manualPhones) ?: []) as $mp) {
            $norm = EmployeesController::normalizeWaPhone(trim($mp));
            if ($norm !== null) {
                $targets[$norm] = 'private';
            }
        }

        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Pilih minimal satu grup WhatsApp atau masukkan nomor WA tujuan.'];
        }

        $msg = trim((string) $customMessage);
        if ($msg === '') {
            $msg = self::composeShareGuideMessage();
        }

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $sent = 0;
        $errors = [];

        foreach ($targets as $target => $type) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, (string) $target, $msg);
            if (!empty($res['success'])) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            try {
                Database::insert('wa_messages', [
                    'chat_type' => $type,
                    'chat_jid' => (string) $target,
                    'sender_name' => 'Share Link Presensi Posko',
                    'incoming_text' => '[Share Link & Tata Cara Presensi Posko]',
                    'reply_text' => $msg,
                    'model_used' => 'Presensi Piket Posko',
                    'status' => !empty($res['success']) ? 'outbound_manual' : 'error',
                    'reason' => !empty($res['success']) ? 'Link & tata cara presensi dibagikan ke WA' : ($res['error'] ?? 'Gagal'),
                ]);
            } catch (Throwable) {
            }
        }

        if ($sent > 0) {
            AuditLogger::log('presensi_link_shared', 'presensi_posko', 'presensi_settings', '1', "Membagikan link & tata cara presensi ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Link & tata cara presensi berhasil dikirim ke {$sent} tujuan WhatsApp!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim ke WhatsApp: ' . implode('; ', $errors)];
    }

    /**
     * Bulk-save selected Posko picket personnel (Pegawai & Relawan) in `presensi_petugas`.
     */
    public static function savePetugasRoster(array $selectedIds, int $adminId): int
    {
        self::ensureTablesExist();
        $cleanIds = [];
        foreach ($selectedIds as $rawId) {
            $id = (int) $rawId;
            if ($id > 0) {
                $cleanIds[$id] = true;
            }
        }
        $ids = array_keys($cleanIds);

        try {
            Database::beginTransaction();
            Database::execute('UPDATE presensi_petugas SET status_aktif = 0');

            $activeCount = 0;
            foreach ($ids as $empId) {
                $existsEmp = Database::fetchColumn('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL LIMIT 1', [$empId]);
                if (!$existsEmp) {
                    continue;
                }
                $existing = Database::fetch('SELECT id FROM presensi_petugas WHERE pegawai_id = ? LIMIT 1', [$empId]);
                if ($existing) {
                    Database::update('presensi_petugas', ['status_aktif' => 1], 'id = ?', [(int) $existing['id']]);
                } else {
                    Database::insert('presensi_petugas', ['pegawai_id' => $empId, 'status_aktif' => 1]);
                }
                $activeCount++;
            }
            Database::commit();

            AuditLogger::log('presensi_petugas_bulk_updated', 'presensi_posko', 'presensi_petugas', null, "Memperbarui daftar personil piket posko ({$activeCount} personil aktif)");
            return $activeCount;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function getRecapShiftConfig(): array
    {
        $rawGroups = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($rawGroups, true);
        if (!is_array($groups)) {
            $groups = [];
        }
        return [
            'enabled' => (int) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_enabled' LIMIT 1") ?: 0),
            'group_jids' => array_values(array_filter(array_map('strval', $groups))),
            'phones_raw' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_phones' LIMIT 1") ?: '')),
            'time_pagi' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_time_pagi' LIMIT 1") ?: '08:30')),
            'time_malam' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_time_malam' LIMIT 1") ?: '20:30')),
            'last_sent_pagi' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_last_pagi' LIMIT 1") ?: '')),
            'last_sent_malam' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'presensi_recap_last_malam' LIMIT 1") ?: '')),
        ];
    }

    public static function saveRecapShiftConfig(array $input, int $adminId): void
    {
        $groupJids = is_array($input['recap_group_jids'] ?? null) ? $input['recap_group_jids'] : [];
        $manualGroups = (string) ($input['recap_manual_group_jids'] ?? '');
        $cleanGroups = [];
        foreach ($groupJids as $gj) {
            $gj = trim((string) $gj);
            if ($gj !== '') {
                $cleanGroups[$gj] = true;
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', $manualGroups) ?: []) as $mg) {
            $mg = trim($mg);
            if ($mg !== '') {
                if (!str_contains($mg, '@')) {
                    $mg .= '@g.us';
                }
                $cleanGroups[$mg] = true;
            }
        }

        $upsert = static function (string $key, string $val) use ($adminId): void {
            $exists = Database::fetchColumn('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
            if ($exists) {
                Database::update('settings', ['setting_value' => $val, 'updated_by' => $adminId], 'setting_key = ?', [$key]);
            } else {
                Database::insert('settings', [
                    'setting_key' => $key,
                    'setting_value' => $val,
                    'setting_group' => 'presensi_posko',
                    'is_encrypted' => 0,
                    'updated_by' => $adminId,
                ]);
            }
        };

        $upsert('presensi_recap_enabled', !empty($input['recap_enabled']) ? '1' : '0');
        $upsert('presensi_recap_group_jids', (string) json_encode(array_keys($cleanGroups)));
        $upsert('presensi_recap_phones', trim((string) ($input['recap_phones'] ?? '')));
        $upsert('presensi_recap_time_pagi', substr(self::normalizeTime((string) ($input['recap_time_pagi'] ?? '08:30'), '08:30:00'), 0, 5));
        $upsert('presensi_recap_time_malam', substr(self::normalizeTime((string) ($input['recap_time_malam'] ?? '20:30'), '20:30:00'), 0, 5));
        AuditLogger::log('presensi_recap_config_updated', 'presensi_posko', 'settings', 'presensi_recap_enabled', 'Memperbarui konfigurasi Rekap Presensi Piket Posko per Shift');
    }

    public static function composeShiftRecapMessage(string $shift = 'all', ?string $date = null): string
    {
        self::ensureTablesExist();
        $settings = self::getSettings();
        $tgl = $date ?: date('Y-m-d');
        $tglId = format_date_id($tgl);
        $namaPosko = (string) ($settings['nama_posko'] ?? 'Posko PMI Provinsi Jawa Tengah');

        $shiftsToBuild = ($shift === 'pagi' || $shift === 'malam') ? [$shift] : ['pagi', 'malam'];
        $sections = [];

        foreach ($shiftsToBuild as $sh) {
            $rows = Database::fetchAll(
                'SELECT * FROM presensi_log WHERE tanggal_presensi = ? AND shift_type = ? ORDER BY checkin_at ASC, id ASC',
                [$tgl, $sh]
            );
            $shTitle = $sh === 'malam' ? '🌙 *SHIFT MALAM (19.00 – 07.00 WIB)*' : '☀️ *SHIFT PAGI (07.00 – 19.00 WIB)*';
            if (empty($rows)) {
                $sections[] = "{$shTitle}\n_Belum ada personil piket yang check-in._";
                continue;
            }
            $lines = [];
            foreach ($rows as $i => $r) {
                $in = $r['checkin_at'] ? substr((string) $r['checkin_at'], 11, 5) . ' WIB' : '-';
                $out = $r['checkout_at'] ? substr((string) $r['checkout_at'], 11, 5) . ' WIB' : 'Belum Check-Out';
                $dur = $r['duration_seconds'] ? ' | ⏱️ ' . self::formatDuration((int) $r['duration_seconds']) : '';
                $st = str_replace('_', ' ', (string) $r['status']);
                $lines[] = ($i + 1) . ". *{$r['snapshot_nama']}* ({$st})\n   Masuk: *{$in}* | Pulang: *{$out}*{$dur}";
            }
            $sections[] = "{$shTitle} (" . count($rows) . " personil):\n" . implode("\n", $lines);
        }

        return "📋 *REKAP PRESENSI PIKET POSKO PER SHIFT*\n"
            . "*{$namaPosko}*\n"
            . "📅 _{$tglId} • Dicatat pukul " . date('H:i') . " WIB_\n\n"
            . implode("\n\n", $sections) . "\n\n"
            . "🔗 *Link Presensi:* " . self::getPublicBaseUrl() . '/presensi';
    }

    public static function sendShiftRecap(string $shift = 'all', ?string $date = null, bool $force = true): array
    {
        self::ensureTablesExist();
        $cfg = self::getRecapShiftConfig();
        $targets = [];
        foreach (($cfg['group_jids'] ?? []) as $gj) {
            if (trim((string) $gj) !== '') {
                $targets[trim((string) $gj)] = 'group';
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', (string) ($cfg['phones_raw'] ?? '')) ?: []) as $mp) {
            $norm = EmployeesController::normalizeWaPhone(trim($mp));
            if ($norm !== null) {
                $targets[$norm] = 'private';
            }
        }

        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada grup atau nomor WA tujuan yang diatur untuk Rekap Presensi Piket Posko.'];
        }

        $msg = self::composeShiftRecapMessage($shift, $date);
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $sent = 0;
        $errors = [];

        foreach ($targets as $target => $type) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, (string) $target, $msg);
            if (!empty($res['success'])) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            try {
                Database::insert('wa_messages', [
                    'chat_type' => $type,
                    'chat_jid' => (string) $target,
                    'sender_name' => 'Rekap Presensi Posko (' . strtoupper($shift) . ')',
                    'incoming_text' => '[Rekap Presensi Posko Shift ' . strtoupper($shift) . ' ' . ($date ?: date('Y-m-d')) . ']',
                    'reply_text' => $msg,
                    'model_used' => 'Presensi Piket Posko Shift',
                    'status' => !empty($res['success']) ? 'outbound_manual' : 'error',
                    'reason' => !empty($res['success']) ? 'Rekap shift terkirim' : ($res['error'] ?? 'Gagal'),
                ]);
            } catch (Throwable) {
            }
        }

        if ($sent > 0) {
            AuditLogger::log('presensi_shift_recap_sent', 'presensi_posko', 'presensi_log', null, "Rekap presensi shift ({$shift}) dikirim ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Rekap presensi shift (" . strtoupper($shift) . ") berhasil dikirim ke {$sent} tujuan WA!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim rekap presensi shift: ' . implode('; ', $errors)];
    }

    public static function sendScheduledShiftRecaps(bool $force = false): array
    {
        self::ensureTablesExist();
        $cfg = self::getRecapShiftConfig();
        if (!$force && empty($cfg['enabled'])) {
            return ['success' => false, 'sent' => 0];
        }

        $today = date('Y-m-d');
        $nowHm = date('H:i');
        $sentTotal = 0;

        $upsert = static function (string $key, string $val): void {
            $exists = Database::fetchColumn('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
            if ($exists) {
                Database::update('settings', ['setting_value' => $val], 'setting_key = ?', [$key]);
            } else {
                Database::insert('settings', ['setting_key' => $key, 'setting_value' => $val, 'setting_group' => 'presensi_posko', 'is_encrypted' => 0]);
            }
        };

        if ($cfg['time_pagi'] !== '' && $cfg['last_sent_pagi'] !== $today && $nowHm >= $cfg['time_pagi']) {
            $r1 = self::sendShiftRecap('pagi', $today, $force);
            if (!empty($r1['success'])) {
                $upsert('presensi_recap_last_pagi', $today);
                $sentTotal += (int) ($r1['sent'] ?? 0);
            }
        }

        if ($cfg['time_malam'] !== '' && $cfg['last_sent_malam'] !== $today && $nowHm >= $cfg['time_malam']) {
            $r2 = self::sendShiftRecap('malam', $today, $force);
            if (!empty($r2['success'])) {
                $upsert('presensi_recap_last_malam', $today);
                $sentTotal += (int) ($r2['sent'] ?? 0);
            }
        }

        return ['success' => $sentTotal > 0, 'sent' => $sentTotal];
    }

    private static function logVerification(
        string $phone,
        ?int $pegawaiId,
        ?string $code,
        string $status,
        string $source,
        string $desc,
        string $ip
    ): void {
        try {
            Database::insert('presensi_verification_logs', [
                'nomor_whatsapp' => substr($phone, 0, 40),
                'pegawai_id' => $pegawaiId,
                'challenge_code' => $code,
                'status_verifikasi' => $status,
                'sumber_verifikasi' => substr($source, 0, 40),
                'waktu_verifikasi' => date('Y-m-d H:i:s'),
                'keterangan' => substr($desc, 0, 255),
                'ip_address' => substr($ip, 0, 45),
            ]);
        } catch (Throwable) {
        }
    }
}
