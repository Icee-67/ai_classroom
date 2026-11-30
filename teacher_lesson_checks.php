<?php
require_once __DIR__ . '/app.php';

function tr($c, $sql, $types = '', $args = []) {
    $s = $c->prepare($sql);
    if ($types !== '') { $s->bind_param($types, ...$args); }
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$c = db();
$uid = (int)$_SESSION['user_id'];
$me = tr($c, 'SELECT u.user_id, u.user_name, u.role_id, r.role_name FROM `user` u JOIN `role` r ON r.role_id = u.role_id WHERE u.user_id = ?', 'i', [$uid])[0] ?? null;

$tId = (int)($me['role_id'] ?? 0);
$tName = (string)($me['role_name'] ?? '');
if (!$me || (!in_array($tName, ['แอดมิน', 'ครู', 'admin', 'teacher'], true) && !in_array($tId, [1, 2], true))) {
    notice('ไม่มีสิทธิ์', 'หน้านี้สำหรับครูและผู้ดูแลระบบเท่านั้น', 'login.php');
}

$id = filter_var($_GET['id'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
$units = tr($c, 'SELECT * FROM `unit` ORDER BY unit_id');
$act = tr($c, 'SELECT * FROM `activity` WHERE unit_id = ? AND type_score_id = 2 LIMIT 1', 'i', [$id])[0] ?? null;

$message = $_SESSION['lc_msg'] ?? '';
unset($_SESSION['lc_msg']);

if ($act && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')) {
    check_post();
    $pass = max(1, min(100, (int)post('ac_pass')));
    $rows = $_POST['questions'] ?? [];
    $clean = [];
    if (is_array($rows)) {
        foreach ($rows as $r) {
            if (!is_array($r) || trim($r['stem'] ?? '') === '') continue;
            $clean[] = [
                'q_no' => count($clean) + 1,
                'stem' => trim($r['stem']),
                'a' => trim($r['a'] ?? ''),
                'b' => trim($r['b'] ?? ''),
                'c' => trim($r['c'] ?? ''),
                'd' => trim($r['d'] ?? ''),
                'ans' => in_array($r['ans'] ?? '', ['a','b','c','d'], true) ? $r['ans'] : 'a',
                'explanation' => trim($r['explanation'] ?? '')
            ];
        }
    }
    if ($clean) {
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
        $aid = (int)$act['ac_id'];
        $stmt = $c->prepare('UPDATE `activity` SET ac_detail = ?, ac_pass = ? WHERE ac_id = ?');
        $stmt->bind_param('sii', $json, $pass, $aid);
        $stmt->execute();
        $stmt->close();
        $_SESSION['lc_msg'] = 'บันทึกข้อสอบท้ายด่านเรียบร้อยแล้ว';
    }
    header('Location: teacher_lesson_checks.php?id=' . $id);
    exit;
}

$questions = $act ? (json_decode($act['ac_detail'] ?? '[]', true) ?: []) : [];
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>จัดการข้อสอบท้ายด่าน | ห้องเรียน AI</title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}
body{margin:0;background:#eef4fc;color:#0f172a;font:16px/1.65 Sarabun,sans-serif}
.app-shell{display:flex;min-height:100vh;max-width:1480px;margin:0 auto;background:#f8fafc;box-shadow:0 0 50px rgba(15,23,42,.06)}
.sidebar{width:270px;background:#fff;border-right:1px solid #e2e8f0;padding:24px 18px;display:flex;flex-direction:column;justify-content:space-between;flex-shrink:0}
.brand{display:flex;align-items:center;gap:12px;padding:4px 10px 22px;border-bottom:1px solid #f1f5f9;margin-bottom:16px}
.mark{width:44px;height:44px;background:linear-gradient(135deg,#0077ff,#38bdf8);color:#fff;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:19px}
.brand h1{margin:0;font-size:18px;font-weight:800}
.brand p{margin:2px 0 0;font-size:12px;color:#64748b}
nav.side-menu{display:flex;flex-direction:column;gap:6px}
nav.side-menu a{display:flex;align-items:center;gap:12px;color:#475569;text-decoration:none;padding:12px 16px;border-radius:14px;font-weight:700;font-size:15px}
nav.side-menu a.active,nav.side-menu a:hover{background:#e0f2fe;color:#0284c7}
main{flex:1;max-width:980px;margin:0 auto;padding:28px 32px}
.card{background:#fff;border:1px solid #e2e8f0;border-radius:24px;padding:22px;margin-bottom:18px;box-shadow:0 10px 25px rgba(15,23,42,.04)}
button,.btn{background:linear-gradient(135deg,#0077ff,#0284c7);color:#fff;border:0;border-radius:99px;padding:11px 22px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;display:inline-block}
label{display:block;font-weight:700;margin:10px 0}
input,select,textarea{width:100%;padding:10px 14px;margin-top:4px;border:1px solid #cbd5e1;border-radius:12px;font:inherit;background:#f8fafc}
@media(max-width:960px){.app-shell{flex-direction:column}.sidebar{width:100%;border-right:0;border-bottom:1px solid #e2e8f0}nav.side-menu{flex-direction:row;overflow-x:auto}}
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
                    <p>ระบบครูผู้สอน</p>
                </div>
            </div>
            <nav class="side-menu">
                <a href="dashboard.php?view=home">🏠 ภาพรวม & ค่า E1/E2</a>
                <a href="dashboard.php?view=lessons">📖 ด่านบทเรียน (3 หน่วย)</a>
                <a href="teacher_lesson_checks.php" class="active">🗂️ จัดการข้อสอบท้ายด่าน</a>
                <a href="dashboard.php?view=assignments">✏️ จัดการงานที่มอบหมาย</a>
                <a href="dashboard.php?view=grading">✅ ตรวจงานที่ได้รับมอบหมาย</a>
                <a href="dashboard.php?view=reports">📊 ตารางคะแนนวิจัย & CSV</a>
            </nav>
        </div>
        <div>
            <a class="btn" style="width:100%;text-align:center" href="dashboard.php?view=lessons">&larr; กลับหน้าจัดการ</a>
        </div>
    </aside>

    <main>
        <h2 style="margin-top:0">🗂️ จัดการแบบฝึกหัดท้ายด่าน (ตาราง <code>activity</code>)</h2>
        <?php if ($message): ?><div class="card" style="background:#dcfce7;color:#14532d;font-weight:700"><?= h($message) ?></div><?php endif; ?>

        <section class="card">
            <form method="get">
                <label>เลือกด่านบทเรียน (ตาราง unit)
                    <select name="id" onchange="this.form.submit()">
                        <?php foreach ($units as $uItem): ?>
                            <option value="<?= (int)$uItem['unit_id'] ?>" <?= $id === (int)$uItem['unit_id'] ? 'selected' : '' ?>>
                                <?= h($uItem['unit_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
        </section>

        <?php if ($act): ?>
        <form method="post">
            <?php csrf_field(); ?>
            <section class="card">
                <h3 style="margin-top:0"><?= h($act['ac_name']) ?></h3>
                <label>เกณฑ์ผ่าน (ac_pass %)
                    <input type="number" name="ac_pass" min="1" max="100" value="<?= (int)$act['ac_pass'] ?>" required>
                </label>
            </section>

            <?php foreach ($questions as $i => $q): ?>
            <section class="card">
                <h3 style="margin-top:0">ข้อที่ <?= $i + 1 ?></h3>
                <label>คำถาม <textarea name="questions[<?= $i ?>][stem]" rows="2" required><?= h($q['stem'] ?? '') ?></textarea></label>
                <label>ตัวเลือก ก <input name="questions[<?= $i ?>][a]" value="<?= h($q['a'] ?? '') ?>" required></label>
                <label>ตัวเลือก ข <input name="questions[<?= $i ?>][b]" value="<?= h($q['b'] ?? '') ?>" required></label>
                <label>ตัวเลือก ค <input name="questions[<?= $i ?>][c]" value="<?= h($q['c'] ?? '') ?>" required></label>
                <label>ตัวเลือก ง <input name="questions[<?= $i ?>][d]" value="<?= h($q['d'] ?? '') ?>" required></label>
                <label>เฉลย
                    <select name="questions[<?= $i ?>][ans]">
                        <?php foreach (['a'=>'ก','b'=>'ข','c'=>'ค','d'=>'ง'] as $k=>$v): ?>
                            <option value="<?= $k ?>" <?= ($q['ans'] ?? 'a') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>คำอธิบายเฉลย <textarea name="questions[<?= $i ?>][explanation]" rows="2"><?= h($q['explanation'] ?? '') ?></textarea></label>
            </section>
            <?php endforeach; ?>

            <button type="submit">💾 บันทึกการแก้ไขทั้งหมด</button>
        </form>
        <?php endif; ?>
    </main>
</div>
</body>
</html>