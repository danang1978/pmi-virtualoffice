<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\EmployeesController;
use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\Env;
use PDO;

final class EofficeEmployeesSyncService
{
    public static function ensureColumns(): void
    {
        try {
            Database::fetchColumn('SELECT external_eoffice_user_id FROM employees LIMIT 1');
        } catch (\Throwable) {
            $pdo = Database::connect();
            $exists = Database::fetch(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'external_eoffice_user_id'"
            );
            if (!$exists) {
                $pdo->exec('ALTER TABLE employees ADD COLUMN `external_eoffice_user_id` INT UNSIGNED NULL AFTER id');
                $pdo->exec('ALTER TABLE employees ADD INDEX idx_emp_eoffice_uid (external_eoffice_user_id)');
            }
            // Ensure person_type supports all 4 categories
            $pdo->exec("ALTER TABLE employees MODIFY COLUMN person_type ENUM('pegawai','pengurus','dewan_kehormatan','relawan') NOT NULL DEFAULT 'pegawai'");
        }
    }

    /**
     * Read-only sync of Pegawai, Pengurus, Dewan Kehormatan, and Relawan from E-Office DB (sql_office_pmi_jateng_or_id)
     */
    public static function sync(): array
    {
        self::ensureColumns();

        $dbName = trim((string) Env::get('EOFFICE_DB_NAME', ''));
        if ($dbName === '') {
            return [
                'success' => false,
                'message' => 'EOFFICE_DB_NAME belum diatur di file .env server.',
                'inserted' => 0,
                'updated' => 0,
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
                PDO::ATTR_TIMEOUT => 12,
            ]);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal terhubung ke database E-Office (' . $dbName . '): ' . $e->getMessage(),
                'inserted' => 0,
                'updated' => 0,
            ];
        }

        // Discover tables & columns in E-Office dynamically so query never fails on schema differences
        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $empCols = isset($tables['employees'])
            ? array_flip($ePdo->query('SHOW COLUMNS FROM employees')->fetchAll(PDO::FETCH_COLUMN))
            : [];
        $userCols = isset($tables['users'])
            ? array_flip($ePdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN))
            : [];

        if (empty($userCols)) {
            return ['success' => false, 'message' => 'Tabel users tidak ditemukan di database E-Office.', 'inserted' => 0, 'updated' => 0];
        }

        // Build optional master table joins
        $selects = ['u.id AS eo_user_id'];
        $selects[] = isset($userCols['fullname']) ? 'u.fullname' : "'' AS fullname";
        $selects[] = isset($userCols['username']) ? 'u.username' : "'' AS username";
        $selects[] = isset($userCols['email']) ? 'u.email' : 'NULL AS email';
        $selects[] = isset($userCols['phone']) ? 'u.phone AS u_phone' : 'NULL AS u_phone';
        $selects[] = isset($userCols['user_type']) ? 'u.user_type' : "'pegawai' AS user_type";
        $selects[] = isset($userCols['is_active']) ? 'u.is_active' : '1 AS is_active';

        $joins = [];
        if (!empty($empCols)) {
            $joins[] = 'LEFT JOIN employees e ON u.id = e.user_id';
            $selects[] = isset($empCols['nip']) ? 'e.nip' : 'NULL AS nip';
            $selects[] = isset($empCols['phone']) ? 'e.phone AS e_phone' : (isset($empCols['no_hp']) ? 'e.no_hp AS e_phone' : 'NULL AS e_phone');

            // Birth date column variants
            $dobCol = null;
            foreach (['birth_date', 'tanggal_lahir', 'tgl_lahir', 'dob'] as $c) {
                if (isset($empCols[$c])) {
                    $dobCol = "e.{$c}";
                    break;
                }
            }
            if ($dobCol === null) {
                foreach (['birth_date', 'tanggal_lahir', 'tgl_lahir', 'dob'] as $c) {
                    if (isset($userCols[$c])) {
                        $dobCol = "u.{$c}";
                        break;
                    }
                }
            }
            $selects[] = ($dobCol ?: 'NULL') . ' AS raw_birth_date';

            // Jabatan
            if (isset($tables['master_jabatan']) && isset($empCols['jabatan_id'])) {
                $joins[] = 'LEFT JOIN master_jabatan mj ON e.jabatan_id = mj.id';
                $selects[] = 'mj.nama AS jabatan_name';
            } else {
                $selects[] = (isset($empCols['jabatan']) ? 'e.jabatan' : 'NULL') . ' AS jabatan_name';
            }

            // Unit
            if (isset($tables['master_unit']) && isset($empCols['unit_id'])) {
                $joins[] = 'LEFT JOIN master_unit mu ON e.unit_id = mu.id';
                $selects[] = 'mu.nama AS unit_name';
            } else {
                $selects[] = 'NULL AS unit_name';
            }

            // Bagian
            if (isset($tables['master_bagian']) && isset($empCols['bagian_id'])) {
                $joins[] = 'LEFT JOIN master_bagian mb ON e.bagian_id = mb.id';
                $selects[] = 'mb.nama AS bagian_name';
            } else {
                $selects[] = 'NULL AS bagian_name';
            }

            // Seksi
            if (isset($tables['master_seksi']) && isset($empCols['seksi_id'])) {
                $joins[] = 'LEFT JOIN master_seksi ms ON e.seksi_id = ms.id';
                $selects[] = 'ms.nama AS seksi_name';
            } else {
                $selects[] = 'NULL AS seksi_name';
            }

            // Jenis Kelamin (master_jenis_kelamin)
            if (isset($tables['master_jenis_kelamin']) && isset($empCols['jenis_kelamin_id'])) {
                $jkColList = $ePdo->query('SHOW COLUMNS FROM master_jenis_kelamin')->fetchAll(PDO::FETCH_COLUMN);
                $jkCols = array_flip($jkColList);
                $jkCol = 'NULL';
                foreach (['nama', 'name', 'jenis_kelamin', 'nama_jenis_kelamin', 'label', 'keterangan', 'kode'] as $cand) {
                    if (isset($jkCols[$cand])) {
                        $jkCol = "mjk.`{$cand}`";
                        break;
                    }
                }
                if ($jkCol === 'NULL') {
                    foreach ($jkColList as $c) {
                        if (!in_array(strtolower((string) $c), ['id', 'created_at', 'updated_at', 'is_active'], true)) {
                            $jkCol = "mjk.`{$c}`";
                            break;
                        }
                    }
                }
                $joins[] = 'LEFT JOIN master_jenis_kelamin mjk ON e.jenis_kelamin_id = mjk.id';
                $selects[] = "{$jkCol} AS gender_name";
            } else {
                $selects[] = 'NULL AS gender_name';
            }

            // Bidang Pengurus (dari employees.bidang_id ATAU master_bidang.ketua_bidang_user_id)
            if (isset($tables['master_bidang'])) {
                $bidangCols = array_flip($ePdo->query('SHOW COLUMNS FROM master_bidang')->fetchAll(PDO::FETCH_COLUMN));
                if (isset($empCols['bidang_id'])) {
                    $joins[] = 'LEFT JOIN master_bidang mbd ON e.bidang_id = mbd.id';
                }
                if (isset($bidangCols['ketua_bidang_user_id'])) {
                    $joins[] = 'LEFT JOIN master_bidang mbd_k ON mbd_k.ketua_bidang_user_id = u.id';
                    $selects[] = isset($empCols['bidang_id'])
                        ? 'COALESCE(NULLIF(mbd.nama, ""), NULLIF(mbd_k.nama, "")) AS bidang_name'
                        : 'mbd_k.nama AS bidang_name';
                    $selects[] = 'mbd_k.id AS is_ketua_bidang_id';
                } else {
                    $selects[] = isset($empCols['bidang_id']) ? 'mbd.nama AS bidang_name' : 'NULL AS bidang_name';
                    $selects[] = 'NULL AS is_ketua_bidang_id';
                }
            } else {
                $selects[] = 'NULL AS bidang_name, NULL AS is_ketua_bidang_id';
            }
        } else {
            $selects[] = 'NULL AS nip, NULL AS e_phone, NULL AS raw_birth_date, NULL AS jabatan_name, NULL AS unit_name, NULL AS bagian_name, NULL AS seksi_name, NULL AS gender_name, NULL AS bidang_name, NULL AS is_ketua_bidang_id';
        }

        EmployeesController::ensureGenderColumn();

        $sql = 'SELECT ' . implode(', ', $selects) . ' FROM users u ' . implode(' ', $joins) . ' ORDER BY u.id ASC';
        $rows = $ePdo->query($sql)->fetchAll();

        $inserted = 0;
        $updated = 0;
        $byType = ['pegawai' => 0, 'pengurus' => 0, 'dewan_kehormatan' => 0, 'relawan' => 0];

        foreach ($rows as $r) {
            $eoUid = (int) ($r['eo_user_id'] ?? 0);
            $username = strtolower(trim((string) ($r['username'] ?? '')));
            $name = trim((string) ($r['fullname'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($r['username'] ?? ''));
            }
            // Skip pure system/test admin accounts
            if ($name === '' || in_array($username, ['superadmin', 'admin', 'root', 'system'], true)) {
                continue;
            }

            $rawType = strtolower(trim((string) ($r['user_type'] ?? 'pegawai')));
            $jabatan = trim((string) ($r['jabatan_name'] ?? ''));
            $jabLow = strtolower($jabatan);

            if ($rawType === 'dewan_kehormatan' || str_contains($jabLow, 'dewan kehormatan')) {
                $personType = 'dewan_kehormatan';
            } elseif ($rawType === 'pengurus') {
                $personType = 'pengurus';
            } elseif ($rawType === 'relawan') {
                $personType = 'relawan';
            } else {
                $personType = 'pegawai';
            }

            $phoneRaw = trim((string) ($r['e_phone'] ?: ($r['u_phone'] ?? '')));
            $phone = EmployeesController::normalizeWaPhone($phoneRaw);
            $dob = !empty($r['raw_birth_date']) ? EmployeesController::parseDate(substr((string) $r['raw_birth_date'], 0, 10)) : null;
            $isActive = !empty($r['is_active']) ? 1 : 0;

            $defaultPos = match ($personType) {
                'pengurus' => 'Pengurus',
                'dewan_kehormatan' => 'Dewan Kehormatan',
                'relawan' => 'Relawan / Posko',
                default => 'Staf / Pegawai',
            };

            // Find existing record (by external_eoffice_user_id, exact name, or normalized phone)
            $existing = Database::fetch('SELECT * FROM employees WHERE external_eoffice_user_id = ? AND deleted_at IS NULL LIMIT 1', [$eoUid]);
            if (!$existing) {
                $existing = Database::fetch('SELECT * FROM employees WHERE LOWER(TRIM(name)) = LOWER(?) AND deleted_at IS NULL LIMIT 1', [$name]);
            }
            if (!$existing && $phone !== null) {
                $existing = Database::fetch('SELECT * FROM employees WHERE phone_wa = ? AND deleted_at IS NULL LIMIT 1', [$phone]);
            }

            $rawBidang = trim((string) ($r['bidang_name'] ?? ''));
            $bidangFormatted = $rawBidang !== ''
                ? (stripos($rawBidang, 'bidang') === 0 ? $rawBidang : 'Bidang ' . $rawBidang)
                : '';
            $resolvedPosition = $jabatan;
            if ($resolvedPosition === '' && $personType === 'pengurus' && !empty($r['is_ketua_bidang_id'])) {
                $resolvedPosition = 'Ketua Bidang';
            }

            $rawGenderName = strtolower(trim((string) ($r['gender_name'] ?? '')));
            $syncedGender = null;
            if ($rawGenderName !== '') {
                if (str_starts_with($rawGenderName, 'l') || str_contains($rawGenderName, 'pria') || str_contains($rawGenderName, 'male')) {
                    $syncedGender = 'L';
                } elseif (str_starts_with($rawGenderName, 'p') || str_contains($rawGenderName, 'wanita') || str_contains($rawGenderName, 'female')) {
                    $syncedGender = 'P';
                }
            }

            $existingBagian = trim((string) ($existing['bagian_name'] ?? ''));
            $pengurusBidang = $bidangFormatted !== ''
                ? $bidangFormatted
                : (stripos($existingBagian, 'bidang') === 0 ? $existingBagian : null);

            $payload = [
                'external_eoffice_user_id' => $eoUid,
                'person_type' => $personType,
                'unit_name' => $personType === 'pegawai' ? (trim((string) ($r['unit_name'] ?? '')) ?: ($existing['unit_name'] ?? null)) : null,
                'bagian_name' => $personType === 'pegawai'
                    ? (trim((string) ($r['bagian_name'] ?? '')) ?: ($existing['bagian_name'] ?? null))
                    : ($personType === 'pengurus' ? $pengurusBidang : null),
                'seksi_name' => $personType === 'pegawai' ? (trim((string) ($r['seksi_name'] ?? '')) ?: ($existing['seksi_name'] ?? null)) : null,
                'nip' => trim((string) ($r['nip'] ?? '')) ?: ($existing['nip'] ?? null),
                'name' => $name,
                'gender' => $syncedGender ?: ($existing['gender'] ?? null),
                'position' => $resolvedPosition ?: ($existing['position'] ?? $defaultPos),
                'employment_status' => $personType === 'relawan' ? 'relawan' : (in_array($personType, ['pengurus', 'dewan_kehormatan'], true) ? 'pengurus' : 'tetap'),
                'phone_wa' => $phone ?: ($existing['phone_wa'] ?? null),
                'email' => trim((string) ($r['email'] ?? '')) ?: ($existing['email'] ?? null),
                // Preserve existing birth_date if E-Office doesn't have it
                'birth_date' => $dob ?: ($existing['birth_date'] ?? null),
                'is_active' => $isActive,
            ];

            if ($existing) {
                if ($personType !== 'pegawai') {
                    $payload['department_id'] = null;
                }
                Database::update('employees', $payload, 'id = ?', [(int) $existing['id']]);
                $updated++;
            } else {
                $payload['department_id'] = $personType === 'pegawai' ? 1 : null;
                Database::insert('employees', $payload);
                $inserted++;
            }
            $byType[$personType]++;
        }

        $now = date('Y-m-d H:i:s');
        $setRow = Database::fetch("SELECT id FROM settings WHERE setting_key = 'eoffice_employees_last_sync' LIMIT 1");
        if ($setRow) {
            Database::update('settings', ['setting_value' => $now], 'id = ?', [(int) $setRow['id']]);
        } else {
            Database::insert('settings', ['setting_group' => 'integrations', 'setting_key' => 'eoffice_employees_last_sync', 'setting_value' => $now]);
        }

        $msg = "Sync E-Office selesai: {$inserted} baru, {$updated} diperbarui "
            . "(Staf: {$byType['pegawai']}, Pengurus: {$byType['pengurus']}, Dewan Kehormatan: {$byType['dewan_kehormatan']}, Relawan: {$byType['relawan']}).";
        AuditLogger::log('eoffice_employees_synced', 'employees', 'employees', null, $msg);

        return [
            'success' => true,
            'message' => $msg,
            'inserted' => $inserted,
            'updated' => $updated,
            'by_type' => $byType,
        ];
    }
}
