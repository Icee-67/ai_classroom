<?php
// ใช้เวลาประเทศไทยทั้งระบบ (PHP และ MySQL)
date_default_timezone_set('Asia/Bangkok');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('Cache-Control: no-store, private');

define('ROLE_ADMIN', 'แอดมิน');
define('ROLE_TEACHER', 'ครู');
define('ROLE_STUDENT', 'นักเรียน');

if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function post($key) {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? $_POST[$key]
        : '';
}

function csrf_field() {
    echo '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function check_post() {
    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !hash_equals($_SESSION['csrf'], post('csrf'))
    ) {
        http_response_code(403);
        notice(
            'แบบฟอร์มหมดอายุหรือไม่ถูกต้อง',
            'กรุณากลับไปเปิดหน้าเดิมแล้วลองใหม่อีกครั้ง',
            'login.php'
        );
    }
}

function db() {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli('localhost', 'root', '', 'e_learning_db');
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '+07:00'");
        return $conn;
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        http_response_code(503);
        notice(
            'เชื่อมต่อฐานข้อมูลไม่ได้',
            'กรุณาตรวจสอบการเปิด MySQL ใน XAMPP และการนำเข้าไฟล์ฐานข้อมูล',
            'login.php'
        );
    }
}

function role_label($role) {
    if ($role === ROLE_ADMIN) return 'ผู้ดูแลระบบ (Admin)';
    if ($role === ROLE_TEACHER) return 'ครูผู้สอน';
    return 'นักเรียน';
}

function student_rank_title($xp) {
    if ($xp >= 500) return ['👑 Prompt Master', '#7c3aed', '#f3e8ff'];
    if ($xp >= 300) return ['🚀 AI Innovator', '#0284c7', '#e0f2fe'];
    if ($xp >= 150) return ['⚡ Prompt Explorer', '#059669', '#d1fae5'];
    if ($xp >= 50)  return ['🌟 AI Challenger', '#d97706', '#fef3c7'];
    return ['🌱 AI Rookie', '#0284c7', '#e0f2fe'];
}

function page_start($title) {
    $mascotFile = '';
    foreach (['uploads/mascot.png', 'uploads/mascot.webp', 'uploads/mascot.jpg', 'mascot.png'] as $cand) {
        if (is_file(__DIR__ . '/' . $cand)) {
            $mascotFile = $cand . '?v=' . filemtime(__DIR__ . '/' . $cand);
            break;
        }
    }
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> | ห้องเรียน AI</title>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Sarabun', sans-serif;
            color: #0f172a;
            background: #eef4fc;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .auth-shell {
            display: flex;
            min-height: 100vh;
            max-width: 1360px;
            width: 100%;
            margin: 0 auto;
            background: #f8fafc;
            box-shadow: 0 0 50px rgba(15, 23, 42, 0.06);
        }
        .auth-sidebar {
            width: 280px;
            background: #ffffff;
            border-right: 1px solid #e2e8f0;
            padding: 28px 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            flex-shrink: 0;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 20px;
            border-bottom: 1px solid #f1f5f9;
            margin-bottom: 18px;
        }
        .mark {
            width: 44px;
            height: 44px;
            background: linear-gradient(135deg, #0077ff, #38bdf8);
            color: #fff;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: 800;
            box-shadow: 0 8px 18px rgba(0, 119, 255, 0.25);
        }
        .brand h1 { margin: 0; font-size: 20px; color: #0f172a; font-weight: 800; }
        .subtitle { margin: 2px 0 0; color: #64748b; font-size: 12px; }
        nav.auth-nav { display: flex; flex-direction: column; gap: 8px; }
        nav.auth-nav a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            border-radius: 14px;
            text-decoration: none;
            color: #475569;
            font-weight: 700;
            transition: background .15s, color .15s;
        }
        nav.auth-nav a:hover { background: #e0f2fe; color: #0284c7; }
        .auth-mascot-box {
            background: linear-gradient(135deg, #bae6fd, #7dd3fc);
            border-radius: 22px;
            padding: 18px;
            text-align: center;
            color: #0c4a6e;
        }
        .auth-mascot-box img {
            max-width: 130px;
            max-height: 120px;
            object-fit: contain;
            margin-bottom: 8px;
        }
        main {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 32px 20px;
        }
        .card {
            background: #fff;
            border: 1px solid #e2e8f0;
            width: 460px;
            max-width: 100%;
            border-radius: 28px;
            padding: 34px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.06);
        }
        h2 { text-align: center; margin: 0 0 8px; color: #0f172a; font-size: 24px; font-weight: 800; }
        .intro, .bottom { text-align: center; color: #64748b; line-height: 1.7; font-size: 14px; }
        label { display: block; margin: 14px 0 6px; font-weight: 700; font-size: 14px; color: #334155; }
        input, select, textarea {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 14px;
            font: inherit;
            color: #0f172a;
            background: #f8fafc;
            transition: border-color .15s, background .15s;
        }
        input:focus, select:focus, textarea:focus {
            outline: 3px solid #bae6fd;
            border-color: #0284c7;
            background: #ffffff;
        }
        .password { display: flex; gap: 8px; }
        .password input { flex: 1; }
        .toggle {
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            color: #0284c7;
            border-radius: 14px;
            padding: 0 16px;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }
        .note { margin: 6px 0 0; font-size: 12px; color: #64748b; }
        .submit, .btn {
            display: inline-block;
            width: 100%;
            margin-top: 22px;
            padding: 13px 22px;
            background: linear-gradient(135deg, #0077ff, #0284c7);
            color: #fff;
            border: 0;
            border-radius: 99px;
            font: inherit;
            font-weight: 800;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(0, 119, 255, 0.25);
        }
        .submit:hover, .btn:hover { background: #0369a1; }
        a { color: #0284c7; font-weight: 700; }
        @media (max-width: 820px) {
            .auth-shell { flex-direction: column; }
            .auth-sidebar { width: 100%; border-right: 0; border-bottom: 1px solid #e2e8f0; padding: 16px 20px; }
            .auth-mascot-box { display: none; }
            nav.auth-nav { flex-direction: row; }
        }
    </style>
</head>
<body>
<div class="auth-shell">
    <aside class="auth-sidebar">
        <div>
            <div class="brand">
                <span class="mark">AI</span>
                <div>
                    <h1>AI Classroom</h1>
                    <p class="subtitle">โรงเรียนชัยบาดาลพิทยาคม</p>
                </div>
            </div>
            <nav class="auth-nav">
                <a href="login.php">🔑 เข้าสู่ระบบ</a>
                <a href="register.php">📝 ลงทะเบียนนักเรียน</a>
                <a href="forgot_password.php">🔄 ลืมรหัสผ่าน</a>
            </nav>
        </div>

        <div class="auth-mascot-box">
            <?php if ($mascotFile !== ''): ?>
                <img src="<?= h($mascotFile) ?>" alt="Mascot">
            <?php else: ?>
                <div style="font-size:40px;margin-bottom:6px">🤖</div>
            <?php endif; ?>
            <strong style="display:block;font-size:15px">เรียนรู้ Generative AI</strong>
            <span style="font-size:12px">บทเรียนคอมพิวเตอร์ช่วยสอน ชั้น ม.6</span>
        </div>
    </aside>

    <main>
        <div class="card">
            <h2><?= h($title) ?></h2>
<?php
}

function page_end() {
?>
        </div>
    </main>
</div>
<script>
document.querySelectorAll('.toggle[data-password]').forEach(btn => {
    btn.addEventListener('click', () => {
        const input = document.getElementById(btn.getAttribute('data-password'));
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'ซ่อน' : 'แสดง';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
});
</script>
</body>
</html>
<?php
}

function notice($title, $message, $back = 'login.php') {
    page_start($title);
    echo '<p class="intro">' . h($message) . '</p>';
    echo '<a class="btn" href="' . h($back) . '">ตกลง / กลับ</a>';
    page_end();
    exit;
}