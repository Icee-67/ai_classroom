<?php
require_once __DIR__ . '/app.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$roleId = (int)($_SESSION['role_id'] ?? 0);
$roleName = (string)($_SESSION['role_name'] ?? '');

if (in_array($roleName, [ROLE_STUDENT, 'student'], true) || $roleId === 3) {
    header('Location: student_home.php');
    exit;
}

if (in_array($roleName, [ROLE_ADMIN, ROLE_TEACHER, 'admin', 'teacher'], true) || in_array($roleId, [1, 2], true)) {
    header('Location: dashboard.php');
    exit;
}

header('Location: login.php');
exit;
