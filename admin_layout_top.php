<?php
require_once __DIR__ . '/app.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conn = db();

try {
    $stmt = $conn->prepare(
        'SELECT u.user_id, u.user_name, u.role_id, r.role_name
         FROM `user` u
         LEFT JOIN `role` r ON u.role_id = r.role_id
         WHERE u.user_id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $adminUser = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $rId = (int)($adminUser['role_id'] ?? 0);
    $rName = (string)($adminUser['role_name'] ?? '');
    if (!$adminUser || (!in_array($rName, ['แอดมิน', 'ครู', 'admin', 'teacher'], true) && !in_array($rId, [1, 2], true))) {
        http_response_code(403);
        notice('ไม่มีสิทธิ์เข้าถึง', 'หน้านี้สำหรับครูและผู้ดูแลระบบเท่านั้น', 'student_home.php');
    }

    $_SESSION['user_name'] = $adminUser['user_name'];
    $_SESSION['role_id'] = (int)$adminUser['role_id'];
    $_SESSION['role_name'] = $adminUser['role_name'];

} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    http_response_code(503);
    notice('ระบบยังไม่พร้อม', 'ไม่สามารถตรวจสอบสิทธิ์ผู้ใช้งานได้ กรุณาลองใหม่', 'login.php');
}

$PAGE_TITLE = $PAGE_TITLE ?? 'ห้องเรียน AI | ระบบครูและผู้ดูแลระบบ';
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($PAGE_TITLE) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; font-family: 'Sarabun', sans-serif; }
body { margin: 0; background: #eef4fc; color: #0f172a; }
.topbar {
    background: #fff;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 32px;
}
.brand h1 { margin: 0; color: #0f172a; font-size: 20px; font-weight: 800; }
.brand p { margin: 2px 0 0; color: #64748b; font-size: 13px; }
</style>
</head>
<body>
<header class="topbar">
    <div class="brand">
        <h1>AI Classroom · <?= h($adminUser['role_name']) ?></h1>
        <p>โรงเรียนชัยบาดาลพิทยาคม</p>
    </div>
    <div>
        <strong><?= h($adminUser['user_name']) ?></strong>
    </div>
</header>
<div class="layout">
    <main>