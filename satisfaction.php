<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$uid = (int)$u['user_id'];
$c = db();

if (!has_done_posttest($c, $uid)) {
    notice(
        '🔒 กรุณาทำแบบทดสอบหลังเรียนก่อน',
        'แบบประเมินความพึงพอใจจะเปิดให้ทำหลังจากที่คุณส่งแบบทดสอบหลังเรียน (Post-test) เรียบร้อยแล้ว',
        'quizzes.php'
    );
}

$questions = satisfaction_questions();
$existing = get_user_satisfaction($uid);
$msg = $_SESSION['sat_msg'] ?? '';
unset($_SESSION['sat_msg']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_post();
    $ratings = [];
    foreach ($questions as $qNo => $qText) {
        $val = (int)($_POST['rate'][$qNo] ?? 5);
        $ratings[$qNo] = max(1, min(5, $val));
    }
    $comment = trim(post('comment'));
    save_user_satisfaction($uid, $ratings, $comment);
    $_SESSION['sat_msg'] = 'บันทึกแบบประเมินความพึงพอใจเรียบร้อยแล้ว ขอบคุณสำหรับความคิดเห็นครับ!';
    header('Location: satisfaction.php');
    exit;
}

student_start($u, 'แบบประเมินความพึงพอใจ', 'quiz');
?>
<p><a href="quizzes.php">&larr; กลับหน้าแบบทดสอบ</a></p>
<h2>📋 แบบประเมินความพึงพอใจที่มีต่อบทเรียนคอมพิวเตอร์ช่วยสอน เรื่อง Generative AI</h2>
<p class="muted">โปรดเลือกระดับความพึงพอใจที่ตรงกับความคิดเห็นของนักเรียนมากที่สุด (5 = มากที่สุด, 4 = มาก, 3 = ปานกลาง, 2 = น้อย, 1 = น้อยที่สุด)</p>

<?php if ($msg): ?><div class="demo" style="background:#dcfce7;color:#14532d"><?= h($msg) ?></div><?php endif; ?>

<section class="card">
    <form method="post">
        <?php csrf_field(); ?>
        <?php foreach ($questions as $no => $text):
            $curVal = (int)($existing['ratings'][$no] ?? 5);
        ?>
            <div style="padding:14px 0;border-bottom:1px solid #edf2fb">
                <div style="font-weight:700;margin-bottom:8px"><?= $no ?>. <?= h($text) ?></div>
                <div style="display:flex;gap:14px;flex-wrap:wrap">
                    <?php foreach ([5 => '5 (มากที่สุด)', 4 => '4 (มาก)', 3 => '3 (ปานกลาง)', 2 => '2 (น้อย)', 1 => '1 (น้อยที่สุด)'] as $scoreVal => $label): ?>
                        <label style="cursor:pointer;background:#f8fbff;padding:8px 12px;border-radius:10px;border:1px solid #dbeafe">
                            <input type="radio" name="rate[<?= $no ?>]" value="<?= $scoreVal ?>" <?= $curVal === $scoreVal ? 'checked' : '' ?> required>
                            <?= h($label) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div style="margin-top:16px">
            <label style="font-weight:700;display:block;margin-bottom:6px">ข้อเสนอแนะเพิ่มเติม (ถ้ามี)</label>
            <textarea name="comment" rows="3" style="width:100%;padding:10px;border-radius:10px;border:1px solid #bfdbfe;font:inherit" placeholder="พิมพ์ความประทับใจหรือข้อเสนอแนะเพิ่มเติม..."><?= h($existing['comment'] ?? '') ?></textarea>
        </div>

        <p style="margin-top:16px">
            <button type="submit" class="btn">💾 บันทึกแบบประเมินความพึงพอใจ</button>
        </p>
    </form>
</section>

<?php student_end(); ?>