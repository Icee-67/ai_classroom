<?php
require_once __DIR__ . '/app.php';

// ออกจากระบบเฉพาะเมื่อกดปุ่มจากแบบฟอร์ม (POST + CSRF) เท่านั้น
if (
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && hash_equals($_SESSION['csrf'], post('csrf'))
) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }

    session_destroy();
    header('Location: login.php');
    exit;
}

header('Location: dashboard.php');
exit;