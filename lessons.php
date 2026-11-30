<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$conn = db();
$uid = (int)$u['user_id'];
$pretestDone = has_done_pretest($conn, $uid);
$list = lesson_list($conn, $uid);

student_start($u, 'แผนที่บทเรียน (3 ด่านหลัก)', 'lessons');
?>
<style>
.quest-map { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 18px; margin-top: 14px; }
.quest-node {
    border: 2px solid #dbeafe;
    border-radius: 20px;
    padding: 22px;
    background: #fff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    box-shadow: 0 10px 24px rgba(29,78,216,.07);
}
.quest-node.done { border-color: #86efac; background: linear-gradient(180deg, #ffffff, #f0fdf4); }
.quest-node.active { border-color: #2563eb; border-width: 3px; background: linear-gradient(180deg, #ffffff, #eff6ff); }
.quest-node.locked { border-color: #e2e8f0; background: #f8fafc; opacity: .75; }
</style>

<h2>🗺️ แผนที่ด่านการเรียนรู้ 3 หน่วยหลัก (Level Unlock)</h2>
<p class="muted">ศึกษาเนื้อหาสไลด์ในแต่ละด่านให้ครบทุกหน้า และทำแบบฝึกหัดท้ายด่านให้ผ่านเกณฑ์ <strong>80%</strong> เพื่อปลดล็อกด่านถัดไป</p>

<?php if (!$pretestDone): ?>
<div class="demo" style="background:#fffbeb;border-color:#f59e0b;color:#92400e;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
    <div>
        <strong>⚠️ กรุณาทำแบบทดสอบก่อนเรียน (Pre-test) ก่อนเริ่มเรียนด่านที่ 1</strong><br>
        <span>ระบบจะปลดล็อกด่านที่ 1 ทันทีหลังจากคุณส่งคำตอบแบบทดสอบก่อนเรียนเสร็จสิ้น</span>
    </div>
    <a class="btn" style="background:#d97706" href="quizzes.php?id=1">📝 ไปทำแบบทดสอบก่อนเรียน</a>
</div>
<?php endif; ?>

<div class="quest-map">
<?php foreach ($list as $l):
    $stateClass = $l['locked'] ? 'locked' : ($l['st'] === 'completed' ? 'done' : 'active');
    $slides = json_decode($l['unit_detail'] ?? '[]', true) ?: [];
?>
    <section class="quest-node <?= $stateClass ?>">
        <div>
            <div class="row" style="margin-bottom:10px">
                <span class="tag">UNIT <?= (int)$l['unit_id'] ?></span>
                <?= lesson_status_tag($l['st'], $l['locked'], $pretestDone) ?>
            </div>
            <h3><?= h($l['unit_name']) ?></h3>
            <p class="muted">📑 มีสไลด์การสอนและคำถามคั่นสไลด์รวม <?= count($slides) ?> หน้า · เกณฑ์ผ่านท้ายด่าน <?= (int)$l['pass_score'] ?>%</p>
            <ul class="plain" style="font-size:14px;margin-bottom:16px">
            <?php foreach ($slides as $s): if (($s['type'] ?? '') === 'checkpoint') continue; ?>
                <li>• <?= h($s['badge'] ?? '') ?>: <?= h($s['title'] ?? '') ?></li>
            <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <?php if (!$pretestDone): ?>
                <a class="btn" style="width:100%;text-align:center;background:#d97706" href="quizzes.php?id=1">🔒 ทำแบบทดสอบก่อนเรียนก่อน</a>
            <?php elseif ($l['locked']): ?>
                <span class="btn off" style="width:100%;text-align:center">🔒 ต้องผ่านด่านที่ <?= (int)$l['unit_id'] - 1 ?> ก่อน</span>
            <?php else: ?>
                <a class="btn" style="width:100%;text-align:center" href="lesson.php?id=<?= (int)$l['unit_id'] ?>">
                    <?= $l['st'] === 'completed' ? '📖 ทบทวนสไลด์ / ทำแบบฝึกหัดซ้ำ' : '🚀 เข้าเรียนสไลด์ด่านนี้' ?>
                </a>
            <?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
</div>

<?php student_end(); ?>