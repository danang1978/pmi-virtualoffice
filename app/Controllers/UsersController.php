<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Core\View;

final class UsersController
{
    public function index(Request $request): void
    {
        $users = Database::fetchAll(
            'SELECT u.*, d.name AS department_name, GROUP_CONCAT(r.name SEPARATOR ", ") AS role_names, GROUP_CONCAT(r.id) AS role_ids
             FROM users u
             LEFT JOIN departments d ON d.id = u.department_id
             LEFT JOIN user_roles ur ON ur.user_id = u.id
             LEFT JOIN roles r ON r.id = ur.role_id
             WHERE u.deleted_at IS NULL
             GROUP BY u.id
             ORDER BY u.id ASC'
        );
        $roles = Database::fetchAll('SELECT * FROM roles ORDER BY id ASC');
        $departments = Database::fetchAll('SELECT * FROM departments WHERE deleted_at IS NULL AND is_active = 1 ORDER BY id ASC');
        $permissions = Database::fetchAll('SELECT * FROM permissions ORDER BY module, slug');

        // Map role permissions for matrix display
        $rpRows = Database::fetchAll('SELECT role_id, permission_id FROM role_permissions');
        $rolePermMap = [];
        foreach ($rpRows as $rp) {
            $rolePermMap[(int) $rp['role_id']][] = (int) $rp['permission_id'];
        }

        View::render('System/users', [
            'pageTitle' => 'Manajemen Pengguna & Hak Akses',
            'activeMenu' => 'system-users',
            'breadcrumbs' => [
                ['label' => 'System', 'url' => url('/system/users')],
                ['label' => 'Users & Roles', 'url' => url('/system/users')],
            ],
            'users' => $users,
            'roles' => $roles,
            'departments' => $departments,
            'permissions' => $permissions,
            'rolePermMap' => $rolePermMap,
        ]);
    }

    public function store(Request $request): void
    {
        $data = $request->body;
        $errors = Validator::validate($data, [
            'name' => 'required|min:3|max:150',
            'email' => 'required|email',
            'username' => 'required|min:3|max:80',
            'password' => 'required|min:8',
            'role_id' => 'required',
        ]);

        if (!empty($errors)) {
            flash('error', implode(' ', array_merge(...array_values($errors))));
            Response::redirect('/system/users');
        }

        $exists = Database::fetch('SELECT id FROM users WHERE email = ? OR username = ?', [$data['email'], $data['username']]);
        if ($exists) {
            flash('error', 'Email atau username sudah terdaftar.');
            Response::redirect('/system/users');
        }

        $userId = Database::insert('users', [
            'department_id' => (int) ($data['department_id'] ?? 1) ?: 1,
            'name' => trim((string) $data['name']),
            'email' => strtolower(trim((string) $data['email'])),
            'username' => strtolower(trim((string) $data['username'])),
            'password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT, ['cost' => 12]),
            'job_title' => trim((string) ($data['job_title'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'telegram_chat_id' => trim((string) ($data['telegram_chat_id'] ?? '')),
            'api_token' => bin2hex(random_bytes(24)),
            'is_active' => 1,
        ]);

        Database::insert('user_profiles', ['user_id' => $userId, 'theme_preference' => 'light']);
        Database::insert('user_roles', ['user_id' => $userId, 'role_id' => (int) $data['role_id']]);

        AuditLogger::log('user_created', 'users', 'user', (string) $userId, "Menambahkan pengguna baru: {$data['name']}");
        flash('success', 'Pengguna berhasil ditambahkan.');
        Response::redirect('/system/users');
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $user = Database::fetch('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$user) {
            flash('error', 'Pengguna tidak ditemukan.');
            Response::redirect('/system/users');
        }

        $data = $request->body;
        $update = [
            'department_id' => (int) ($data['department_id'] ?? $user['department_id']) ?: 1,
            'name' => trim((string) ($data['name'] ?? $user['name'])),
            'job_title' => trim((string) ($data['job_title'] ?? $user['job_title'])),
            'phone' => trim((string) ($data['phone'] ?? $user['phone'])),
            'telegram_chat_id' => trim((string) ($data['telegram_chat_id'] ?? $user['telegram_chat_id'])),
            'is_active' => isset($data['is_active']) ? (int) $data['is_active'] : (int) $user['is_active'],
        ];

        if (!empty($data['password']) && strlen((string) $data['password']) >= 8) {
            $update['password_hash'] = password_hash((string) $data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        }

        Database::update('users', $update, 'id = ?', [$id]);

        if (!empty($data['role_id'])) {
            Database::execute('DELETE FROM user_roles WHERE user_id = ?', [$id]);
            Database::insert('user_roles', ['user_id' => $id, 'role_id' => (int) $data['role_id']]);
        }

        AuditLogger::log('user_updated', 'users', 'user', (string) $id, "Memperbarui akun pengguna: {$update['name']}");
        flash('success', 'Data pengguna berhasil diperbarui.');
        Response::redirect('/system/users');
    }

    public function toggleStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        if ($id === Auth::id()) {
            flash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            Response::redirect('/system/users');
        }
        $user = Database::fetch('SELECT id, name, is_active FROM users WHERE id = ?', [$id]);
        if ($user) {
            $next = $user['is_active'] ? 0 : 1;
            Database::update('users', ['is_active' => $next], 'id = ?', [$id]);
            AuditLogger::log('user_status_toggled', 'users', 'user', (string) $id, "Status {$user['name']} diubah menjadi " . ($next ? 'Aktif' : 'Nonaktif'));
            flash('success', 'Status pengguna berhasil diubah.');
        }
        Response::redirect('/system/users');
    }

    public function updateRolePermissions(Request $request): void
    {
        $roleId = (int) $request->param('id');
        $permIds = $request->body['permissions'] ?? [];
        if (!is_array($permIds)) {
            $permIds = [];
        }

        Database::execute('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
        foreach ($permIds as $pid) {
            Database::execute('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId, (int) $pid]);
        }

        AuditLogger::log('role_permissions_updated', 'rbac', 'role', (string) $roleId, 'Memperbarui matriks hak akses role #' . $roleId);
        flash('success', 'Hak akses role berhasil diperbarui.');
        Response::redirect('/system/users#roles-tab');
    }
}
