<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\Env;
use PDO;

final class EofficeAgendaSyncService
{
    public static function isConfigured(): bool
    {
        return trim((string) Env::get('EOFFICE_DB_NAME', '')) !== '';
    }

    public static function ensureColumns(): void
    {
        try {
            Database::fetchColumn('SELECT external_source, external_id, pengurus_hadir, staf_mendampingi FROM agendas LIMIT 1');
        } catch (\Throwable) {
            $pdo = Database::connect();
            $cols = [
                'external_source' => 'VARCHAR(40) NULL AFTER status',
                'external_id' => 'VARCHAR(64) NULL AFTER external_source',
                'pengurus_hadir' => 'TEXT NULL AFTER location',
                'staf_mendampingi' => 'TEXT NULL AFTER pengurus_hadir',
            ];
            foreach ($cols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agendas' AND COLUMN_NAME = ?",
                    [$col]
                );
                if (!$exists) {
                    $pdo->exec("ALTER TABLE agendas ADD COLUMN `{$col}` {$def}");
                }
            }
        }
    }

    /**
     * Auto-sync from E-Office if configured and last sync > $maxAgeMinutes ago.
     */
    public static function ensureFresh(int $maxAgeMinutes = 30): void
    {
        if (!self::isConfigured()) {
            return;
        }
        $last = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'eoffice_agenda_last_sync' LIMIT 1");
        if (!$last || (time() - strtotime((string) $last)) > ($maxAgeMinutes * 60)) {
            self::sync();
        }
    }

    /**
     * Read-only sync from E-Office MySQL/MariaDB database (sql_office_pmi_jateng_or_id.agendas)
     */
    public static function sync(): array
    {
        self::ensureColumns();

        $dbName = trim((string) Env::get('EOFFICE_DB_NAME', ''));
        if ($dbName === '') {
            return [
                'success' => false,
                'message' => 'EOFFICE_DB_NAME belum diatur di file .env server (contoh: EOFFICE_DB_NAME=sql_office_pmi_jateng_or_id).',
                'synced' => 0,
            ];
        }

        $host = trim((string) Env::get('EOFFICE_DB_HOST', (string) Env::get('DB_HOST', '127.0.0.1')));
        $port = trim((string) Env::get('EOFFICE_DB_PORT', (string) Env::get('DB_PORT', '3306')));
        $user = trim((string) Env::get('EOFFICE_DB_USER', (string) Env::get('DB_USER', '')));
        $pass = (string) Env::get('EOFFICE_DB_PASS', (string) Env::get('DB_PASS', ''));

        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
            $ePdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal terhubung ke database E-Office (' . $dbName . '): ' . $e->getMessage(),
                'synced' => 0,
            ];
        }

        try {
            $stmt = $ePdo->query('SELECT * FROM agendas ORDER BY id DESC LIMIT 150');
            $rows = $stmt ? $stmt->fetchAll() : [];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal membaca tabel agendas di E-Office: ' . $e->getMessage(),
                'synced' => 0,
            ];
        }

        $inserted = 0;
        $updated = 0;
        $validExtIds = [];

        foreach ($rows as $r) {
            $extId = (string) ($r['id'] ?? '');
            if ($extId === '') {
                continue;
            }
            $title = trim((string) ($r['title'] ?? $r['judul'] ?? $r['nama_kegiatan'] ?? $r['event_name'] ?? $r['subject'] ?? ''));
            if ($title === '') {
                continue;
            }

            $startDate = trim((string) ($r['start_date'] ?? $r['event_date'] ?? $r['tanggal'] ?? $r['date'] ?? ''));
            $endDate = trim((string) ($r['end_date'] ?? $startDate));
            $startTime = trim((string) ($r['start_time'] ?? $r['event_time'] ?? $r['waktu'] ?? $r['jam_mulai'] ?? '08:00:00'));
            $endTime = trim((string) ($r['end_time'] ?? $r['jam_selesai'] ?? ''));

            if ($startDate === '') {
                continue;
            }
            $startDt = self::combineDateTime($startDate, $startTime ?: '08:00:00');
            $endDt = $endDate !== '' ? self::combineDateTime($endDate, $endTime ?: '17:00:00') : null;

            $location = trim((string) ($r['location'] ?? $r['lokasi'] ?? $r['tempat'] ?? $r['place'] ?? ''));
            $bidang = trim((string) ($r['bidang'] ?? $r['category'] ?? $r['type'] ?? 'E-Office'));
            $pengurusHadir = trim((string) ($r['pengurus_hadir'] ?? ''));
            $stafMendampingi = trim((string) ($r['staf_mendampingi'] ?? ''));
            $dasarAcara = trim((string) ($r['dasar_acara'] ?? ''));

            $descParts = array_filter([
                trim((string) ($r['description'] ?? $r['deskripsi'] ?? $r['keterangan'] ?? $r['notes'] ?? '')),
                $dasarAcara !== '' ? 'Dasar Acara: ' . $dasarAcara : '',
            ]);
            $description = implode("\n", $descParts);

            $rawStatus = strtolower(trim((string) ($r['status'] ?? 'scheduled')));
            $status = match (true) {
                str_contains($rawStatus, 'batal') || str_contains($rawStatus, 'cancel') => 'cancelled',
                str_contains($rawStatus, 'selesai') || str_contains($rawStatus, 'done') || str_contains($rawStatus, 'complet') => 'completed',
                str_contains($rawStatus, 'berlangsung') || str_contains($rawStatus, 'ongoing') => 'ongoing',
                default => 'scheduled',
            };

            $payload = [
                'title' => mb_substr($title, 0, 250),
                'category' => mb_substr($bidang ?: 'E-Office', 0, 80),
                'description' => $description ?: null,
                'start_datetime' => $startDt,
                'end_datetime' => $endDt,
                'location' => mb_substr($location, 0, 250) ?: null,
                'pengurus_hadir' => $pengurusHadir !== '' ? $pengurusHadir : null,
                'staf_mendampingi' => $stafMendampingi !== '' ? $stafMendampingi : null,
                'status' => $status,
                'external_source' => 'eoffice',
                'external_id' => $extId,
            ];

            $existing = Database::fetch("SELECT id FROM agendas WHERE external_source = 'eoffice' AND external_id = ? LIMIT 1", [$extId]);
            if ($existing) {
                Database::update('agendas', $payload, 'id = ?', [(int) $existing['id']]);
                $updated++;
            } else {
                Database::insert('agendas', $payload);
                $inserted++;
            }
            $validExtIds[] = $extId;
        }

        // Save last sync timestamp
        $now = date('Y-m-d H:i:s');
        $setRow = Database::fetch("SELECT id FROM settings WHERE setting_key = 'eoffice_agenda_last_sync' LIMIT 1");
        if ($setRow) {
            Database::update('settings', ['setting_value' => $now], 'id = ?', [(int) $setRow['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'integrations',
                'setting_key' => 'eoffice_agenda_last_sync',
                'setting_value' => $now,
            ]);
        }

        $total = $inserted + $updated;
        AuditLogger::log('eoffice_agenda_synced', 'meetings', 'agendas', null, "Sync Agenda E-Office: {$inserted} baru, {$updated} diperbarui");

        return [
            'success' => true,
            'message' => "Sinkronisasi Agenda E-Office berhasil: {$inserted} agenda baru, {$updated} diperbarui (total {$total}).",
            'synced' => $total,
            'inserted' => $inserted,
            'updated' => $updated,
        ];
    }

    private static function combineDateTime(string $dateStr, string $timeStr): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/', $dateStr)) {
            return substr($dateStr, 0, 19);
        }
        $dateOnly = substr($dateStr, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateOnly)) {
            $ts = strtotime($dateStr);
            $dateOnly = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
        }
        $timeOnly = '08:00:00';
        if (preg_match('/(\d{1,2})[:\.](\d{2})/', $timeStr, $tm)) {
            $timeOnly = str_pad($tm[1], 2, '0', STR_PAD_LEFT) . ':' . $tm[2] . ':00';
        }
        return "{$dateOnly} {$timeOnly}";
    }
}
