<?php
require_once __DIR__ . '/app.php';

check_post();

$name = trim(post('user_name'));
$class = trim(post('user_class')) ?: 'ม.6/1';
$email = trim(post('email'));
$username = trim(post('username'));
$password = post('password');

if (
    $name === ''
    || mb_strlen($name) > 100
    || mb_strlen($class) > 50
    || !preg_match('/\A[A-Za-z0-9_]{4,50}\z/', $username)
) {
    notice('ข้อมูลไม่ถูกต้อง', 'กรุณากรอกชื่อ ระดับชั้น และชื่อผู้ใช้งานให้ถูกต้อง', 'register.php');
}

if (
    mb_strlen($password) < 8
    || strlen($password) > 72
    || strpos($password, "\0") !== false
    || $password !== post('confirm_password')
) {
    notice('ตรวจสอบรหัสผ่าน', 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร ไม่เกิน 72 ไบต์ และยืนยันให้ตรงกัน', 'register.php');
}

$conn = db();

try {
    $stmt = $conn->prepare('SELECT user_id FROM `user` WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        notice('สมัครไม่สำเร็จ', 'ชื่อผู้ใช้งานนี้ถูกใช้งานแล้ว', 'register.php');
    }
    $stmt->close();

    // ค้นหา role_id ของนักเรียนจากตาราง role (ค่าเริ่มต้นคือ 3)
    $rRow = $conn->query("SELECT role_id FROM `role` WHERE role_name = 'นักเรียน' LIMIT 1")->fetch_assoc();
    $roleId = (int)($rRow['role_id'] ?? 3);

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO `user` (user_name, user_class, email, role_id, username, password)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssiss', $name, $class, $email, $roleId, $username, $hash);
    $stmt->execute();
    $stmt->close();

    notice('สมัครสมาชิกสำเร็จ', 'คุณสามารถเข้าสู่ระบบด้วยบัญชีนักเรียนได้ทันที', 'login.php');

} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    notice('สมัครไม่สำเร็จ', 'ข้อมูลอาจซ้ำหรือฐานข้อมูลยังไม่พร้อม กรุณาตรวจสอบแล้วลองใหม่', 'register.php');
}