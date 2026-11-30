<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$uid = (int)$u['user_id'];
$c = db();

function qrows($c, $sql, $types = '', $args = []) {
    $s = $c->prepare($sql);
    if ($types !== '') { $s->bind_param($types, ...$args); }
    $s->execute();
    $rows = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $rows;
}

$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$message = $_SESSION['quiz_msg'] ?? '';
$error = '';
unset($_SESSION['quiz_msg']);

$preDone = has_done_pretest($c, $uid);
$unitsDone = all_units_completed($c, $uid);
$pracDone = all_practices_submitted($c, $uid);
$postUnlocked = ($preDone && $unitsDone && $pracDone);
$satData = get_user_satisfaction($uid);

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        check_post();
        $act = qrows($c, 'SELECT * FROM `activity` WHERE ac_id = ? AND type_score_id IN (1, 4)', 'i', [$id])[0] ?? null;
        if (!$act) {
            throw new RuntimeException('ไม่พบแบบทดสอบ');
        }

        // ป้องกันการส่งแบบทดสอบซ้ำ (กรณี Refresh หน้าหรือกดปุ่มซ้ำ)
        $alreadyDone = qrows($c, 'SELECT score_id, score, max_score FROM `score` WHERE user_id = ? AND ac_id = ? LIMIT 1', 'ii', [$uid, $id])[0] ?? null;
        if ($alreadyDone) {
            $_SESSION['quiz_msg'] = 'คุณได้ทำแบบทดสอบชุดนี้ไปแล้ว (คะแนนที่ได้ ' . (int)$alreadyDone['score'] . '/' . (int)$alreadyDone['max_score'] . ' คะแนน)';
            header('Location: quizzes.php?id=' . $id);
            exit;
        }

        $typeId = (int)$act['type_score_id'];
        if ($typeId === 4 && !$postUnlocked) {
            throw new RuntimeException('ยังไม่สามารถส่งแบบทดสอบหลังเรียนได้ กรุณาเรียนให้ผ่านครบทั้ง 3 ด่าน และส่งชิ้นงานฝึกเขียน Prompt ให้ครบก่อน');
        }

        $questions = json_decode($act['ac_detail'] ?? '[]', true) ?: [];
        $answers = isset($_POST['answer']) && is_array($_POST['answer']) ? $_POST['answer'] : [];

        $score = 0;
        $max = count($questions);
        foreach ($questions as $idx => $q) {
            $qNo = (int)($q['q_no'] ?? ($idx + 1));
            $ansKey = $q['ans'] ?? ($q['correct_option'] ?? 'a');
            if (($answers[$qNo] ?? '') === $ansKey) {
                $score++;
            }
        }

        $pct = $max > 0 ? round($score * 100 / $max) : 0;
        $statusStr = ($pct >= (int)$act['ac_pass']) ? 'ผ่าน' : 'ไม่ผ่าน';
        $ansJson = json_encode($answers, JSON_UNESCAPED_UNICODE);

        $stmt = $c->prepare(
            'INSERT INTO `score` (ac_id, user_id, type_score_id, score, max_score, user_answer, score_status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('iiiiiss', $id, $uid, $typeId, $score, $max, $ansJson, $statusStr);
        $stmt->execute();
        $stmt->close();

        $_SESSION['quiz_msg'] = 'บันทึกผลแบบทดสอบเรียบร้อยแล้ว ได้คะแนน ' . $score . '/' . $max . ' คะแนน';
        header('Location: quizzes.php?id=' . $id);
        exit;
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$quizzes = qrows(
    $c,
    "SELECT a.*, ts.type_score_name,
            (SELECT sc.score FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id ORDER BY sc.score_id DESC LIMIT 1) AS last_score,
            (SELECT sc.max_score FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id ORDER BY sc.score_id DESC LIMIT 1) AS last_max
     FROM `activity` a
     JOIN `type_score` ts ON ts.type_score_id = a.type_score_id
     WHERE a.type_score_id IN (1, 4)
     ORDER BY a.type_score_id",
    'ii',
    [$uid, $uid]
);

$q = null;
foreach ($quizzes as $v) {
    if ((int)$v['ac_id'] === $id) { $q = $v; }
}

if ($q && (int)$q['type_score_id'] === 4 && !$postUnlocked && $q['last_score'] === null) {
    notice(
        '🔒 แบบทดสอบหลังเรียนยังล็อกอยู่',
        'กรุณาทำแบบทดสอบก่อนเรียน เรียนเนื้อหาผ่านครบทั้ง 3 ด่าน และส่งชิ้นงาน Prompt ให้ครบก่อน จึงจะเข้าทำแบบทดสอบหลังเรียนได้',
        'quizzes.php'
    );
}

student_start($u, 'แบบทดสอบก่อน–หลังเรียน', 'quiz');
?>
<h2>📝 แบบทดสอบวัดผลสัมฤทธิ์ทางการเรียน (ปรนัย 4 ตัวเลือก 10 ข้อ)</h2>
<?php if ($message): ?><div class="demo" style="background:#dcfce7;color:#14532d"><?= h($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="demo" style="background:#fee2e2;color:#7f1d1d"><?= h($error) ?></div><?php endif; ?>

<?php if ($q):
    $questions = json_decode($q['ac_detail'] ?? '[]', true) ?: [];
    $done = ($q['last_score'] !== null);
    $isPost = ((int)$q['type_score_id'] === 4);
?>
    <p><a href="quizzes.php">&larr; กลับหน้ารายการแบบทดสอบ</a></p>
    <section class="card">
        <span class="tag"><?= h($q['type_score_name']) ?></span>
        <h3 style="margin-top:8px"><?= h($q['ac_name']) ?></h3>
        <?php if ($done): ?>
            <p style="font-size:20px">คุณทำแบบทดสอบชุดนี้เรียบร้อยแล้ว ได้คะแนน <strong><?= (int)$q['last_score'] ?> / <?= (int)$q['last_max'] ?> คะแนน</strong></p>
            <?php if (!$isPost): ?>
                <a class="btn" href="lessons.php">🚀 ไปเข้าเรียนด่านที่ 1 ต่อ</a>
            <?php else: ?>
                <div style="margin-top:16px;padding:16px;background:#eff6ff;border-radius:14px;border:1px solid #bfdbfe">
                    <strong>🌟 ขั้นตอนสุดท้าย: แบบประเมินความพึงพอใจต่อบทเรียน</strong>
                    <p style="margin:6px 0 12px">ร่วมประเมินความพึงพอใจต่อการใช้งานบทเรียนคอมพิวเตอร์ช่วยสอน (5 ข้อ)</p>
                    <a class="btn" style="background:#059669" href="satisfaction.php">
                        <?= $satData ? '✅ ดูผลแบบประเมินความพึงพอใจที่ส่งแล้ว' : '📋 ทำแบบประเมินความพึงพอใจ (5 ระดับ)' ?>
                    </a>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <form method="post">
                <?php csrf_field(); ?>
                <?php foreach ($questions as $i => $item):
                    $qNo = (int)($item['q_no'] ?? ($i + 1));
                ?>
                    <fieldset style="margin:16px 0;padding:16px;border:1px solid #dbeafe;border-radius:14px">
                        <legend style="font-weight:700;padding:0 8px">ข้อที่ <?= $i + 1 ?>. <?= h($item['stem']) ?></legend>
                        <?php foreach (['a' => 'ก', 'b' => 'ข', 'c' => 'ค', 'd' => 'ง'] as $k => $label): ?>
                            <label style="display:block;padding:8px 10px;cursor:pointer">
                                <input type="radio" name="answer[<?= $qNo ?>]" value="<?= $k ?>" required>
                                <strong><?= $label ?>.</strong> <?= h($item[$k] ?? ($item['option_' . $k] ?? '')) ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
                <button class="btn" type="submit">ส่งคำตอบแบบทดสอบ</button>
            </form>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="grid">
    <?php foreach ($quizzes as $item):
        $done = ($item['last_score'] !== null);
        $isPost = ((int)$item['type_score_id'] === 4);
        $locked = ($isPost && !$postUnlocked && !$done);
    ?>
        <section class="card">
            <span class="tag <?= $done ? 'done' : ($locked ? 'locked' : 'wait') ?>"><?= h($item['type_score_name']) ?></span>
            <h3 style="margin-top:10px"><?= h($item['ac_name']) ?></h3>
            <?php if ($done): ?>
                <p>คะแนนที่ได้: <strong><?= (int)$item['last_score'] ?> / <?= (int)$item['last_max'] ?> คะแนน</strong></p>
                <a class="btn" href="quizzes.php?id=<?= (int)$item['ac_id'] ?>">ดูผลคะแนน</a>
            <?php elseif ($locked): ?>
                <p class="muted">🔒 ต้องทำเงื่อนไขด้านล่างให้ครบก่อนจึงจะเปิดสอบหลังเรียนได้:</p>
                <ul class="plain" style="font-size:14px;margin-bottom:14px">
                    <li><?= $preDone ? '✅' : '⬜' ?> 1. ทำแบบทดสอบก่อนเรียน (Pre-test)</li>
                    <li><?= $unitsDone ? '✅' : '⬜' ?> 2. เรียนและผ่านแบบฝึกหัดครบทั้ง 3 ด่าน (≥80%)</li>
                    <li><?= $pracDone ? '✅' : '⬜' ?> 3. ส่งชิ้นงานฝึกเขียน Prompt ครบทุกภารกิจ</li>
                </ul>
                <span class="btn off" style="width:100%;text-align:center">🔒 ยังไม่ปลดล็อก</span>
            <?php else: ?>
                <p class="muted">แบบทดสอบปรนัย 4 ตัวเลือก จำนวน 10 ข้อ (10 คะแนน)</p>
                <a class="btn" href="quizzes.php?id=<?= (int)$item['ac_id'] ?>">เริ่มทำแบบทดสอบ</a>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>

        <section class="card">
            <span class="tag <?= $satData ? 'done' : 'wait' ?>">แบบประเมินความพึงพอใจ</span>
            <h3 style="margin-top:10px">แบบประเมินความพึงพอใจต่อบทเรียน CAI</h3>
            <p class="muted">แบบประเมินมาตราส่วนประมาณค่า 5 ระดับ (ทำหลังจากสอบหลังเรียนเสร็จสิ้น)</p>
            <?php if ($satData): ?>
                <a class="btn" style="background:#059669" href="satisfaction.php">✅ ประเมินเรียบร้อยแล้ว (ดูข้อมูล)</a>
            <?php elseif (has_done_posttest($c, $uid)): ?>
                <a class="btn" style="background:#059669" href="satisfaction.php">📋 เริ่มทำแบบประเมินความพึงพอใจ</a>
            <?php else: ?>
                <span class="btn off">🔒 เปิดให้ทำหลังสอบหลังเรียนเสร็จ</span>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<?php student_end(); ?>