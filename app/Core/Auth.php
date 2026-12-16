<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $cachedUser = null;
    private static ?array $cachedRoles = null;
    private static ?array $cachedPermissions = null;

    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        Session::start();
        $userId = Session::get('auth_user_id');

        // Fallback to Bearer Token for API requests
        if (!$userId) {
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
            if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
                $token = trim($m[1]);
                if ($token !== '') {
                    $user = Database::fetch(
                        'SELECT u.*, up.theme_preference, up.nip_pmi, up.dashboard_widgets, up.notification_prefs
                         FROM users u
                         LEFT JOIN user_profiles up ON up.user_id = u.id
                         WHERE u.api_token = ? AND u.is_active = 1 AND u.deleted_at IS NULL',
                        [$token]
                    );
                    if ($user) {
                        self::$cachedUser = $user;
                        return $user;
                    }
                }
            }
            return null;
        }

        $user = Database::fetch(
            'SELECT u.*, up.theme_preference, up.nip_pmi, up.dashboard_widgets, up.notification_prefs
             FROM users u
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE u.id = ? AND u.is_active = 1 AND u.deleted_at IS NULL',
            [(int) $userId]
        );

        if (!$user) {
            Session::forget('auth_user_id');
            return null;
        }

        self::$cachedUser = $user;
        return $user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function attempt(string $identifier, string $password): bool
    {
        $user = Database::fetch(
            'SELECT * FROM users WHERE (email = ? OR username = ?) AND is_active = 1 AND deleted_at IS NULL LIMIT 1',
            [$identifier, $identifier]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            AuditLogger::log('login_failed', 'auth', 'user', null, "Percobaan login gagal untuk: {$identifier}");
            return false;
        }

        Session::start();
        session_regenerate_id(true);
        Session::set('auth_user_id', (int) $user['id']);
        self::resetCache();

        Database::update('users', [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => client_ip(),
        ], 'id = ?', [(int) $user['id']]);

        AuditLogger::log('login_success', 'auth', 'user', (string) $user['id'], "User {$user['name']} berhasil login");
        return true;
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user) {
            AuditLogger::log('logout', 'auth', 'user', (string) $user['id'], "User {$user['name']} logout");
        }
        self::resetCache();
        Session::destroy();
    }

    public static function roles(): array
    {
        if (self::$cachedRoles !== null) {
            return self::$cachedRoles;
        }
        $userId = self::id();
        if (!$userId) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT r.id, r.slug, r.name FROM roles r
             INNER JOIN user_roles ur ON ur.role_id = r.id
             WHERE ur.user_id = ?',
            [$userId]
        );
        self::$cachedRoles = $rows;
        return $rows;
    }

    public static function roleSlugs(): array
    {
        return array_column(self::roles(), 'slug');
    }

    public static function hasRole(string $slug): bool
    {
        return in_array($slug, self::roleSlugs(), true);
    }

    public static function permissions(): array
    {
        if (self::$cachedPermissions !== null) {
            return self::$cachedPermissions;
        }
        $userId = self::id();
        if (!$userId) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT DISTINCT p.slug FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             INNER JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = ?',
            [$userId]
        );
        self::$cachedPermissions = array_column($rows, 'slug');
        return self::$cachedPermissions;
    }

    public static function can(string $permission): bool
    {
        if (!self::check()) {
            return false;
        }
        if (self::hasRole('administrator')) {
            return true;
        }
        return in_array($permission, self::permissions(), true);
    }

    public static function resetCache(): void
    {
        self::$cachedUser = null;
        self::$cachedRoles = null;
        self::$cachedPermissions = null;
    }
}
