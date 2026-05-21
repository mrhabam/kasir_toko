<?php
/**
 * MIDDLEWARE KEAMANAN
 */

// ===== 1. SETTING SESSION AMAN =====
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Strict');
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', '1');
}

// ===== 2. CEGAH CLICKJACKING =====
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ===== 3. HAPUS CACHE SENSITIF =====
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// ===== 4. RATE LIMITING LOGIN =====
function cek_rate_limit_login() {
    $max_attempt = 5;
    $lockout = 300; // 5 menit

    if (!isset($_SESSION['login_attempts'])) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['login_lockout'] = 0;
    }

    if ($_SESSION['login_lockout'] > 0) {
        if (time() - $_SESSION['login_lockout'] < $lockout) {
            $sisa = $lockout - (time() - $_SESSION['login_lockout']);
            return 'Terlalu banyak percobaan. Coba lagi dalam ' . ceil($sisa / 60) . ' menit.';
        }
        $_SESSION['login_attempts'] = 0;
        $_SESSION['login_lockout'] = 0;
    }

    return true;
}

function login_attempt_gagal() {
    $_SESSION['login_attempts']++;
    if ($_SESSION['login_attempts'] >= 5) {
        $_SESSION['login_lockout'] = time();
    }
}

function login_attempt_berhasil() {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_lockout'] = 0;
}

// ===== 5. CSRF TOKEN =====
function generate_csrf() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function cek_csrf($token) {
    if (empty($_SESSION['csrf_token']) || $token !== $_SESSION['csrf_token']) {
        return false;
    }
    return true;
}

function csrf_input() {
    return '<input type="hidden" name="csrf_token" value="' . generate_csrf() . '">';
}

// ===== 6. SANITASI INPUT =====
function clean_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}