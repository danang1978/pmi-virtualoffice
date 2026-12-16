<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\ExportService;

final class AuditController
{
    public function index(Request $request): void
    {
        $modules = Database::fetchAll('SELECT DISTINCT module FROM audit_logs ORDER BY module ASC');
        $systemLogs = Database::fetchAll('SELECT * FROM system_logs ORDER BY created_at DESC LIMIT 50');

        View::render('System/audit', [
            'pageTitle' => 'Audit Log & Keamanan Sistem',
            'activeMenu' => 'system-audit',
            'breadcrumbs' => [
                ['label' => 'System', 'url' => url('/system/audit')],
                ['label' => 'Audit Log', 'url' => url('/system/audit')],
            ],
            'modules' => array_column($modules, 'module'),
            'systemLogs' => $systemLogs,
        ]);
    }

    /**
     * DataTables Server-side Processing Endpoint
     */
    public function datatable(Request $request): void
    {
        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = min(100, max(10, (int) $request->input('length', 25)));
        $search = trim((string) ($request->query['search']['value'] ?? ''));
        $module = trim((string) $request->input('module', ''));

        $where = ['1=1'];
        $params = [];
        if ($module !== '') {
            $where[] = 'module = ?';
            $params[] = $module;
        }
        if ($search !== '') {
            $where[] = '(user_name LIKE ? OR action LIKE ? OR module LIKE ? OR description LIKE ? OR ip_address LIKE ?)';
            $like = "%{$search}%";
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::fetchColumn('SELECT COUNT(*) FROM audit_logs');
        $filtered = (int) Database::fetchColumn("SELECT COUNT(*) FROM audit_logs WHERE {$whereSql}", $params);

        $rows = Database::fetchAll(
            "SELECT id, created_at, user_name, module, action, entity_type, entity_id, description, ip_address
             FROM audit_logs WHERE {$whereSql}
             ORDER BY id DESC LIMIT {$length} OFFSET {$start}",
            $params
        );

        Response::json([
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $rows,
        ]);
    }

    public function exportCsv(Request $request): void
    {
        $rows = Database::fetchAll('SELECT created_at, user_name, module, action, entity_type, entity_id, description, ip_address FROM audit_logs ORDER BY id DESC LIMIT 2000');
        ExportService::sendCsv(
            'audit-log-pmi-' . date('Ymd') . '.csv',
            ['Waktu', 'Pengguna', 'Modul', 'Aksi', 'Entitas', 'ID', 'Keterangan', 'IP Address'],
            array_map('array_values', $rows)
        );
    }
}
