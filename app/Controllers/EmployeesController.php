<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AutomationService;
use App\Services\EofficeEmployeesSyncService;
use App\Services\ExportService;

final class EmployeesController
{
    public static function ensureGenderColumn(): void
    {
        try {
            $col = Database::fetch("SHOW COLUMNS FROM employees LIKE 'gender'");
            if (!$col) {
                Database::execute('ALTER TABLE employees ADD COLUMN gender VARCHAR(10) NULL AFTER name');
            }
            $grpCol = Database::fetch("SHOW COLUMNS FROM employees LIKE 'wa_group_jid'");
            if ($grpCol && stripos((string) ($grpCol['Type'] ?? ''), 'text') === false) {
                Database::execute('ALTER TABLE employees MODIFY COLUMN wa_group_jid TEXT NULL');
            }
        } catch (\Throwable) {
        }
    }

    public static function parseGroupJids(?string $raw): array
    {
        $raw = trim((string) ($raw ?? ''));
        if ($raw === '') {
            return [];
        }
        if (str_starts_with($raw, '[')) {
            $dec = json_decode($raw, true);
            if (is_array($dec)) {
                return array_values(array_unique(array_filter(array_map('trim', array_map('strval', $dec)))));
            }
        }
        $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $parts))));
    }

    public static function encodeGroupJids(array $jids): ?string
    {
        $clean = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $jids)))));
        return !empty($clean) ? implode(',', $clean) : null;
    }

    public function index(Request $request): void
    {
        self::ensureGenderColumn();
        $deptId = (int) $request->input('department_id', 0);
        $typeFilter = trim((string) $request->input('type', ''));
        $statusFilter = trim((string) $request->input('status', ''));
        $q = trim((string) $request->input('q', ''));

        $sql = 'SELECT e.*, d.name AS department_name FROM employees e LEFT JOIN departments d ON d.id = e.department_id WHERE e.deleted_at IS NULL';
        $params = [];
        if ($deptId > 0) {
            $sql .= ' AND e.department_id = ?';
            $params[] = $deptId;
        }
        if (in_array($typeFilter, ['pegawai', 'pengurus', 'dewan_kehormatan', 'relawan'], true)) {
            $sql .= ' AND e.person_type = ?';
            $params[] = $typeFilter;
        }
        if ($statusFilter === 'active') {
            $sql .= ' AND e.is_active = 1';
        } elseif ($statusFilter === 'inactive') {
            $sql .= ' AND e.is_active = 0';
        }
        if ($q !== '') {
            $sql .= ' AND (e.name LIKE ? OR e.nip LIKE ? OR e.position LIKE ? OR e.phone_wa LIKE ? OR e.unit_name LIKE ? OR e.bagian_name LIKE ? OR e.seksi_name LIKE ?)';
            $like = "%{$q}%";
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY e.is_active DESC, e.person_type DESC, e.name ASC';
        $employees = Database::fetchAll($sql, $params);

        $counts = [
            'pegawai_active' => (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND person_type = 'pegawai' AND is_active = 1"),
            'pengurus_active' => (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND person_type = 'pengurus' AND is_active = 1"),
            'dewan_kehormatan_active' => (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND person_type = 'dewan_kehormatan' AND is_active = 1"),
            'inactive' => (int) Database::fetchColumn('SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 0'),
        ];

        $todayBirthdays = Database::fetchAll(
            "SELECT e.*, d.name AS department_name,
                    (SELECT l.sent_at FROM employee_birthday_logs l WHERE l.employee_id = e.id AND l.birthday_year = YEAR(CURDATE()) LIMIT 1) AS greeted_at
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id
             WHERE e.deleted_at IS NULL AND e.birth_date IS NOT NULL
               AND MONTH(e.birth_date) = MONTH(CURDATE()) AND DAY(e.birth_date) = DAY(CURDATE())
             ORDER BY e.name ASC"
        );

        $monthBirthdays = Database::fetchAll(
            "SELECT e.id, e.name, e.person_type, e.position, e.birth_date, e.is_active, d.name AS department_name
             FROM employees e LEFT JOIN departments d ON d.id = e.department_id
             WHERE e.deleted_at IS NULL AND e.birth_date IS NOT NULL
               AND MONTH(e.birth_date) = MONTH(CURDATE())
             ORDER BY DAY(e.birth_date) ASC"
        );

        $departments = Database::fetchAll('SELECT id, code, name FROM departments WHERE deleted_at IS NULL AND is_active = 1 ORDER BY id ASC');
        $waSettings = Database::fetch('SELECT birthday_auto_enabled, birthday_group_jid, birthday_group_template, birthday_private_template FROM wa_bot_settings WHERE id = 1') ?: [];

        View::render('Administration/employees', [
            'pageTitle' => 'Data Pegawai, Pengurus & Otomasi Ulang Tahun',
            'activeMenu' => 'employees',
            'breadcrumbs' => [
                ['label' => 'Work Management', 'url' => url('/employees')],
                ['label' => 'Data Pegawai & Pengurus', 'url' => url('/employees')],
            ],
            'employees' => $employees,
            'counts' => $counts,
            'todayBirthdays' => $todayBirthdays,
            'monthBirthdays' => $monthBirthdays,
            'departments' => $departments,
            'waSettings' => $waSettings,
            'waGroups' => WhatsAppBotController::getKnownGroups(),
            'deptId' => $deptId,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'q' => $q,
        ]);
    }

    public function store(Request $request): void
    {
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            flash('error', 'Nama wajib diisi.');
            Response::redirect('/employees');
        }

        $rawType = (string) $request->input('person_type', 'pegawai');
        $personType = in_array($rawType, ['pegawai', 'pengurus', 'dewan_kehormatan', 'relawan'], true) ? $rawType : 'pegawai';
        $phone = self::normalizeWaPhone((string) $request->input('phone_wa', ''));
        $defaultPos = match ($personType) {
            'pengurus' => 'Pengurus',
            'dewan_kehormatan' => 'Dewan Kehormatan',
            'relawan' => 'Relawan / Posko',
            default => 'Staf / Pegawai',
        };

        self::ensureGenderColumn();
        $rawGender = strtoupper(trim((string) $request->input('gender', '')));
        $gender = in_array($rawGender, ['L', 'P'], true) ? $rawGender : null;
        $bidangVal = trim((string) ($request->input('bidang_name', '') ?: $request->input('bagian_name', '')));
        $id = Database::insert('employees', [
            'department_id' => $personType === 'pegawai' ? ((int) $request->input('department_id', 1) ?: null) : null,
            'person_type' => $personType,
            'unit_name' => $personType === 'pegawai' ? (trim((string) $request->input('unit_name', '')) ?: null) : null,
            'bagian_name' => $personType === 'pegawai'
                ? (trim((string) $request->input('bagian_name', '')) ?: null)
                : ($personType === 'pengurus' ? ($bidangVal ?: null) : null),
            'seksi_name' => $personType === 'pegawai' ? (trim((string) $request->input('seksi_name', '')) ?: null) : null,
            'nip' => trim((string) $request->input('nip', '')) ?: null,
            'name' => $name,
            'gender' => $gender,
            'position' => trim((string) $request->input('position', '')) ?: $defaultPos,
            'employment_status' => $personType === 'relawan' ? 'relawan' : (in_array($personType, ['pengurus', 'dewan_kehormatan'], true) ? 'pengurus' : (in_array($request->input('employment_status'), ['tetap', 'kontrak', 'relawan', 'pengurus', 'magang'], true) ? $request->input('employment_status') : 'tetap')),
            'phone_wa' => $phone,
            'wa_group_jid' => isset($request->body['wa_group_jids'])
                ? self::encodeGroupJids((array) $request->body['wa_group_jids'])
                : (trim((string) $request->input('wa_group_jid', '')) ?: null),
            'email' => trim((string) $request->input('email', '')) ?: null,
            'birth_date' => $request->input('birth_date') ?: null,
            'is_active' => isset($request->body['is_active']) ? 1 : 0,
            'created_by' => Auth::id(),
        ]);

        AuditLogger::log('employee_created', 'employees', 'employee', (string) $id, "Menambahkan {$personType}: {$name}");
        flash('success', ucfirst($personType) . " \"{$name}\" berhasil disimpan.");
        Response::redirect('/employees');
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $rawType = (string) $request->input('person_type', 'pegawai');
        $personType = in_array($rawType, ['pegawai', 'pengurus', 'dewan_kehormatan', 'relawan'], true) ? $rawType : 'pegawai';
        $phone = self::normalizeWaPhone((string) $request->input('phone_wa', ''));

        self::ensureGenderColumn();
        $rawGender = strtoupper(trim((string) $request->input('gender', '')));
        $gender = in_array($rawGender, ['L', 'P'], true) ? $rawGender : null;
        $bidangVal = trim((string) ($request->input('bidang_name', '') ?: $request->input('bagian_name', '')));
        Database::update('employees', [
            'department_id' => $personType === 'pegawai' ? ((int) $request->input('department_id', 1) ?: null) : null,
            'person_type' => $personType,
            'unit_name' => $personType === 'pegawai' ? (trim((string) $request->input('unit_name', '')) ?: null) : null,
            'bagian_name' => $personType === 'pegawai'
                ? (trim((string) $request->input('bagian_name', '')) ?: null)
                : ($personType === 'pengurus' ? ($bidangVal ?: null) : null),
            'seksi_name' => $personType === 'pegawai' ? (trim((string) $request->input('seksi_name', '')) ?: null) : null,
            'nip' => trim((string) $request->input('nip', '')) ?: null,
            'name' => trim((string) $request->input('name', '')),
            'gender' => $gender,
            'position' => trim((string) $request->input('position', '')) ?: null,
            'employment_status' => $personType === 'relawan' ? 'relawan' : (in_array($personType, ['pengurus', 'dewan_kehormatan'], true) ? 'pengurus' : (in_array($request->input('employment_status'), ['tetap', 'kontrak', 'relawan', 'pengurus', 'magang'], true) ? $request->input('employment_status') : 'tetap')),
            'phone_wa' => $phone,
            'wa_group_jid' => isset($request->body['wa_group_jids'])
                ? self::encodeGroupJids((array) $request->body['wa_group_jids'])
                : (trim((string) $request->input('wa_group_jid', '')) ?: null),
            'email' => trim((string) $request->input('email', '')) ?: null,
            'birth_date' => $request->input('birth_date') ?: null,
            'is_active' => isset($request->body['is_active']) ? 1 : 0,
        ], 'id = ?', [$id]);

        AuditLogger::log('employee_updated', 'employees', 'employee', (string) $id, "Memperbarui data #{$id}");
        flash('success', 'Data berhasil diperbarui.');
        Response::redirect('/employees');
    }

    public function updateGroups(Request $request): void
    {
        self::ensureGenderColumn();
        $id = (int) $request->param('id');
        $emp = Database::fetch('SELECT id, name FROM employees WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$emp) {
            Response::json(['success' => false, 'message' => 'Data pegawai/pengurus tidak ditemukan.'], 404);
        }
        $jids = is_array($request->body['group_jids'] ?? null) ? $request->body['group_jids'] : [];
        $encoded = self::encodeGroupJids($jids);
        Database::update('employees', ['wa_group_jid' => $encoded], 'id = ?', [$id]);
        AuditLogger::log('employee_groups_updated', 'employees', 'employee', (string) $id, "Update grup WA ultah {$emp['name']}: " . ($encoded ?: 'Hanya Japri'));
        Response::json([
            'success' => true,
            'groups' => self::parseGroupJids($encoded),
            'message' => 'Grup WA ultah ' . $emp['name'] . ' tersimpan.',
        ]);
    }

    public function toggleActive(Request $request): void
    {
        $id = (int) $request->param('id');
        $row = Database::fetch('SELECT id, name, is_active FROM employees WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row) {
            $next = $row['is_active'] ? 0 : 1;
            Database::update('employees', ['is_active' => $next], 'id = ?', [$id]);
            AuditLogger::log('employee_toggled', 'employees', 'employee', (string) $id, "{$row['name']} diubah menjadi " . ($next ? 'Aktif' : 'Nonaktif'));
            flash('success', "{$row['name']} sekarang berstatus: " . ($next ? 'AKTIF' : 'NONAKTIF (tidak ikut chatbot & ucapan ultah)'));
        }
        Response::redirect('/employees');
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('employees', ['deleted_at' => date('Y-m-d H:i:s'), 'is_active' => 0], 'id = ?', [$id]);
        AuditLogger::log('employee_deleted', 'employees', 'employee', (string) $id, "Menghapus data #{$id}");
        flash('success', 'Data berhasil dihapus.');
        Response::redirect('/employees');
    }

    /**
     * Import Pegawai & Pengurus from CSV file
     * Expected columns: Nama, Nomor WhatsApp, Tanggal Ulang Tahun (DD/MM/YYYY or YYYY-MM-DD), Nomor Grup WhatsApp, Kategori (pegawai/pengurus), Jabatan, Aktif (1/0)
     */
    public function importCsv(Request $request): void
    {
        if (empty($request->files['csv_file']['tmp_name'])) {
            flash('error', 'Pilih file CSV terlebih dahulu.');
            Response::redirect('/employees');
        }

        $handle = fopen($request->files['csv_file']['tmp_name'], 'r');
        if (!$handle) {
            flash('error', 'Gagal membaca file CSV.');
            Response::redirect('/employees');
        }

        $inserted = 0;
        $updated = 0;
        $lineNo = 0;

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $lineNo++;
            if ($lineNo === 1 && stripos((string) ($row[0] ?? ''), 'nama') !== false) {
                continue; // skip header
            }
            $name = trim((string) ($row[0] ?? ''));
            if ($name === '') {
                continue;
            }
            $phone = self::normalizeWaPhone((string) ($row[1] ?? ''));
            $dob = self::parseDate((string) ($row[2] ?? ''));
            $groupJid = trim((string) ($row[3] ?? '')) ?: null;
            $rawType = strtolower(trim((string) ($row[4] ?? '')));
            if (in_array($rawType, ['dewan_kehormatan', 'dewan kehormatan', 'dk'], true)) {
                $personType = 'dewan_kehormatan';
            } elseif ($rawType === 'relawan' || $rawType === 'posko') {
                $personType = 'relawan';
            } elseif ($rawType === 'pengurus' || $rawType === 'pegawai' || $rawType === 'staf') {
                $personType = $rawType === 'staf' ? 'pegawai' : $rawType;
            } else {
                $personType = ($groupJid === '62818296667-1633141696@g.us' || preg_match('/^(Bapak|Ibu)\s+/i', $name)) ? 'pengurus' : 'pegawai';
            }
            $defaultPos = match ($personType) {
                'pengurus' => 'Pengurus',
                'dewan_kehormatan' => 'Dewan Kehormatan',
                'relawan' => 'Relawan / Posko',
                default => 'Staf / Pegawai',
            };
            $position = trim((string) ($row[5] ?? '')) ?: $defaultPos;
            $isActive = isset($row[6]) && trim((string) $row[6]) !== '' ? ((int) trim((string) $row[6]) ? 1 : 0) : 1;
            $unitName = trim((string) ($row[7] ?? '')) ?: null;
            $bagianName = trim((string) ($row[8] ?? '')) ?: null;
            $seksiName = trim((string) ($row[9] ?? '')) ?: null;

            $existing = Database::fetch('SELECT id FROM employees WHERE name = ? AND deleted_at IS NULL LIMIT 1', [$name]);
            $payload = [
                'person_type' => $personType,
                'unit_name' => $unitName,
                'bagian_name' => $bagianName,
                'seksi_name' => $seksiName,
                'name' => $name,
                'position' => $position,
                'employment_status' => $personType === 'pengurus' ? 'pengurus' : 'tetap',
                'phone_wa' => $phone,
                'wa_group_jid' => $groupJid,
                'birth_date' => $dob,
                'is_active' => $isActive,
            ];

            if ($existing) {
                Database::update('employees', $payload, 'id = ?', [(int) $existing['id']]);
                $updated++;
            } else {
                $payload['department_id'] = 1;
                $payload['created_by'] = Auth::id();
                Database::insert('employees', $payload);
                $inserted++;
            }
        }
        fclose($handle);

        AuditLogger::log('employees_imported', 'employees', 'employee', null, "Import CSV: {$inserted} baru, {$updated} diperbarui");
        flash('success', "Import CSV selesai: {$inserted} data baru ditambahkan, {$updated} data diperbarui.");
        Response::redirect('/employees');
    }

    public function saveBirthdayConfig(Request $request): void
    {
        Database::update('wa_bot_settings', [
            'birthday_auto_enabled' => isset($request->body['birthday_auto_enabled']) ? 1 : 0,
            'birthday_group_jid' => trim((string) $request->input('birthday_group_jid', '')) ?: null,
            'birthday_group_template' => trim((string) $request->input('birthday_group_template', '')),
            'birthday_private_template' => trim((string) $request->input('birthday_private_template', '')),
            'updated_by' => Auth::id(),
        ], 'id = ?', [1]);

        AuditLogger::log('birthday_config_updated', 'employees', 'wa_bot_settings', '1', 'Memperbarui pengaturan ucapan ulang tahun WA');
        flash('success', 'Pengaturan ucapan ulang tahun WhatsApp (Grup & Japri) berhasil disimpan.');
        Response::redirect('/employees');
    }

    public function sendTodayBirthdays(Request $request): void
    {
        $force = !empty($request->body['force']);
        $res = self::dispatchBirthdayGreetings($force);
        flash($res['sent_count'] > 0 ? 'success' : 'error', $res['message']);
        Response::redirect('/employees');
    }

    public function exportCsv(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT e.name, e.phone_wa, DATE_FORMAT(e.birth_date, "%d/%m/%Y"), e.wa_group_jid, e.person_type, e.position, e.is_active, e.unit_name, e.bagian_name, e.seksi_name
             FROM employees e WHERE e.deleted_at IS NULL ORDER BY e.person_type DESC, e.name ASC'
        );
        ExportService::sendCsv(
            'data-pegawai-pengurus-' . date('Ymd') . '.csv',
            ['Nama', 'Nomor WhatsApp', 'Tanggal Ulang Tahun', 'Nomor Grup WhatsApp', 'Kategori', 'Jabatan', 'Aktif', 'Unit', 'Bagian', 'Seksi'],
            array_map('array_values', $rows)
        );
    }

    public function syncEoffice(Request $request): void
    {
        $res = EofficeEmployeesSyncService::sync();
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/employees');
    }

    public static function getBirthdaySendTime(): string
    {
        $t = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'birthday_send_time' LIMIT 1") ?: '07:00'));
        return preg_match('/^\d{2}:\d{2}$/', $t) ? $t : '07:00';
    }

    public static function dispatchBirthdayGreetings(bool $force = false): array
    {
        $wa = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1');
        if (!$wa || empty($wa['birthday_auto_enabled'])) {
            return ['sent_count' => 0, 'message' => 'Otomasi ucapan ulang tahun sedang nonaktif.'];
        }

        $sendTime = self::getBirthdaySendTime();
        if (!$force && date('H:i') < $sendTime) {
            return ['sent_count' => 0, 'message' => "Belum masuk jadwal ucapan ulang tahun ({$sendTime} WIB, sekarang " . date('H:i') . ' WIB).'];
        }

        $orgName = (string) (View::loadSettings()['organization_name'] ?? 'PMI Provinsi Jawa Tengah');
        $year = (int) date('Y');

        // Include BOTH Aktif and Nonaktif (exclude ONLY Keluar/Hapus where deleted_at IS NOT NULL)
        $celebrants = Database::fetchAll(
            "SELECT e.*, d.name AS department_name
             FROM employees e LEFT JOIN departments d ON d.id = e.department_id
             WHERE e.deleted_at IS NULL AND e.birth_date IS NOT NULL
               AND MONTH(e.birth_date) = MONTH(CURDATE()) AND DAY(e.birth_date) = DAY(CURDATE())"
        );

        if (empty($celebrants)) {
            return ['sent_count' => 0, 'message' => 'Tidak ada staf/pengurus yang berulang tahun hari ini (' . date('d/m') . ').'];
        }

        $sentCount = 0;
        $errors = [];
        foreach ($celebrants as $emp) {
            if (!$force) {
                $already = Database::fetch('SELECT id FROM employee_birthday_logs WHERE employee_id = ? AND birthday_year = ?', [(int) $emp['id'], $year]);
                if ($already) {
                    continue;
                }
            }

            $age = max(1, $year - (int) date('Y', strtotime((string) $emp['birth_date'])));
            $pType = (string) ($emp['person_type'] ?? 'pegawai');
            $bidangPengurus = trim((string) ($emp['bagian_name'] ?? ''));
            if ($pType === 'pengurus') {
                $jabatanLbl = trim((string) ($emp['position'] ?? '')) ?: 'Pengurus';
                $unitLbl = $bidangPengurus !== '' ? $bidangPengurus : 'Pengurus';
                $bagianLbl = $bidangPengurus !== '' ? $bidangPengurus : '-';
                $seksiLbl = '-';
            } elseif ($pType === 'dewan_kehormatan') {
                $jabatanLbl = trim((string) ($emp['position'] ?? '')) ?: 'Dewan Kehormatan';
                $unitLbl = 'Dewan Kehormatan';
                $bagianLbl = 'Dewan Kehormatan';
                $seksiLbl = '-';
            } elseif ($pType === 'relawan') {
                $jabatanLbl = trim((string) ($emp['position'] ?? '')) ?: 'Relawan Posko';
                $unitLbl = 'Relawan Posko';
                $bagianLbl = 'Posko';
                $seksiLbl = '-';
            } else {
                $jabatanLbl = trim((string) ($emp['position'] ?? '')) ?: 'Staf / Pegawai';
                $unitLbl = trim((string) ($emp['unit_name'] ?? '')) ?: ($emp['department_name'] ?: 'Markas');
                $bagianLbl = trim((string) ($emp['bagian_name'] ?? '')) ?: '-';
                $seksiLbl = trim((string) ($emp['seksi_name'] ?? '')) ?: '-';
            }

            $rawName = trim((string) ($emp['name'] ?? ''));
            $gCode = strtoupper(trim((string) ($emp['gender'] ?? '')));
            $sapaan = $gCode === 'L' ? 'Bapak' : ($gCode === 'P' ? 'Ibu' : '');
            $hasHonorific = (bool) preg_match('/^(bapak|bpk\.?|bp\.?|ibu)\s+/iu', $rawName);
            $namaDenganSapaan = ($sapaan !== '' && !$hasHonorific) ? ($sapaan . ' ' . $rawName) : $rawName;

            $vars = [
                '{nama}' => $namaDenganSapaan,
                '{sapaan}' => $sapaan,
                '{jabatan}' => $jabatanLbl,
                '{bidang}' => $pType === 'pengurus' ? ($bidangPengurus !== '' ? $bidangPengurus : '-') : $bagianLbl,
                '{unit}' => $unitLbl,
                '{bagian}' => $bagianLbl,
                '{seksi}' => $seksiLbl,
                '{organisasi}' => $orgName,
                '{usia}' => (string) $age,
            ];

            $groupMsg = strtr((string) ($wa['birthday_group_template'] ?: 'Selamat Ulang Tahun, {nama}!'), $vars);
            $privMsg = strtr((string) ($wa['birthday_private_template'] ?: 'Selamat Ulang Tahun, {nama}!'), $vars);

            $sentGroup = 0;
            $sentPrivate = 0;

            // 1. Send to ALL selected WA Groups for this person (or fallback to global birthday_group_jid)
            $targetGroups = self::parseGroupJids((string) ($emp['wa_group_jid'] ?? ''));
            if (empty($targetGroups) && !empty($wa['birthday_group_jid'])) {
                $targetGroups = self::parseGroupJids((string) $wa['birthday_group_jid']);
            }
            foreach ($targetGroups as $targetGroup) {
                $gRes = WhatsAppBotController::sendWagwStatic($wa, $targetGroup, $groupMsg);
                if ($gRes['success']) {
                    $sentGroup++;
                } else {
                    $errors[] = "Grup ({$emp['name']}): {$gRes['error']}";
                }
                Database::insert('wa_messages', [
                    'chat_type' => 'group',
                    'chat_jid' => $targetGroup,
                    'sender_name' => 'Auto Birthday Bot',
                    'incoming_text' => '[Auto Ucapan Ulang Tahun Grup: ' . $emp['name'] . ']',
                    'reply_text' => $groupMsg,
                    'model_used' => 'Birthday Automation',
                    'status' => $gRes['success'] ? 'outbound_manual' : 'error',
                    'reason' => $gRes['success'] ? 'Terkirim ke Grup' : ($gRes['error'] ?? 'Gagal'),
                ]);
            }

            // 2. Send Private Japri to Employee/Pengurus WA
            if (!empty($emp['phone_wa'])) {
                $pRes = WhatsAppBotController::sendWagwStatic($wa, (string) $emp['phone_wa'], $privMsg);
                if ($pRes['success']) {
                    $sentPrivate = 1;
                } else {
                    $errors[] = "Japri ({$emp['name']}): {$pRes['error']}";
                }
                Database::insert('wa_messages', [
                    'chat_type' => 'private',
                    'sender_phone' => $emp['phone_wa'],
                    'chat_jid' => $emp['phone_wa'],
                    'sender_name' => $emp['name'],
                    'incoming_text' => '[Auto Ucapan Ulang Tahun Japri]',
                    'reply_text' => $privMsg,
                    'model_used' => 'Birthday Automation',
                    'status' => $sentPrivate ? 'outbound_manual' : 'error',
                    'reason' => $sentPrivate ? 'Terkirim Japri' : ($pRes['error'] ?? 'Gagal'),
                ]);
            }

            if ($sentGroup || $sentPrivate) {
                Database::execute(
                    'INSERT INTO employee_birthday_logs (employee_id, birthday_year, sent_group, sent_private, notes)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE sent_group = VALUES(sent_group), sent_private = VALUES(sent_private), sent_at = NOW()',
                    [(int) $emp['id'], $year, $sentGroup, $sentPrivate, "Group:{$sentGroup}, Japri:{$sentPrivate}"]
                );
                AutomationService::trigger('employee.birthday', [
                    'employee_id' => (int) $emp['id'],
                    'person_type' => $emp['person_type'],
                    'name' => $emp['name'],
                    'age' => $age,
                    'sent_group' => (bool) $sentGroup,
                    'sent_private' => (bool) $sentPrivate,
                ]);
                $sentCount++;
            }
        }

        $msg = "Ucapan ulang tahun terkirim untuk {$sentCount} pegawai/pengurus aktif hari ini.";
        if (!empty($errors)) {
            $msg .= ' Kendala: ' . implode('; ', $errors);
        }
        return ['sent_count' => $sentCount, 'message' => $msg];
    }

    public static function normalizeWaPhone(string $raw): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', $raw) ?? '';
        if ($digits === '' || strlen($digits) < 8) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        return $digits;
    }

    public static function parseDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw)) {
            return $raw;
        }
        return null;
    }
}
