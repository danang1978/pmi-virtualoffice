<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\UddSyncService;

final class UddController
{
    public function index(Request $request): void
    {
        UddSyncService::ensureTablesExist();

        // Auto-sync on first visit if empty
        $countUnits = (int) Database::fetchColumn('SELECT COUNT(*) FROM udd_units');
        if ($countUnits === 0) {
            UddSyncService::syncFromPortal();
        }

        $q = trim((string) $request->input('q', ''));
        $sqlUnits = 'SELECT * FROM udd_units WHERE 1=1';
        $paramsUnits = [];
        if ($q !== '') {
            $sqlUnits .= ' AND (name LIKE ? OR kab_kota LIKE ? OR address LIKE ? OR phone LIKE ?)';
            $like = "%{$q}%";
            array_push($paramsUnits, $like, $like, $like, $like);
        }
        $sqlUnits .= ' ORDER BY name ASC';
        $units = Database::fetchAll($sqlUnits, $paramsUnits);

        $latestDate = Database::fetchColumn('SELECT MAX(schedule_date) FROM udd_mobile_units') ?: date('Y-m-d');
        $sqlMu = 'SELECT * FROM udd_mobile_units WHERE schedule_date = ?';
        $paramsMu = [$latestDate];
        if ($q !== '') {
            $sqlMu .= ' AND (udd_name LIKE ? OR kab_kota LIKE ? OR place_name LIKE ? OR address LIKE ?)';
            $like = "%{$q}%";
            array_push($paramsMu, $like, $like, $like, $like);
        }
        $sqlMu .= ' ORDER BY udd_name ASC, start_time ASC';
        $mobileUnits = Database::fetchAll($sqlMu, $paramsMu);

        $totals = Database::fetch(
            'SELECT COUNT(*) AS total_udd, COALESCE(SUM(stock_a),0) AS sum_a, COALESCE(SUM(stock_b),0) AS sum_b, COALESCE(SUM(stock_ab),0) AS sum_ab, COALESCE(SUM(stock_o),0) AS sum_o, MAX(synced_at) AS last_sync FROM udd_units'
        ) ?: ['total_udd' => 0, 'sum_a' => 0, 'sum_b' => 0, 'sum_ab' => 0, 'sum_o' => 0, 'last_sync' => null];

        View::render('InformationCenter/udd_jateng', [
            'pageTitle' => 'UDD PMI Se-Jawa Tengah — Stok Darah, Mobile Unit & Alamat',
            'activeMenu' => 'udd-jateng',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Data UDD Se-Jateng', 'url' => url('/udd-jateng')],
            ],
            'units' => $units,
            'mobileUnits' => $mobileUnits,
            'muDate' => $latestDate,
            'totals' => $totals,
            'q' => $q,
            'portalUrl' => UddSyncService::PORTAL_URL,
        ]);
    }

    public function sync(Request $request): void
    {
        $res = UddSyncService::syncFromPortal();
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/udd-jateng');
    }

    public function apiIndex(Request $request): void
    {
        UddSyncService::ensureFreshData(60);
        $q = trim((string) $request->input('q', ''));
        $sql = 'SELECT * FROM udd_units WHERE 1=1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (name LIKE ? OR kab_kota LIKE ?)';
            $like = "%{$q}%";
            array_push($params, $like, $like);
        }
        $units = Database::fetchAll($sql . ' ORDER BY name ASC', $params);
        $latestDate = Database::fetchColumn('SELECT MAX(schedule_date) FROM udd_mobile_units') ?: date('Y-m-d');
        $mobileUnits = Database::fetchAll('SELECT * FROM udd_mobile_units WHERE schedule_date = ? ORDER BY udd_name ASC, start_time ASC', [$latestDate]);

        Response::json([
            'success' => true,
            'source' => UddSyncService::PORTAL_URL,
            'schedule_date' => $latestDate,
            'units_count' => count($units),
            'mobile_units_count' => count($mobileUnits),
            'units' => $units,
            'mobile_units' => $mobileUnits,
        ]);
    }
}
