<?php
declare(strict_types=1);

/**
 * Cron Job: Scheduled Public RSS Media Monitoring Fetch (Run every 2 hours via aaPanel Cron)
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;
use App\Services\RSSMonitorService;

$sources = Database::fetchAll("SELECT * FROM media_monitoring_sources WHERE is_active = 1 AND source_type = 'rss'");
$total = 0;
foreach ($sources as $s) {
    $res = RSSMonitorService::fetchSource($s);
    $total += (int) $res['inserted'];
}

echo "[" . date('Y-m-d H:i:s') . "] Fetched {$total} new monitoring items from " . count($sources) . " RSS sources.\n";
