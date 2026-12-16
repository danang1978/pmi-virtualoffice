<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;

final class UddSyncService
{
    public const PORTAL_URL = 'https://udd.pmi-jateng.or.id/';

    public static function ensureTablesExist(): void
    {
        try {
            Database::fetchColumn('SELECT 1 FROM udd_units LIMIT 1');
        } catch (\Throwable) {
            $sql = @file_get_contents(BASE_PATH . '/database/migrations/005_udd_jateng.sql');
            if ($sql) {
                Database::connect()->exec($sql);
            }
        }
    }

    /**
     * Auto-sync if tables are empty or data is older than $maxAgeMinutes.
     */
    public static function ensureFreshData(int $maxAgeMinutes = 60): void
    {
        self::ensureTablesExist();
        $lastSync = Database::fetchColumn('SELECT MAX(synced_at) FROM udd_units');
        if (!$lastSync || (time() - strtotime((string) $lastSync)) > ($maxAgeMinutes * 60)) {
            self::syncFromPortal();
        }
    }

    /**
     * Fetch and synchronize Alamat UDD, Stok Darah, and Jadwal Mobile Unit from https://udd.pmi-jateng.or.id/
     */
    public static function syncFromPortal(): array
    {
        self::ensureTablesExist();

        $ch = curl_init(self::PORTAL_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PMIVirtualOfficeSync/1.0)',
        ]);
        $html = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($html) || $html === '' || $code >= 400) {
            return [
                'success' => false,
                'message' => 'Gagal mengakses ' . self::PORTAL_URL . ($err ? " ({$err})" : " (HTTP {$code})"),
                'units_synced' => 0,
                'stocks_synced' => 0,
                'mu_synced' => 0,
            ];
        }

        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        // 1. Parse Alamat UDD (#alamatudd)
        $unitsMap = [];
        $alamatRows = self::extractSectionTableRows($html, 'alamatudd');
        foreach ($alamatRows as $tds) {
            if (count($tds) < 4) {
                continue;
            }
            [$uddName, $address, $mapsUrl] = self::splitUddAndLinkCell($tds[1]);
            $uddName = self::cleanUddName($uddName);
            $key = self::normalizeKey($uddName);
            // Skip blank placeholder rows like "UDD" with empty address/phone
            if ($uddName === '' || $key === 'udd' || strlen($key) <= 4) {
                continue;
            }
            if ($mapsUrl !== null && preg_match('/\?q=,?$/', $mapsUrl)) {
                $mapsUrl = null;
            }
            $unitsMap[$key] = [
                'name' => $uddName,
                'normalized_key' => $key,
                'kab_kota' => self::extractKabKota($uddName),
                'address' => $address ?: null,
                'maps_url' => $mapsUrl,
                'phone' => self::cleanText($tds[2]) ?: null,
                'email' => self::cleanText($tds[3]) ?: null,
                'stock_a' => 0,
                'stock_b' => 0,
                'stock_ab' => 0,
                'stock_o' => 0,
                'stock_updated_at' => null,
            ];
        }

        // 2. Parse Stok Darah (#stok)
        $stocksSynced = 0;
        $stokRows = self::extractSectionTableRows($html, 'stok');
        foreach ($stokRows as $tds) {
            if (count($tds) < 7) {
                continue;
            }
            $uddName = self::cleanUddName(self::cleanText($tds[1]));
            $key = self::normalizeKey($uddName);
            if ($uddName === '' || $key === 'udd' || strlen($key) <= 4) {
                continue;
            }
            if (!isset($unitsMap[$key])) {
                $unitsMap[$key] = [
                    'name' => $uddName,
                    'normalized_key' => $key,
                    'kab_kota' => self::extractKabKota($uddName),
                    'address' => null,
                    'maps_url' => null,
                    'phone' => null,
                    'email' => null,
                ];
            }
            $unitsMap[$key]['stock_a'] = (int) preg_replace('/[^0-9]/', '', self::cleanText($tds[2]));
            $unitsMap[$key]['stock_b'] = (int) preg_replace('/[^0-9]/', '', self::cleanText($tds[3]));
            $unitsMap[$key]['stock_ab'] = (int) preg_replace('/[^0-9]/', '', self::cleanText($tds[4]));
            $unitsMap[$key]['stock_o'] = (int) preg_replace('/[^0-9]/', '', self::cleanText($tds[5]));
            $unitsMap[$key]['stock_updated_at'] = self::cleanText($tds[6]);
            $stocksSynced++;
        }

        // Upsert udd_units & clean up any stale/duplicate placeholder rows
        $unitsSynced = 0;
        $validKeys = array_keys($unitsMap);
        foreach ($unitsMap as $u) {
            $existing = Database::fetch('SELECT id FROM udd_units WHERE normalized_key = ? LIMIT 1', [$u['normalized_key']]);
            $payload = [
                'name' => $u['name'],
                'normalized_key' => $u['normalized_key'],
                'kab_kota' => $u['kab_kota'],
                'address' => $u['address'],
                'maps_url' => $u['maps_url'],
                'phone' => $u['phone'],
                'email' => $u['email'],
                'stock_a' => (int) ($u['stock_a'] ?? 0),
                'stock_b' => (int) ($u['stock_b'] ?? 0),
                'stock_ab' => (int) ($u['stock_ab'] ?? 0),
                'stock_o' => (int) ($u['stock_o'] ?? 0),
                'stock_updated_at' => $u['stock_updated_at'] ?? null,
                'synced_at' => $now,
            ];
            if ($existing) {
                Database::update('udd_units', $payload, 'id = ?', [(int) $existing['id']]);
            } else {
                Database::insert('udd_units', $payload);
            }
            $unitsSynced++;
        }
        if (!empty($validKeys)) {
            $placeholders = implode(',', array_fill(0, count($validKeys), '?'));
            Database::execute("DELETE FROM udd_units WHERE normalized_key NOT IN ({$placeholders})", $validKeys);
        }

        // 3. Parse Jadwal Mobile Unit (#jadwal)
        $muRows = self::extractSectionTableRows($html, 'jadwal');
        $muSynced = 0;
        if (!empty($muRows)) {
            Database::execute('DELETE FROM udd_mobile_units WHERE schedule_date = ?', [$today]);
            foreach ($muRows as $tds) {
                if (count($tds) < 6) {
                    continue;
                }
                [$uddName, $placeName, $mapsUrl] = self::splitUddAndLinkCell($tds[1]);
                if ($uddName === '' && $placeName === '') {
                    continue;
                }
                Database::insert('udd_mobile_units', [
                    'udd_name' => $uddName ?: 'UDD PMI Jawa Tengah',
                    'kab_kota' => self::extractKabKota($uddName),
                    'place_name' => $placeName ?: $uddName,
                    'address' => self::cleanText($tds[2]),
                    'maps_url' => $mapsUrl,
                    'start_time' => self::cleanText($tds[3]),
                    'end_time' => self::cleanText($tds[4]),
                    'audience' => self::cleanText($tds[5]) ?: 'Umum',
                    'schedule_date' => $today,
                    'synced_at' => $now,
                ]);
                $muSynced++;
            }
        }

        AuditLogger::log(
            'udd_synced',
            'information_center',
            'udd_units',
            null,
            "Sync UDD PMI Jateng: {$unitsSynced} UDD, {$stocksSynced} stok darah, {$muSynced} jadwal MU"
        );

        return [
            'success' => true,
            'message' => "Sinkronisasi berhasil: {$unitsSynced} UDD, {$stocksSynced} data stok darah, dan {$muSynced} jadwal Mobile Unit hari ini.",
            'units_synced' => $unitsSynced,
            'stocks_synced' => $stocksSynced,
            'mu_synced' => $muSynced,
            'synced_at' => $now,
        ];
    }

    public static function isUddQuery(string $text): bool
    {
        return (bool) preg_match(
            '/\b(stok\s+darah|persediaan\s+darah|kantong\s+darah|golongan\s+darah|golda|jadwal\s+mu|jadwal\s+mobile\s+unit|mobile\s+unit|jadwal\s+donor|donor\s+darah\s+hari\s+ini|alamat\s+udd|kontak\s+udd|telepon\s+udd|telp\s+udd|daftar\s+udd|data\s+udd|udd\s+se[\-\s]?jateng|udd\s+jateng|udd\s+pmi)\b/iu',
            $text
        );
    }

    public static function answerWhatsAppQuery(string $query): ?string
    {
        if (!self::isUddQuery($query)) {
            return null;
        }

        self::ensureFreshData(60);
        $low = mb_strtolower($query);
        $cityFilter = self::extractCityFilter($query);

        // A. Jadwal Mobile Unit / Donor Darah
        if (preg_match('/\b(jadwal\s+mu|mobile\s+unit|jadwal\s+donor|donor\s+darah|lokasi\s+donor)\b/iu', $low)) {
            $today = date('Y-m-d');
            $sql = 'SELECT * FROM udd_mobile_units WHERE schedule_date = ?';
            $params = [$today];
            if ($cityFilter !== '') {
                $sql .= ' AND (udd_name LIKE ? OR kab_kota LIKE ? OR place_name LIKE ? OR address LIKE ?)';
                $like = "%{$cityFilter}%";
                array_push($params, $like, $like, $like, $like);
            }
            $sql .= ' ORDER BY udd_name ASC, start_time ASC LIMIT 20';
            $rows = Database::fetchAll($sql, $params);

            // Fallback to latest available date if today hasn't synced yet
            if (empty($rows) && $cityFilter === '') {
                $latestDate = Database::fetchColumn('SELECT MAX(schedule_date) FROM udd_mobile_units');
                if ($latestDate) {
                    $rows = Database::fetchAll('SELECT * FROM udd_mobile_units WHERE schedule_date = ? ORDER BY udd_name ASC, start_time ASC LIMIT 20', [$latestDate]);
                }
            }

            if (empty($rows)) {
                $extra = $cityFilter !== '' ? " untuk wilayah *{$cityFilter}*" : '';
                return "🩸 *Jadwal Mobile Unit (Donor Darah) Hari Ini*{$extra}\n\nBelum ada jadwal Mobile Unit yang tercatat{$extra} hari ini.\nCek lengkap: " . self::PORTAL_URL;
            }

            $lines = [];
            foreach ($rows as $i => $r) {
                $jam = trim(($r['start_time'] ?: '') . ' - ' . ($r['end_time'] ?: ''), ' -');
                $lines[] = ($i + 1) . ". *{$r['place_name']}* ({$r['audience']})\n"
                    . "   🏥 {$r['udd_name']}\n"
                    . "   📍 {$r['address']}\n"
                    . "   🕒 {$jam}"
                    . ($r['maps_url'] ? "\n   🗺️ {$r['maps_url']}" : '');
            }
            $titleFilter = $cityFilter !== '' ? " — Wilayah {$cityFilter}" : ' Se-Jawa Tengah';
            return "🩸 *Jadwal Mobile Unit (Donor Darah){$titleFilter}*\n📅 " . date('d M Y') . " (" . count($rows) . " lokasi)\n\n"
                . implode("\n\n", $lines)
                . "\n\n_Sumber: " . self::PORTAL_URL . "_";
        }

        // B. Alamat / Kontak / Daftar UDD
        if (preg_match('/\b(alamat\s+udd|kontak\s+udd|telepon\s+udd|telp\s+udd|daftar\s+udd|lokasi\s+udd|email\s+udd)\b/iu', $low)) {
            $sql = 'SELECT * FROM udd_units WHERE 1=1';
            $params = [];
            if ($cityFilter !== '') {
                $sql .= ' AND (name LIKE ? OR kab_kota LIKE ? OR address LIKE ?)';
                $like = "%{$cityFilter}%";
                array_push($params, $like, $like, $like);
            }
            $sql .= ' ORDER BY name ASC LIMIT 40';
            $rows = Database::fetchAll($sql, $params);

            if (empty($rows)) {
                return "🏥 Data UDD PMI untuk wilayah *{$cityFilter}* tidak ditemukan.\nKetik *PMI alamat udd* untuk melihat daftar UDD se-Jawa Tengah.";
            }

            if ($cityFilter !== '' || count($rows) <= 8) {
                $lines = [];
                foreach ($rows as $i => $r) {
                    $lines[] = ($i + 1) . ". *{$r['name']}*\n"
                        . "   📍 " . ($r['address'] ?: '-') . "\n"
                        . "   📞 " . ($r['phone'] ?: '-') . ($r['email'] ? " | ✉️ {$r['email']}" : '')
                        . ($r['maps_url'] ? "\n   🗺️ {$r['maps_url']}" : '');
                }
                return "🏥 *Alamat & Kontak UDD PMI* (" . count($rows) . " UDD)\n\n" . implode("\n\n", $lines);
            }

            $lines = array_map(fn($r, $i) => ($i + 1) . ". *{$r['name']}* — {$r['address']} (Telp: {$r['phone']})", $rows, array_keys($rows));
            return "🏥 *Daftar Alamat UDD PMI Se-Jawa Tengah (" . count($rows) . " UDD):*\n\n"
                . implode("\n", $lines)
                . "\n\n_Untuk detail & peta satu kota, ketik: *PMI alamat udd Semarang* (atau nama kab/kota lain)._";
        }

        // C. Stok Darah (Default UDD query)
        $sql = 'SELECT * FROM udd_units WHERE 1=1';
        $params = [];
        if ($cityFilter !== '') {
            $sql .= ' AND (name LIKE ? OR kab_kota LIKE ?)';
            $like = "%{$cityFilter}%";
            array_push($params, $like, $like);
        }
        $sql .= ' ORDER BY (stock_a + stock_b + stock_ab + stock_o) DESC, name ASC LIMIT 40';
        $rows = Database::fetchAll($sql, $params);

        if (empty($rows)) {
            return "🩸 Data stok darah untuk wilayah *{$cityFilter}* tidak ditemukan.\nKetik *PMI stok darah* untuk melihat ringkasan stok se-Jawa Tengah.";
        }

        $lastSyncAt = Database::fetchColumn('SELECT MAX(synced_at) FROM udd_units');
        $syncLabel = $lastSyncAt ? date('d M Y, H:i', strtotime((string) $lastSyncAt)) . ' WIB' : date('d M Y, H:i') . ' WIB';

        if ($cityFilter !== '' || count($rows) <= 6) {
            $lines = [];
            foreach ($rows as $i => $r) {
                $tot = (int) $r['stock_a'] + (int) $r['stock_b'] + (int) $r['stock_ab'] + (int) $r['stock_o'];
                $lines[] = ($i + 1) . ". *{$r['name']}*\n"
                    . "   🅰️ A: *{$r['stock_a']}* | 🅱️ B: *{$r['stock_b']}* | 🆎 AB: *{$r['stock_ab']}* | 🅾️ O: *{$r['stock_o']}* (Total: *{$tot}*)\n"
                    . "   🕒 Update Portal UDD: " . ($r['stock_updated_at'] ?: '-')
                    . ($r['phone'] ? "\n   📞 {$r['phone']}" : '');
            }
            return "🩸 *Stok Darah UDD PMI* (" . count($rows) . " UDD)\n"
                . "📅 Tanggal: " . date('d M Y') . " | Sync: {$syncLabel}\n\n"
                . implode("\n\n", $lines)
                . "\n\n_Sumber: " . self::PORTAL_URL . "_";
        }

        // Summary of all 36 UDD in Jateng (35 Kab/Kota + 1 Provinsi)
        $sumA = 0; $sumB = 0; $sumAB = 0; $sumO = 0;
        foreach ($rows as $r) {
            $sumA += (int) $r['stock_a'];
            $sumB += (int) $r['stock_b'];
            $sumAB += (int) $r['stock_ab'];
            $sumO += (int) $r['stock_o'];
        }
        $sumAll = $sumA + $sumB + $sumAB + $sumO;
        $topLines = [];
        foreach (array_slice($rows, 0, 12) as $i => $r) {
            $upd = $r['stock_updated_at'] ? " _(Upd: {$r['stock_updated_at']})_" : '';
            $topLines[] = ($i + 1) . ". *{$r['kab_kota']}*: A:{$r['stock_a']} | B:{$r['stock_b']} | AB:{$r['stock_ab']} | O:{$r['stock_o']}{$upd}";
        }

        return "🩸 *Ringkasan Stok Darah UDD PMI Se-Jawa Tengah (" . count($rows) . " UDD)*\n"
            . "📅 Tanggal: " . date('d M Y') . " | Sync: {$syncLabel}\n\n"
            . "*Total Se-Jateng:* *{$sumAll} kantong*\n"
            . "• Gol. A: *{$sumA}* | Gol. B: *{$sumB}* | Gol. AB: *{$sumAB}* | Gol. O: *{$sumO}*\n\n"
            . "*12 UDD dengan Stok Terbanyak:*\n"
            . implode("\n", $topLines)
            . "\n\n_Untuk cek detail kota tertentu, ketik: *PMI stok darah Semarang* / *PMI stok darah Banyumas* / *PMI stok darah Kudus*._";
    }

    /**
     * Extract rows from the first <tbody> inside a section id="jadwal|stok|alamatudd".
     */
    private static function extractSectionTableRows(string $html, string $sectionId): array
    {
        if (!preg_match('/id=["\']' . preg_quote($sectionId, '/') . '["\'](.*?)<tbody[^>]*>(.*?)<\/tbody>/is', $html, $m)) {
            return [];
        }
        $tbody = $m[2];
        if (!preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $tbody, $trMatches)) {
            return [];
        }
        $rows = [];
        foreach ($trMatches[1] as $trHtml) {
            if (preg_match_all('/<td[^>]*>(.*?)<\/td>/is', $trHtml, $tdMatches)) {
                $rows[] = $tdMatches[1];
            }
        }
        return $rows;
    }

    /**
     * Split cell format: "UDD PMI Kota Semarang</p><a href="https://maps.google.com/...">Jl ...</a>"
     */
    private static function splitUddAndLinkCell(string $cellHtml): array
    {
        $mapsUrl = null;
        $linkText = '';
        if (preg_match('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $cellHtml, $am)) {
            $mapsUrl = html_entity_decode(trim($am[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $linkText = self::cleanText($am[2]);
            $before = substr($cellHtml, 0, (int) strpos($cellHtml, $am[0]));
            $uddName = self::cleanText($before);
        } else {
            $uddName = self::cleanText($cellHtml);
        }
        return [$uddName, $linkText, $mapsUrl];
    }

    private static function cleanText(string $html): string
    {
        $txt = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $txt));
    }

    private static function cleanUddName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        // Fix portal typo: "UDD UDD PMI Kota Magelang" -> "UDD PMI Kota Magelang"
        $name = preg_replace('/^(UDD\s+){2,}/i', 'UDD ', $name) ?? $name;
        return trim($name);
    }

    private static function normalizeKey(string $name): string
    {
        $k = mb_strtolower(self::cleanUddName($name));
        $k = preg_replace('/[^a-z0-9]+/u', '_', $k) ?? $k;
        return trim($k, '_');
    }

    private static function extractKabKota(string $uddName): string
    {
        $clean = preg_replace('/^UDD\s+PMI\s+/i', '', trim($uddName)) ?? trim($uddName);
        return ucwords(mb_strtolower($clean));
    }

    private static function extractCityFilter(string $query): string
    {
        $q = trim($query);
        // Strip command keywords to isolate city/kabupaten name if present
        $q = preg_replace(
            '/\b(stok\s+darah|persediaan\s+darah|kantong\s+darah|golongan\s+darah|golda\s*[abo]{1,2}|jadwal\s+mu|jadwal\s+mobile\s+unit|mobile\s+unit|jadwal\s+donor(\s+darah)?|donor\s+darah|alamat\s+udd|kontak\s+udd|telepon\s+udd|telp\s+udd|daftar\s+udd|data\s+udd|udd\s+pmi|udd|pmi|se[\-\s]?jateng|jawa\s+tengah|jateng|hari\s+ini|terbaru|terkini|sekarang|di|kota|kabupaten|kab\.?|tolong|cek|lihat|info|informasi)\b/iu',
            ' ',
            $q
        ) ?? $q;
        $q = trim((string) preg_replace('/\s+/u', ' ', $q), " \t\n\r\0\x0B?!.,:-");
        return mb_strlen($q) >= 3 ? $q : '';
    }
}
