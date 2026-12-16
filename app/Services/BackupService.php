<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;

final class BackupService
{
    public static function createSqlBackup(): array
    {
        $pdo = Database::connect();
        $dir = BASE_PATH . '/storage/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = 'pmi_humas_backup_' . date('Ymd_His') . '.sql';
        $fullPath = $dir . '/' . $filename;

        $sql = "-- PMI HUMAS AI OFFICE Database Backup\n";
        $sql .= "-- Generated at: " . date('Y-m-d H:i:s') . "\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $createRow = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_ASSOC);
            $createSql = $createRow['Create Table'] ?? '';
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n{$createSql};\n\n";

            $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cols = implode('`, `', array_keys($row));
                $vals = implode(', ', array_map(
                    fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v),
                    array_values($row)
                ));
                $sql .= "INSERT INTO `{$table}` (`{$cols}`) VALUES ({$vals});\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        file_put_contents($fullPath, $sql);
        AuditLogger::log('database_backup', 'system', 'backup', $filename, "Backup database dibuat: {$filename}");

        return [
            'filename' => $filename,
            'path' => $fullPath,
            'size' => filesize($fullPath),
        ];
    }

    public static function listBackups(): array
    {
        $dir = BASE_PATH . '/storage/backups';
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir . '/*.sql') ?: [];
        rsort($files);
        $list = [];
        foreach ($files as $f) {
            $list[] = [
                'filename' => basename($f),
                'size' => filesize($f),
                'created_at' => date('Y-m-d H:i:s', (int) filemtime($f)),
            ];
        }
        return $list;
    }
}
