<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(?array $config = null): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $cfg = $config ?? require BASE_PATH . '/config/database.php';
        $charset = $cfg['charset'] ?? 'utf8mb4';
        $dbName = $cfg['database'] ?? 'pmi_humas_ai_office';

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $dsns = [];
        if (!empty($cfg['socket']) && file_exists($cfg['socket'])) {
            $dsns[] = "mysql:unix_socket={$cfg['socket']};dbname={$dbName};charset={$charset}";
        }
        $dsns[] = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$dbName};charset={$charset}";

        $lastError = null;
        foreach ($dsns as $dsn) {
            try {
                self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
                self::$pdo->exec("SET time_zone = '+07:00'");
                return self::$pdo;
            } catch (PDOException $e) {
                $lastError = $e;
            }
        }

        throw new PDOException('Database connection failed: ' . ($lastError?->getMessage() ?? 'Unknown error'));
    }

    public static function setPdo(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchColumn(string $sql, array $params = [], int $col = 0): mixed
    {
        return self::query($sql, $params)->fetchColumn($col);
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colSql = implode(', ', array_map(fn($c) => "`{$c}`", $cols));
        $sql = "INSERT INTO `{$table}` ({$colSql}) VALUES ({$placeholders})";
        self::query($sql, array_values($data));
        return (int) self::connect()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $sets = implode(', ', array_map(fn($c) => "`{$c}` = ?", array_keys($data)));
        $sql = "UPDATE `{$table}` SET {$sets} WHERE {$where}";
        return self::execute($sql, array_merge(array_values($data), $whereParams));
    }

    public static function beginTransaction(): void
    {
        self::connect()->beginTransaction();
    }

    public static function commit(): void
    {
        self::connect()->commit();
    }

    public static function rollBack(): void
    {
        if (self::connect()->inTransaction()) {
            self::connect()->rollBack();
        }
    }
}
