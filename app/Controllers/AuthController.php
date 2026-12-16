<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class AuthController
{
    public function showLogin(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/');
        }
        View::render('System/login', [], null);
    }

    public function login(Request $request): void
    {
        $identifier = trim((string) $request->input('identifier', ''));
        $password = (string) $request->input('password', '');

        $rateKey = 'login:' . client_ip();
        if (!RateLimiter::check($rateKey, 10, 300)) {
            flash('error', 'Terlalu banyak percobaan login gagal. Silakan tunggu 5 menit.');
            Response::redirect('/login');
        }

        if ($identifier === '' || $password === '') {
            flash('error', 'Email/username dan kata sandi wajib diisi.');
            Response::redirect('/login');
        }

        if (Auth::attempt($identifier, $password)) {
            RateLimiter::clear($rateKey);
            Response::redirect('/');
        }

        flash('error', 'Kredensial tidak valid atau akun Anda sedang dinonaktifkan.');
        Response::redirect('/login');
    }

    public function logout(Request $request): void
    {
        Auth::logout();
        flash('success', 'Anda telah keluar dari PMI HUMAS AI OFFICE.');
        Response::redirect('/login');
    }

    public function updateTheme(Request $request): void
    {
        $theme = $request->input('theme') === 'dark' ? 'dark' : 'light';
        $userId = Auth::id();
        $exists = Database::fetch('SELECT id FROM user_profiles WHERE user_id = ?', [$userId]);
        if ($exists) {
            Database::update('user_profiles', ['theme_preference' => $theme], 'user_id = ?', [$userId]);
        } else {
            Database::insert('user_profiles', ['user_id' => $userId, 'theme_preference' => $theme]);
        }
        Response::json(['success' => true, 'theme' => $theme]);
    }
}
