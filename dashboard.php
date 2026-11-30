<?php
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/lesson_lib.php';

function tq($c, $sql, $types = '', $args = []) {
    $s = $c->prepare($sql);
    if ($types !== '') { $s->bind_param($types, ...$args); }
    $s->execute();
    return $s;
}

function tr($c, $sql, $types = '', $args = []) {
    $s = tq($c, $sql, $types, $args);
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}

function ti($key) {
    return filter_var(post($key), FILTER_VALIDATE_INT) ?: 0;
}

function dash_avatar_html(int $uid, string $name): string {
    $dir = __DIR__ . '/uploads/avatars';
    foreach (['jpg', 'png', 'webp'] as $ext) {
        $file = $dir . '/user_' . $uid . '.' . $ext;
        if (is_file($file)) {
            $url = 'uploads/avatars/user_' . $uid . '.' . $ext . '?v=' . filemtime($file);
            return '<img src="' . h($url) . '" alt="" class="u-avatar">';
        }
    }
    $initial = mb_substr(trim($name), 0, 1) ?: 'น';
    return '<span class="u-avatar">' . h($initial) . '</span>';
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$c = db();
$uid = (int)$_SESSION['user_id'];

$me = tr(
    $c,
    'SELECT u.user_id, u.user_name, u.user_class, u.username, u.role_id, r.role_name
     FROM `user` u
     JOIN `role` r ON r.role_id = u.role_id
     WHERE u.user_id = ?',
    'i',
    [$uid]
)[0] ?? null;

if (!$me) {
    notice('ไม่มีสิทธิ์', 'กรุณาเข้าสู่ระบบใหม่', 'login.php');
}

$mId = (int)($me['role_id'] ?? 0);
$mName = (string)($me['role_name'] ?? '');
if ($mName === 'นักเรียน' || $mName === 'student' || $mId === 3) {
    header('Location: student_home.php');
    exit;
}

if (!in_array($mName, ['แอดมิน', 'ครู', 'admin', 'teacher'], true) && !in_array($mId, [1, 2], true)) {
    notice('ไม่มีสิทธิ์', 'หน้านี้สำหรับผู้ดูแลระบบและครูผู้สอนเท่านั้น', 'login.php');
}

$isAdmin = ($mName === 'แอดมิน' || $mName === 'admin' || $mId === 1);

// ส่งออกไฟล์ Excel (.csv) สำหรับครูผู้สอน (คำนวณ E1 เฉพาะงานที่ตรวจแล้ว)
if (!$isAdmin && ($_GET['export'] ?? '') === 'csv') {
    $students = tr(
        $c,
        "SELECT u.user_id, u.username, u.user_name, u.user_class,
            (SELECT MAX(sc.score) FROM `score` sc WHERE sc.user_id=u.user_id AND sc.type_score_id=1) AS pre_score,
            (SELECT SUM(best.max_s) FROM (
                SELECT MAX(sc2.score) AS max_s
                FROM `score` sc2
                WHERE sc2.user_id = u.user_id
                  AND sc2.type_score_id IN (2, 3)
                  AND sc2.score_status != 'รอตรวจ'
                GROUP BY sc2.ac_id
            ) AS best) AS during_score,
            (SELECT MAX(sc.score) FROM `score` sc WHERE sc.user_id=u.user_id AND sc.type_score_id=4) AS post_score
         FROM `user` u
         JOIN `role` r ON r.role_id = u.role_id
         WHERE r.role_name IN ('นักเรียน', 'student') OR u.role_id = 3
         ORDER BY u.user_id"
    );
    $allSat = get_all_satisfaction();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="research_scores_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ลำดับ', 'รหัสผู้ใช้', 'Username', 'ชื่อ-นามสกุล', 'ชั้นเรียน', 'ก่อนเรียน (เต็ม 10)', 'ระหว่างเรียนและงาน E1', 'หลังเรียน E2 (เต็ม 10)', 'ผลต่าง D (หลัง-ก่อน)', 'ความพึงพอใจเฉลี่ย (เต็ม 5)']);

    foreach ($students as $i => $st) {
        $pre = $st['pre_score'] !== null ? (int)$st['pre_score'] : '';
        $during = (int)($st['during_score'] ?? 0);
        $post = $st['post_score'] !== null ? (int)$st['post_score'] : '';
        $diff = ($pre !== '' && $post !== '') ? ($post - $pre) : '';

        $satAvg = '';
        $uidRow = (int)$st['user_id'];
        if (!empty($allSat[$uidRow]['ratings']) && is_array($allSat[$uidRow]['ratings'])) {
            $vals = array_values($allSat[$uidRow]['ratings']);
            $satAvg = count($vals) ? number_format(array_sum($vals) / count($vals), 2) : '';
        }

        fputcsv($out, [
            $i + 1,
            $uidRow,
            $st['username'],
            $st['user_name'],
            $st['user_class'] ?: 'ม.6',
            $pre,
            $during,
            $post,
            $diff,
            $satAvg
        ]);
    }
    fclose($out);
    exit;
}

if ($isAdmin) {
    $menus = [
        'roles' => ['👥', 'จัดการบทบาทผู้ใช้งาน']
    ];
    $view = 'roles';
} else {
    $menus = [
        'home'        => ['🏠', 'ภาพรวม & ค่า E1/E2'],
        'roles'       => ['👥', 'รายชื่อนักเรียนในระบบ'],
        'lessons'     => ['📖', 'ด่านบทเรียน & เสียงบรรยาย'],
        'assignments' => ['✏️', 'จัดการงานที่มอบหมาย'],
        'grading'     => ['✅', 'ตรวจงานที่ได้รับมอบหมาย'],
        'reports'     => ['📊', 'ตารางคะแนนวิจัย & CSV']
    ];
    $view = isset($_GET['view']) && is_string($_GET['view']) && isset($menus[$_GET['view']])
        ? $_GET['view']
        : 'home';
}

$message = $_SESSION['dash_msg'] ?? '';
$error = $_SESSION['dash_err'] ?? '';
unset($_SESSION['dash_msg'], $_SESSION['dash_err']);

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        check_post();
        $action = post('action');

        if ($action === 'change_role') {
            if (!$isAdmin) {
                throw new RuntimeException('เฉพาะแอดมิน (Admin) เท่านั้นที่สามารถเปลี่ยนบทบาทผู้ใช้งานได้');
            }
            $targetId = ti('target_user_id');
            $newRoleId = ti('new_role_id');

            $roleCheck = tr($c, 'SELECT role_id, role_name FROM `role` WHERE role_id = ?', 'i', [$newRoleId])[0] ?? null;
            if (!$roleCheck) {
                throw new RuntimeException('ไม่พบบทบาทที่เลือก');
            }
            if ($targetId === $uid && $roleCheck['role_name'] !== ROLE_ADMIN) {
                throw new RuntimeException('ไม่สามารถลดสิทธิ์บัญชีแอดมินของตนเองได้');
            }

            tq($c, 'UPDATE `user` SET role_id = ? WHERE user_id = ?', 'ii', [$newRoleId, $targetId])->close();
            $_SESSION['dash_msg'] = 'อัปเดตบทบาทผู้ใช้งานเรียบร้อยแล้ว';
            header('Location: dashboard.php?view=roles');
            exit;

        } elseif ($action === 'save_assignment') {
            $acId = ti('ac_id');
            $acName = trim(post('ac_name'));
            $unitIdRaw = ti('unit_id');
            $unitId = $unitIdRaw > 0 ? $unitIdRaw : null;
            $scenario = trim(post('scenario'));
            $goal = trim(post('goal'));
            $conditions = trim(post('success_conditions'));
            $hint = trim(post('hint'));
            $criteria = trim(post('ac_answer')) ?: 'ตรวจตามความครบถ้วนของชิ้นงาน';
            $maxScore = max(1, min(100, ti('max_score') ?: 20));
            $acPass = max(1, min(100, ti('ac_pass') ?: 80));

            if ($acName === '') {
                throw new RuntimeException('กรุณาระบุชื่อหัวข้องานที่ได้รับมอบหมาย');
            }

            $detailJson = json_encode([
                'scenario'           => $scenario,
                'goal'               => $goal,
                'success_conditions' => $conditions,
                'hint'               => $hint,
                'max_score'          => $maxScore
            ], JSON_UNESCAPED_UNICODE);

            if ($acId > 0) {
                $stmt = $c->prepare('UPDATE `activity` SET ac_name = ?, unit_id = ?, ac_detail = ?, ac_answer = ?, ac_pass = ? WHERE ac_id = ? AND type_score_id = 3');
                $stmt->bind_param('sissii', $acName, $unitId, $detailJson, $criteria, $acPass, $acId);
                $stmt->execute();
                $stmt->close();
                $_SESSION['dash_msg'] = 'แก้ไขหัวข้องาน "' . $acName . '" เรียบร้อยแล้ว';
            } else {
                $stmt = $c->prepare('INSERT INTO `activity` (ac_name, unit_id, type_score_id, ac_detail, ac_answer, ac_pass) VALUES (?, ?, 3, ?, ?, ?)');
                $stmt->bind_param('sissi', $acName, $unitId, $detailJson, $criteria, $acPass);
                $stmt->execute();
                $stmt->close();
                $_SESSION['dash_msg'] = 'สร้างหัวข้องานใหม่ "' . $acName . '" เรียบร้อยแล้ว';
            }

            header('Location: dashboard.php?view=assignments');
            exit;

        } elseif ($action === 'delete_assignment') {
            $acId = ti('ac_id');
            tq($c, 'DELETE FROM `activity` WHERE ac_id = ? AND type_score_id = 3', 'i', [$acId])->close();
            $_SESSION['dash_msg'] = 'ลบหัวข้องานเรียบร้อยแล้ว';
            header('Location: dashboard.php?view=assignments');
            exit;

        } elseif ($action === 'grade_submission') {
            $scoreId = ti('score_id');
            $scoreVal = filter_var(post('score'), FILTER_VALIDATE_INT);
            $feedbackText = trim(post('feedback'));

            $sub = tr($c, 'SELECT sc.*, a.ac_pass FROM `score` sc JOIN `activity` a ON a.ac_id = sc.ac_id WHERE sc.score_id = ?', 'i', [$scoreId])[0] ?? null;
            if (!$sub) {
                throw new RuntimeException('ไม่พบรายการส่งงานนี้');
            }
            $maxScore = (int)$sub['max_score'] ?: 20;
            if ($scoreVal === false || $scoreVal < 0 || $scoreVal > $maxScore) {
                throw new RuntimeException('กรุณากรอกคะแนนระหว่าง 0 ถึง ' . $maxScore);
            }

            $parsedOld = parse_submission_answer($sub['user_answer'] ?? '');
            $newAnswerPayload = pack_submission_answer(
                $parsedOld['prompt'],
                $feedbackText,
                $parsedOld['file_path'],
                $parsedOld['file_name']
            );

            $pct = $maxScore > 0 ? round($scoreVal * 100 / $maxScore) : 0;
            $statusStr = ($pct >= (int)$sub['ac_pass']) ? 'ผ่าน' : 'ไม่ผ่าน';

            tq(
                $c,
                'UPDATE `score` SET score = ?, user_answer = ?, score_status = ? WHERE score_id = ?',
                'issi',
                [$scoreVal, $newAnswerPayload, $statusStr, $scoreId]
            )->close();

            $_SESSION['dash_msg'] = 'บันทึกคะแนนและข้อเสนอแนะเรียบร้อยแล้ว (สถานะ: ' . $statusStr . ')';
            header('Location: dashboard.php?view=grading');
            exit;

        } elseif ($action === 'upload_slide_audio') {
            $unitId = ti('unit_id');
            $slideNo = ti('slide_no');
            if ($unitId <= 0 || $slideNo <= 0) {
                throw new RuntimeException('ข้อมูลด่านหรือลำดับสไลด์ไม่ถูกต้อง');
            }
            if (empty($_FILES['audio_file']) || $_FILES['audio_file']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('กรุณาเลือกไฟล์เสียงที่ต้องการอัปโหลด');
            }

            $f = $_FILES['audio_file'];
            if ($f['size'] > 15 * 1024 * 1024) {
                throw new RuntimeException('ขนาดไฟล์เสียงต้องไม่เกิน 15 MB');
            }

            $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
            $allowedAudioExts = array_keys(slide_audio_mime_map());
            if (!in_array($ext, $allowedAudioExts, true)) {
                throw new RuntimeException('รองรับเฉพาะไฟล์เสียงนามสกุล .mp3, .wav, .ogg, .m4a เท่านั้น');
            }

            $dir = __DIR__ . '/uploads/audio';
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('ไม่สามารถสร้างโฟลเดอร์ uploads/audio ได้');
            }

            $dest = $dir . '/unit_' . $unitId . '_slide_' . $slideNo . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], $dest)) {
                throw new RuntimeException('ไม่สามารถบันทึกไฟล์เสียงได้');
            }

            // ลบไฟล์เสียงนามสกุลเก่าของสไลด์เดียวกัน (ถ้ามี) เพื่อไม่ให้เหลือไฟล์ซ้ำ
            delete_slide_audio_files($unitId, $slideNo, $ext);

            $_SESSION['dash_msg'] = 'อัปโหลดเสียงบรรยาย ด่านที่ ' . $unitId . ' สไลด์ที่ ' . $slideNo . ' (.' . $ext . ') เรียบร้อยแล้ว';
            header('Location: dashboard.php?view=lessons&unit_id=' . $unitId);
            exit;

        } elseif ($action === 'delete_slide_audio') {
            $unitId = ti('unit_id');
            $slideNo = ti('slide_no');
            delete_slide_audio_files($unitId, $slideNo);
            $_SESSION['dash_msg'] = 'ลบไฟล์เสียงบรรยาย สไลด์ที่ ' . $slideNo . ' เรียบร้อยแล้ว (ระบบจะสลับไปใช้เสียงอ่านอัตโนมัติแทน)';
            header('Location: dashboard.php?view=lessons&unit_id=' . $unitId);
            exit;
        }
    }
} catch (Throwable $e) {
    $_SESSION['dash_err'] = $e->getMessage();
    header('Location: dashboard.php?view=' . urlencode($view));
    exit;
}

$rolesList = tr($c, 'SELECT * FROM `role` ORDER BY role_id');
$unitsList = tr($c, 'SELECT unit_id, unit_name FROM `unit` ORDER BY unit_id');

$studentCount = (int)(tr($c, "SELECT COUNT(*) AS n FROM `user` u JOIN `role` r ON r.role_id=u.role_id WHERE r.role_name IN ('นักเรียน', 'student') OR u.role_id = 3")[0]['n'] ?? 0);

// คำนวณ E1 เฉพาะกิจกรรมท้ายบทและชิ้นงานที่ตรวจแล้ว (ไม่นำงานสถานะ 'รอตรวจ' มาหารเฉลี่ย)
$e1Row = tr(
    $c,
    "SELECT SUM(best.max_s) AS sum_x, SUM(best.full_s) AS sum_a
     FROM (
         SELECT user_id, ac_id, MAX(score) AS max_s, MAX(max_score) AS full_s
         FROM `score`
         WHERE type_score_id IN (2, 3)
           AND score_status != 'รอตรวจ'
         GROUP BY user_id, ac_id
     ) AS best"
)[0] ?? null;
$e1Val = (!empty($e1Row['sum_a']) && $e1Row['sum_a'] > 0) ? round($e1Row['sum_x'] * 100 / $e1Row['sum_a'], 2) : 0.00;

$e2Row = tr(
    $c,
    "SELECT SUM(best.max_s) AS sum_f, SUM(best.full_s) AS sum_b
     FROM (
         SELECT user_id, ac_id, MAX(score) AS max_s, MAX(max_score) AS full_s
         FROM `score`
         WHERE type_score_id = 4
         GROUP BY user_id, ac_id
     ) AS best"
)[0] ?? null;
$e2Val = (!empty($e2Row['sum_b']) && $e2Row['sum_b'] > 0) ? round($e2Row['sum_f'] * 100 / $e2Row['sum_b'], 2) : 0.00;
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($menus[$view][1]) ?> | ระบบครูและผู้ดูแลระบบ</title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: 'Sarabun', sans-serif; background: #eef4fc; color: #0f172a; line-height: 1.6; }
.app-shell {
    display: flex;
    min-height: 100vh;
    max-width: 1480px;
    margin: 0 auto;
    background: #f8fafc;
    box-shadow: 0 0 50px rgba(15, 23, 42, 0.06);
}
.sidebar {
    width: 270px;
    background: #ffffff;
    border-right: 1px solid #e2e8f0;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 24px 18px;
    flex-shrink: 0;
    position: sticky;
    top: 0;
    height: 100vh;
    overflow-y: auto;
}
.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 4px 10px 22px;
    border-bottom: 1px solid #f1f5f9;
    margin-bottom: 16px;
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
    font-weight: 800;
    font-size: 19px;
    box-shadow: 0 8px 18px rgba(0, 119, 255, 0.25);
}
.brand h1 { margin: 0; font-size: 18px; color: #0f172a; font-weight: 800; }
.brand p { margin: 2px 0 0; font-size: 12px; color: #64748b; }
nav.side-menu { display: flex; flex-direction: column; gap: 6px; }
nav.side-menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #475569;
    text-decoration: none;
    padding: 12px 16px;
    border-radius: 14px;
    font-weight: 700;
    font-size: 15px;
    transition: all .15s;
}
nav.side-menu a.active { background: #e0f2fe; color: #0284c7; }
nav.side-menu a:hover { background: #f1f5f9; color: #0284c7; }
.side-user {
    border-top: 1px solid #f1f5f9;
    padding-top: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.workspace { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.topbar {
    background: #f8fafc;
    padding: 18px 32px 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
main { width: 100%; max-width: 1180px; margin: 0 auto; padding: 16px 32px 48px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 16px; margin-bottom: 20px; }
.card { background: #fff; border: 1px solid #e2e8f0; border-radius: 24px; padding: 22px; margin-bottom: 18px; box-shadow: 0 10px 25px rgba(15, 23, 42, 0.04); }
.stat-num { font-size: 30px; font-weight: 800; color: #0284c7; margin: 4px 0; }
.badge { display: inline-block; padding: 4px 12px; border-radius: 99px; font-size: 12px; font-weight: 700; background: #e0f2fe; color: #0284c7; }
.notice { padding: 14px 18px; background: #dcfce7; color: #14532d; border-radius: 16px; margin-bottom: 16px; font-weight: 700; }
.error { background: #fee2e2; color: #991b1b; }
table { width: 100%; border-collapse: collapse; }
th, td { padding: 12px 10px; border-bottom: 1px solid #f1f5f9; text-align: left; font-size: 15px; vertical-align: middle; }
th { background: #f8fafc; color: #0f172a; font-weight: 800; }
.btn { background: linear-gradient(135deg, #0077ff, #0284c7); color: #fff; border: 0; border-radius: 99px; padding: 9px 18px; font: inherit; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-block; }
.btn.secondary { background: #e0f2fe; color: #0284c7; }
.btn.danger { background: #fee2e2; color: #991b1b; }
input, select, textarea { padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 12px; font: inherit; background: #f8fafc; }
.u-cell { display: flex; align-items: center; gap: 10px; }
.u-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; background: #e0f2fe; color: #0284c7; border: 2px solid #38bdf8; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 15px; flex-shrink: 0; }
.profile-link { display: flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; padding: 4px; border-radius: 12px; min-width: 0; }
.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; }
@media (max-width: 960px) {
    .app-shell { flex-direction: column; }
    .sidebar { width: 100%; height: auto; position: static; border-right: 0; border-bottom: 1px solid #e2e8f0; }
    nav.side-menu { flex-direction: row; overflow-x: auto; }
    nav.side-menu a { white-space: nowrap; }
    .topbar, main { padding-left: 18px; padding-right: 18px; }
}
</style>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div>
            <div class="brand">
                <span class="mark">AI</span>
                <div>
                    <h1>AI Classroom</h1>
                    <p><?= $isAdmin ? 'ผู้ดูแลระบบ (Admin)' : 'ระบบครูผู้สอน' ?></p>
                </div>
            </div>

            <nav class="side-menu">
            <?php foreach ($menus as $k => $m): ?>
                <a href="dashboard.php?view=<?= h($k) ?>" class="<?= $view === $k ? 'active' : '' ?>">
                    <span><?= $m[0] ?></span>
                    <span><?= h($m[1]) ?></span>
                </a>
            <?php endforeach; ?>
            <?php if (!$isAdmin): ?>
                <a href="teacher_lesson_checks.php">
                    <span>🗂️</span>
                    <span>จัดการข้อสอบท้ายด่าน</span>
                </a>
            <?php endif; ?>
                <a href="profile.php">
                    <span>⚙️</span>
                    <span>ตั้งค่าโปรไฟล์</span>
                </a>
            </nav>
        </div>

        <div class="side-user">
            <a href="profile.php" class="profile-link" title="คลิกเพื่อแก้ไขโปรไฟล์และรหัสผ่าน">
                <?= dash_avatar_html((int)$me['user_id'], (string)$me['user_name']) ?>
                <div style="min-width:0">
                    <strong style="display:block;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= h($me['user_name']) ?></strong>
                    <span style="font-size:12px;color:#64748b"><?= h($me['role_name']) ?></span>
                </div>
            </a>
            <form method="post" action="logout.php" style="margin:0">
                <?php csrf_field(); ?>
                <button class="btn secondary" style="padding:7px 12px;font-size:13px" type="submit">ออก</button>
            </form>
        </div>
    </aside>

    <div class="workspace">
        <header class="topbar">
            <div>
                <strong style="font-size:18px"><?= h($menus[$view][1]) ?></strong>
                <div style="font-size:13px;color:#64748b">โรงเรียนชัยบาดาลพิทยาคม · นักเรียนชั้นมัธยมศึกษาปีที่ 6</div>
            </div>
            <span class="badge"><?= h($me['role_name']) ?></span>
        </header>

        <main>
        <?php if ($message): ?><div class="notice"><?= h($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="notice error"><?= h($error) ?></div><?php endif; ?>

        <?php if ($view === 'home' && !$isAdmin): ?>
            <h2>ภาพรวมระบบและค่าประสิทธิภาพบทเรียน E1 / E2 (ตามเกณฑ์ 80/80)</h2>
            <div class="grid">
                <div class="card">
                    <div class="muted">จำนวนนักเรียนในระบบ</div>
                    <div class="stat-num"><?= $studentCount ?> คน</div>
                    <small>กลุ่มเป้าหมาย ม.6 (30 คน)</small>
                </div>
                <div class="card">
                    <div class="muted">จำนวนด่านบทเรียนหลัก</div>
                    <div class="stat-num">3 ด่าน</div>
                    <small>พร้อมระบบล็อกลำดับการเรียนและสุ่มตัวเลือก</small>
                </div>
                <div class="card">
                    <div class="muted">ประสิทธิภาพกระบวนการ (E1)</div>
                    <div class="stat-num"><?= number_format($e1Val, 2) ?>%</div>
                    <small>คิดจากคะแนนสูงสุดของแต่ละด่านและงานที่ตรวจแล้ว (เกณฑ์ 80%)</small>
                </div>
                <div class="card">
                    <div class="muted">ประสิทธิภาพผลลัพธ์ (E2)</div>
                    <div class="stat-num"><?= number_format($e2Val, 2) ?>%</div>
                    <small>คิดจากคะแนนสอบหลังเรียน (เกณฑ์ 80%)</small>
                </div>
            </div>

            <div class="card">
                <h3>สรุปลำดับการเรียนรู้ที่ระบบควบคุมอัตโนมัติ</h3>
                <ol>
                    <li><strong>ขั้นตอนที่ 1 (Pre-test):</strong> นักเรียนต้องทำแบบทดสอบก่อนเรียน (10 ข้อ) ให้เสร็จก่อน ระบบจึงจะปลดล็อกด่านที่ 1 ให้เข้าเรียนได้</li>
                    <li><strong>ขั้นตอนที่ 2 (ศึกษาสไลด์ & สอบท้ายด่าน E1):</strong> นักเรียนต้องกดอ่านสไลด์และตอบคำถามคั่นสไลด์ให้ครบทุกหน้า กล่องแบบฝึกหัดท้ายด่านจึงจะเปิดออก และต้องได้คะแนน ≥ 80% จึงจะปลดล็อกด่านถัดไป</li>
                    <li><strong>ขั้นตอนที่ 3 (ส่งงานที่ได้รับมอบหมาย E1):</strong> นักเรียนสามารถพิมพ์ข้อความ/Prompt หรืออัปโหลดไฟล์รูปภาพและเอกสารส่งงานตามหัวข้อที่ครูสร้างไว้</li>
                    <li><strong>ขั้นตอนที่ 4 (Post-test E2 & ความพึงพอใจ):</strong> เมื่อผ่านครบ 3 ด่านและส่งงานครบทุกหัวข้อแล้ว ระบบจึงจะปลดล็อกแบบทดสอบหลังเรียน (10 ข้อ) และแบบประเมินความพึงพอใจ 5 ระดับ</li>
                </ol>
            </div>

        <?php elseif ($view === 'roles'):
            if ($isAdmin) {
                $allUsers = tr(
                    $c,
                    'SELECT u.*, r.role_name
                     FROM `user` u
                     LEFT JOIN `role` r ON r.role_id = u.role_id
                     ORDER BY u.role_id, u.user_id'
                );
            } else {
                $allUsers = tr(
                    $c,
                    "SELECT u.*, r.role_name
                     FROM `user` u
                     LEFT JOIN `role` r ON r.role_id = u.role_id
                     WHERE r.role_name IN ('นักเรียน', 'student') OR u.role_id = 3
                     ORDER BY u.user_id"
                );
            }
        ?>
            <h2><?= $isAdmin ? 'จัดการบทบาทผู้ใช้งาน (Admin)' : 'รายชื่อนักเรียนในระบบ (' . count($allUsers) . ' คน)' ?></h2>
            <div class="card">
                <div style="overflow-x:auto">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>ชื่อ-นามสกุล (รูปโปรไฟล์)</th>
                                <th>username / อีเมล</th>
                                <th>ชั้นเรียน</th>
                                <th>บทบาท</th>
                                <?php if ($isAdmin): ?><th>เปลี่ยนบทบาท (Admin)</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($allUsers as $uRow): ?>
                            <tr>
                                <td><?= (int)$uRow['user_id'] ?></td>
                                <td>
                                    <div class="u-cell">
                                        <?= dash_avatar_html((int)$uRow['user_id'], (string)$uRow['user_name']) ?>
                                        <strong><?= h($uRow['user_name']) ?></strong>
                                    </div>
                                </td>
                                <td>
                                    <code><?= h($uRow['username']) ?></code>
                                    <div style="font-size:12px;color:#64748b"><?= h($uRow['email'] ?: '-') ?></div>
                                </td>
                                <td><?= h($uRow['user_class'] ?: '-') ?></td>
                                <td><span class="badge"><?= h($uRow['role_name']) ?></span></td>
                                <?php if ($isAdmin): ?>
                                <td>
                                    <form method="post" style="display:flex;gap:6px;align-items:center;margin:0">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="action" value="change_role">
                                        <input type="hidden" name="target_user_id" value="<?= (int)$uRow['user_id'] ?>">
                                        <select name="new_role_id">
                                            <?php foreach ($rolesList as $rItem): ?>
                                                <option value="<?= (int)$rItem['role_id'] ?>" <?= (int)$uRow['role_id'] === (int)$rItem['role_id'] ? 'selected' : '' ?>>
                                                    <?= (int)$rItem['role_id'] ?> - <?= h($rItem['role_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn" type="submit">บันทึกสิทธิ์</button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($view === 'lessons' && !$isAdmin):
            $units = tr($c, 'SELECT * FROM `unit` ORDER BY unit_id');
            $selUnitId = filter_var($_GET['unit_id'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
            $activeUnit = null;
        ?>
            <h2>📖 ด่านบทเรียนหลัก 3 หน่วย & จัดการเสียงบรรยายสไลด์</h2>
            <div class="card">
                <table>
                    <thead>
                        <tr>
                            <th>ด่านที่</th>
                            <th>ชื่อด่าน / หน่วยการเรียนรู้</th>
                            <th>จำนวนสไลด์ย่อยด้านใน</th>
                            <th>จัดการเสียงบรรยาย / ข้อสอบท้ายด่าน</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($units as $uItem):
                        $uidItem = (int)$uItem['unit_id'];
                        if ($uidItem === $selUnitId) {
                            $activeUnit = $uItem;
                        }
                        $slides = json_decode($uItem['unit_detail'] ?? '[]', true) ?: [];
                        $audioCount = 0;
                        foreach ($slides as $idxS => $sItem) {
                            $sNo = (int)($sItem['slide_no'] ?? ($idxS + 1));
                            if (slide_audio_info($uidItem, $sNo) !== null) {
                                $audioCount++;
                            }
                        }
                    ?>
                        <tr style="<?= $uidItem === $selUnitId ? 'background:#f0f9ff' : '' ?>">
                            <td><span class="badge">ด่านที่ <?= $uidItem ?></span></td>
                            <td><strong><?= h($uItem['unit_name']) ?></strong></td>
                            <td>
                                <?= count($slides) ?> สไลด์
                                <div style="font-size:12px;color:#0284c7;font-weight:700">
                                    🎙️ มีไฟล์เสียงแล้ว <?= $audioCount ?>/<?= count($slides) ?> หน้า
                                </div>
                            </td>
                            <td style="white-space:nowrap">
                                <a class="btn" style="padding:7px 14px;font-size:13px" href="dashboard.php?view=lessons&unit_id=<?= $uidItem ?>#audio-manager">
                                    🎙️ จัดการเสียงบรรยาย
                                </a>
                                <a class="btn secondary" style="padding:7px 14px;font-size:13px;margin-left:4px" href="teacher_lesson_checks.php?id=<?= $uidItem ?>">
                                    🗂️ ข้อสอบท้ายด่าน
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($activeUnit):
                $uIdAct = (int)$activeUnit['unit_id'];
                $uSlides = json_decode($activeUnit['unit_detail'] ?? '[]', true) ?: [];
            ?>
            <div class="card" id="audio-manager" style="border:2px solid #7dd3fc">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
                    <div>
                        <span class="badge">จัดการเสียงบรรยายประจำสไลด์</span>
                        <h3 style="margin:6px 0 0"><?= h($activeUnit['unit_name']) ?></h3>
                    </div>
                    <small style="color:#64748b">รองรับไฟล์ .mp3, .wav, .ogg, .m4a ขนาดไม่เกิน 15 MB (หากสไลด์ไหนไม่ได้อัปโหลด ระบบจะใช้เสียงอ่านอัตโนมัติแทน)</small>
                </div>

                <div style="overflow-x:auto">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:90px">สไลด์ที่</th>
                                <th>หัวข้อสไลด์</th>
                                <th>เสียงบรรยายปัจจุบัน</th>
                                <th>อัปโหลด / เปลี่ยนไฟล์เสียง</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($uSlides as $i => $s):
                            $sNo = (int)($s['slide_no'] ?? ($i + 1));
                            $audioInfo = slide_audio_info($uIdAct, $sNo);
                            $hasAudio = ($audioInfo !== null);
                        ?>
                            <tr>
                                <td><strong>หน้า <?= $sNo ?></strong></td>
                                <td>
                                    <span class="badge" style="margin-bottom:4px"><?= h($s['badge'] ?? 'สไลด์') ?></span>
                                    <div><strong><?= h($s['title'] ?? '') ?></strong></div>
                                </td>
                                <td style="min-width:250px">
                                    <?php if ($hasAudio): ?>
                                        <audio controls preload="none" style="height:36px;max-width:240px;vertical-align:middle">
                                            <source src="<?= h($audioInfo['url']) ?>" type="<?= h($audioInfo['mime']) ?>">
                                        </audio>
                                        <form method="post" style="display:inline-block;vertical-align:middle;margin-left:6px" onsubmit="return confirm('ยืนยันการลบไฟล์เสียงสไลด์ที่ <?= $sNo ?>?');">
                                            <?php csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_slide_audio">
                                            <input type="hidden" name="unit_id" value="<?= $uIdAct ?>">
                                            <input type="hidden" name="slide_no" value="<?= $sNo ?>">
                                            <button type="submit" class="btn danger" style="padding:6px 10px;font-size:12px">🗑️ ลบ</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:#64748b;font-size:13px">🤖 ใช้เสียงอ่านอัตโนมัติ (TTS)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="action" value="upload_slide_audio">
                                        <input type="hidden" name="unit_id" value="<?= $uIdAct ?>">
                                        <input type="hidden" name="slide_no" value="<?= $sNo ?>">
                                        <input type="file" name="audio_file" accept=".mp3,.wav,.ogg,.m4a,audio/*" required style="font-size:13px;padding:6px;max-width:220px">
                                        <button type="submit" class="btn" style="padding:7px 14px;font-size:13px">
                                            📤 <?= $hasAudio ? 'อัปโหลดทับ' : 'อัปโหลดเสียง' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        <?php elseif ($view === 'assignments' && !$isAdmin):
            $editId = filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $tasks = tr(
                $c,
                'SELECT a.*, un.unit_name
                 FROM `activity` a
                 LEFT JOIN `unit` un ON un.unit_id = a.unit_id
                 WHERE a.type_score_id = 3
                 ORDER BY a.ac_id ASC'
            );
            $editItem = null;
            foreach ($tasks as $tItem) {
                if ((int)$tItem['ac_id'] === $editId) {
                    $editItem = $tItem;
                }
            }
            $editDetail = $editItem ? (json_decode($editItem['ac_detail'] ?? '{}', true) ?: []) : [];
        ?>
            <h2>📝 จัดการหัวข้องานที่ได้รับมอบหมาย</h2>
            <div class="card" style="border:2px solid #bae6fd">
                <h3 style="margin-top:0"><?= $editItem ? '✏️ แก้ไขหัวข้องาน #' . (int)$editItem['ac_id'] : '➕ สร้างหัวข้องานที่ได้รับมอบหมายใหม่' ?></h3>
                <form method="post">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="save_assignment">
                    <input type="hidden" name="ac_id" value="<?= (int)($editItem['ac_id'] ?? 0) ?>">

                    <div class="form-grid" style="margin-bottom:12px">
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">ชื่อหัวข้องาน / ชิ้นงาน *</label>
                            <input type="text" name="ac_name" value="<?= h($editItem['ac_name'] ?? '') ?>" style="width:100%" required>
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">เชื่อมโยงกับด่านบทเรียน</label>
                            <select name="unit_id" style="width:100%">
                                <option value="0">-- งานทั่วไป / โครงงานรวม --</option>
                                <?php foreach ($unitsList as $un): ?>
                                    <option value="<?= (int)$un['unit_id'] ?>" <?= (int)($editItem['unit_id'] ?? 0) === (int)$un['unit_id'] ? 'selected' : '' ?>>
                                        <?= h($un['unit_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">คะแนนเต็ม (คะแนน)</label>
                            <input type="number" name="max_score" min="1" max="100" value="<?= (int)($editDetail['max_score'] ?? 20) ?>" style="width:100%" required>
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">เกณฑ์ผ่าน (%)</label>
                            <input type="number" name="ac_pass" min="1" max="100" value="<?= (int)($editItem['ac_pass'] ?? 80) ?>" style="width:100%" required>
                        </div>
                    </div>

                    <div style="margin-bottom:12px">
                        <label style="display:block;font-weight:700;margin-bottom:4px">คำชี้แจง / โจทย์สถานการณ์</label>
                        <textarea name="scenario" rows="3" style="width:100%"><?= h($editDetail['scenario'] ?? '') ?></textarea>
                    </div>

                    <div class="form-grid" style="margin-bottom:12px">
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">เป้าหมายของงาน</label>
                            <input type="text" name="goal" value="<?= h($editDetail['goal'] ?? '') ?>" style="width:100%">
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">คำใบ้ / แนวทางการทำงาน</label>
                            <input type="text" name="hint" value="<?= h($editDetail['hint'] ?? '') ?>" style="width:100%">
                        </div>
                    </div>

                    <div class="form-grid" style="margin-bottom:14px">
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">สิ่งที่ต้องส่ง / เงื่อนไขความสำเร็จ</label>
                            <textarea name="success_conditions" rows="3" style="width:100%"><?= h($editDetail['success_conditions'] ?? '') ?></textarea>
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;margin-bottom:4px">เกณฑ์การให้คะแนนของครู</label>
                            <textarea name="ac_answer" rows="3" style="width:100%"><?= h($editItem['ac_answer'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <div style="display:flex;gap:10px">
                        <button type="submit" class="btn">💾 <?= $editItem ? 'บันทึกการแก้ไขหัวข้องาน' : 'สร้างหัวข้องานใหม่' ?></button>
                        <?php if ($editItem): ?>
                            <a class="btn secondary" href="dashboard.php?view=assignments">ยกเลิก</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="card">
                <h3>รายการงานที่ได้รับมอบหมายทั้งหมด (<?= count($tasks) ?> งาน)</h3>
                <div style="overflow-x:auto">
                    <table>
                        <thead>
                            <tr>
                                <th>รหัส</th>
                                <th>ชื่อหัวข้องาน</th>
                                <th>ด่านที่เชื่อมโยง</th>
                                <th>คะแนนเต็ม</th>
                                <th>เกณฑ์ผ่าน</th>
                                <th>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($tasks as $tRow):
                            $td = json_decode($tRow['ac_detail'] ?? '{}', true) ?: [];
                            $mScore = (int)($td['max_score'] ?? 20);
                        ?>
                            <tr>
                                <td>#<?= (int)$tRow['ac_id'] ?></td>
                                <td>
                                    <strong><?= h($tRow['ac_name']) ?></strong>
                                    <div style="font-size:13px;color:#64748b"><?= h($td['goal'] ?? '') ?></div>
                                </td>
                                <td><span class="badge"><?= h($tRow['unit_name'] ?: 'งานทั่วไป') ?></span></td>
                                <td><?= $mScore ?> คะแนน</td>
                                <td><?= (int)$tRow['ac_pass'] ?>%</td>
                                <td style="white-space:nowrap">
                                    <a class="btn secondary" href="dashboard.php?view=assignments&edit=<?= (int)$tRow['ac_id'] ?>">แก้ไข</a>
                                    <form method="post" style="display:inline;margin-left:4px" onsubmit="return confirm('ยืนยันการลบหัวข้องานนี้?');">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete_assignment">
                                        <input type="hidden" name="ac_id" value="<?= (int)$tRow['ac_id'] ?>">
                                        <button type="submit" class="btn danger">ลบ</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($view === 'grading' && !$isAdmin):
            $subs = tr(
                $c,
                "SELECT sc.*, u.user_name, u.user_class, a.ac_name, a.ac_pass
                 FROM `score` sc
                 JOIN `user` u ON u.user_id = sc.user_id
                 JOIN `activity` a ON a.ac_id = sc.ac_id
                 WHERE sc.type_score_id = 3
                 ORDER BY (sc.score_status = 'รอตรวจ') DESC, sc.score_id DESC"
            );
        ?>
            <h2>ตรวจงานที่ได้รับมอบหมาย</h2>
            <?php if (!$subs): ?>
                <div class="card"><p>ยังไม่มีรายการส่งงานจากนักเรียน</p></div>
            <?php endif; ?>
            <?php foreach ($subs as $s):
                $parsed = parse_submission_answer($s['user_answer'] ?? '');
            ?>
                <div class="card">
                    <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;align-items:center">
                        <div class="u-cell">
                            <?= dash_avatar_html((int)$s['user_id'], (string)$s['user_name']) ?>
                            <div>
                                <strong><?= h($s['ac_name']) ?></strong><br>
                                <small>ผู้ส่ง: <?= h($s['user_name']) ?> (<?= h($s['user_class'] ?: '-') ?>) · เวลา <?= h($s['created_at']) ?></small>
                            </div>
                        </div>
                        <span class="badge"><?= h($s['score_status']) ?> (<?= (int)$s['score'] ?>/<?= (int)$s['max_score'] ?>)</span>
                    </div>

                    <?php if ($parsed['prompt'] !== ''): ?>
                        <pre style="background:#f8fafc;border:1px solid #e2e8f0;padding:14px;border-radius:14px;white-space:pre-wrap;font-family:inherit;margin:10px 0"><?= h($parsed['prompt']) ?></pre>
                    <?php endif; ?>

                    <?php if ($parsed['file_path'] !== ''): ?>
                        <div style="margin:10px 0;padding:12px 16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:14px">
                            <strong>📎 ไฟล์แนบจากนักเรียน:</strong>
                            <a href="<?= h($parsed['file_path']) ?>" target="_blank" rel="noopener" style="font-weight:700;margin-left:6px">
                                <?= h($parsed['file_name'] ?: basename($parsed['file_path'])) ?>
                            </a>
                            <?php if (is_image_file($parsed['file_path'])): ?>
                                <div style="margin-top:10px">
                                    <a href="<?= h($parsed['file_path']) ?>" target="_blank" rel="noopener">
                                        <img src="<?= h($parsed['file_path']) ?>" alt="ไฟล์งานนักเรียน" style="max-width:340px;max-height:240px;border-radius:12px;border:1px solid #cbd5e1;object-fit:contain;background:#fff">
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:10px">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="action" value="grade_submission">
                        <input type="hidden" name="score_id" value="<?= (int)$s['score_id'] ?>">
                        <label>คะแนน (เต็ม <?= (int)$s['max_score'] ?> · ผ่าน <?= (int)$s['ac_pass'] ?>%):
                            <input type="number" name="score" min="0" max="<?= (int)$s['max_score'] ?>" value="<?= (int)$s['score'] ?>" style="width:85px" required>
                        </label>
                        <label style="flex:1;min-width:240px">ข้อเสนอแนะ:
                            <input type="text" name="feedback" value="<?= h($parsed['feedback']) ?>" style="width:100%">
                        </label>
                        <button class="btn" type="submit">💾 บันทึกผลตรวจ</button>
                    </form>
                </div>
            <?php endforeach; ?>

        <?php elseif ($view === 'reports' && !$isAdmin):
            $students = tr(
                $c,
                "SELECT u.user_id, u.user_name, u.user_class,
                    (SELECT MAX(sc.score) FROM `score` sc WHERE sc.user_id=u.user_id AND sc.type_score_id=1) AS pre_score,
                    (SELECT SUM(best.max_s) FROM (
                        SELECT MAX(sc2.score) AS max_s
                        FROM `score` sc2
                        WHERE sc2.user_id = u.user_id
                          AND sc2.type_score_id IN (2, 3)
                          AND sc2.score_status != 'รอตรวจ'
                        GROUP BY sc2.ac_id
                    ) AS best) AS during_score,
                    (SELECT MAX(sc.score) FROM `score` sc WHERE sc.user_id=u.user_id AND sc.type_score_id=4) AS post_score
                 FROM `user` u
                 JOIN `role` r ON r.role_id = u.role_id
                 WHERE r.role_name IN ('นักเรียน', 'student') OR u.role_id = 3
                 ORDER BY u.user_id"
            );
            $allSat = get_all_satisfaction();
        ?>
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px">
                <h2 style="margin:0">ตารางสรุปคะแนนวิจัย (Pre-test, E1, Post-test E2 และความพึงพอใจ)</h2>
                <a class="btn" style="background:#059669" href="dashboard.php?view=reports&export=csv">📥 ดาวน์โหลดไฟล์ Excel (.csv)</a>
            </div>
            <div class="card">
                <div style="overflow-x:auto">
                    <table>
                        <thead>
                            <tr>
                                <th>ลำดับ</th>
                                <th>นักเรียน</th>
                                <th>ชั้นเรียน</th>
                                <th>ก่อนเรียน (10)</th>
                                <th>ระหว่างเรียนและงาน (E1)</th>
                                <th>หลังเรียน (10, E2)</th>
                                <th>ผลต่าง (D)</th>
                                <th>ความพึงพอใจ (5)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($students as $idx => $st):
                            $pre = $st['pre_score'] !== null ? (int)$st['pre_score'] : null;
                            $post = $st['post_score'] !== null ? (int)$st['post_score'] : null;
                            $diff = ($pre !== null && $post !== null) ? ($post - $pre) : null;
                            $uidRow = (int)$st['user_id'];
                            $satAvg = null;
                            if (!empty($allSat[$uidRow]['ratings']) && is_array($allSat[$uidRow]['ratings'])) {
                                $vals = array_values($allSat[$uidRow]['ratings']);
                                if ($vals) $satAvg = array_sum($vals) / count($vals);
                            }
                        ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td>
                                    <div class="u-cell">
                                        <?= dash_avatar_html($uidRow, (string)$st['user_name']) ?>
                                        <span><?= h($st['user_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= h($st['user_class'] ?: 'ม.6') ?></td>
                                <td><?= $pre !== null ? $pre : '-' ?></td>
                                <td><?= (int)($st['during_score'] ?? 0) ?> คะแนน</td>
                                <td><?= $post !== null ? $post : '-' ?></td>
                                <td><strong><?= $diff !== null ? sprintf('%+d', $diff) : '-' ?></strong></td>
                                <td><?= $satAvg !== null ? number_format($satAvg, 2) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
        </main>
    </div>
</div>
</body>
</html>