<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$uid = (int)$u['user_id'];
$c = db();

$stmt = $c->prepare(
    'SELECT sc.*, a.ac_name, ts.type_score_name
     FROM `score` sc
     JOIN `activity` a ON a.ac_id = sc.ac_id
     JOIN `type_score` ts ON ts.type_score_id = sc.type_score_id
     WHERE sc.user_id = ?
     ORDER BY sc.score_id DESC'
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$scores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

student_start($u, 'ผลคะแนนของฉัน', 'progress');
?>
<h2>🏆 สรุปผลคะแนนและประวัติการส่งงานของ <?= h($u['user_name']) ?></h2>

<section class="card">
    <?php if (!$scores): ?>
        <p class="empty">ยังไม่มีประวัติการทำแบบทดสอบหรือการส่งงาน</p>
    <?php else: ?>
        <ul class="plain">
        <?php foreach ($scores as $s):
            $parsed = ((int)$s['type_score_id'] === 3) ? parse_submission_answer($s['user_answer'] ?? '') : ['prompt' => '', 'feedback' => '', 'file_path' => '', 'file_name' => ''];
        ?>
            <li>
                <div class="row">
                    <div>
                        <span class="tag"><?= h($s['type_score_name']) ?></span>
                        <strong style="margin-left:8px"><?= h($s['ac_name']) ?></strong>
                        <div class="muted"><?= h($s['created_at']) ?></div>
                    </div>
                    <div>
                        <strong><?= (int)$s['score'] ?> / <?= (int)$s['max_score'] ?> คะแนน</strong>
                        <span class="tag <?= $s['score_status'] === 'ผ่าน' ? 'done' : 'wait' ?>" style="margin-left:8px"><?= h($s['score_status']) ?></span>
                    </div>
                </div>
                <?php if ($parsed['file_path'] !== ''): ?>
                    <div style="margin-top:6px;font-size:14px">
                        📎 ไฟล์ที่ส่ง: <a href="<?= h($parsed['file_path']) ?>" target="_blank" rel="noopener" style="font-weight:700"><?= h($parsed['file_name'] ?: basename($parsed['file_path'])) ?></a>
                    </div>
                <?php endif; ?>
                <?php if ($parsed['feedback'] !== ''): ?>
                    <div style="margin-top:8px;background:#eff6ff;border-left:4px solid #2563eb;padding:8px 12px;border-radius:8px;font-size:14px">
                        <strong>💬 ข้อเสนอแนะจากครู:</strong> <?= h($parsed['feedback']) ?>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php student_end(); ?>