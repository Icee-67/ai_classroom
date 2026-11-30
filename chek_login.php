<?php
require_once __DIR__ . '/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: login.php');
    exit;
}

check_post();

$username = trim(post('username'));
$password = post('password');

if ($username === '' || $password === '') {
    notice('กรอกข้อมูลไม่ครบ', 'กรุณากรอกชื่อผู้ใช้งานและรหัสผ่าน', 'login.php');
}

$conn = db();

try {
    $stmt = $conn->prepare(
        'SELECT u.*, r.role_name
         FROM `user` u
         LEFT JOIN `role` r ON u.role_id = r.role_id
         WHERE u.username = ?
         LIMIT 2'
    );
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 1) {
        notice('ชื่อผู้ใช้งานซ้ำ', 'กรุณาให้ผู้ดูแลระบบตรวจสอบบัญชีที่มีชื่อผู้ใช้งานซ้ำกัน', 'login.php');
    }

    $user = $result->fetch_assoc();
    $stmt->close();

    $valid = false;
    $legacy = false;

    if ($user) {
        $stored = (string)$user['password'];
        $info = password_get_info($stored);

        if ($info['algoName'] !== 'unknown') {
            $valid = password_verify($password, $stored);
        } elseif ($stored !== '' && substr($stored, 0, 1) !== '$') {
            $valid = hash_equals($stored, $password);
            $legacy = $valid;
        }
    }

    if (!$valid) {
        notice('เข้าสู่ระบบไม่สำเร็จ', 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง', 'login.php');
    }

    if (!in_array($user['role_name'], [ROLE_ADMIN, ROLE_TEACHER, ROLE_STUDENT], true)) {
        notice('ไม่มีสิทธิ์เข้าใช้งาน', 'กรุณาติดต่อผู้ดูแลระบบเพื่อตรวจสอบบทบาท', 'login.php');
    }

    if ($legacy || password_needs_rehash($stored, PASSWORD_DEFAULT)) {
        if (strlen($password) <= 72 && strpos($password, "\0") === false) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $conn->prepare('UPDATE `user` SET password = ? WHERE user_id = ?');
            $uid = (int)$user['user_id'];
            $upd->bind_param('si', $hash, $uid);
            $upd->execute();
            $upd->close();
        }
    }

    session_regenerate_id(true);

    $_SESSION = [
        'user_id'    => (int)$user['user_id'],
        'user_name'  => $user['user_name'],
        'user_class' => $user['user_class'] ?? 'ม.6/1',
        'role_id'    => (int)$user['role_id'],
        'role_name'  => $user['role_name'],
        'csrf'       => bin2hex(random_bytes(32))
    ];

    if ($user['role_name'] === ROLE_STUDENT) {
        header('Location: student_home.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;

} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    notice('ระบบยังไม่พร้อม', 'กรุณาตรวจสอบฐานข้อมูลแล้วลองอีกครั้ง', 'login.php');
}