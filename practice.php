<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$uid = (int)$u['user_id'];
$c = db();

$msg = $_SESSION['prac_msg'] ?? '';
$err = $_SESSION['prac_err'] ?? '';
unset($_SESSION['prac_msg'], $_SESSION['prac_err']);

// จัดการการส่งงานและบันทึกลงตาราง score จริง
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_post();
    $act = post('action');

    try {
        if ($act === 'submit_practice') {
            $acId = filter_var(post('ac_id'), FILTER_VALIDATE_INT) ?: 0;
            $promptText = trim(post('answer_text'));

            // ตรวจสอบว่ามีกิจกรรมชิ้นงานนี้จริง
            $stmt = $c->prepare('SELECT * FROM `activity` WHERE ac_id = ? AND type_score_id = 3 LIMIT 1');
            $stmt->bind_param('i', $acId);
            $stmt->execute();
            $taskRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$taskRow) {
                throw new RuntimeException('ไม่พบหัวข้องานที่ต้องการส่ง');
            }

            // ดึงข้อมูลการส่งงานครั้งล่าสุด (ถ้าเคยส่งแล้ว) เพื่อรักษาไฟล์แนบหรือข้อเสนอแนะเดิม
            $stmt = $c->prepare('SELECT * FROM `score` WHERE user_id = ? AND ac_id = ? ORDER BY score_id DESC LIMIT 1');
            $stmt->bind_param('ii', $uid, $acId);
            $stmt->execute();
            $prevSub = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $prevParsed = $prevSub ? parse_submission_answer($prevSub['user_answer'] ?? '') : [
                'prompt' => '', 'feedback' => '', 'file_path' => '', 'file_name' => ''
            ];

            $filePath = $prevParsed['file_path'];
            $fileName = $prevParsed['file_name'];

            // จัดการอัปโหลดไฟล์แนบ (ถ้ามี)
            if (!empty($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('เกิดข้อผิดพลาดในการอัปโหลดไฟล์แนบ');
                }
                $f = $_FILES['attachment'];
                if ($f['size'] > 10 * 1024 * 1024) {
                    throw new RuntimeException('ไฟล์แนบต้องมีขนาดไม่เกิน 10 MB');
                }
                $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'zip'];
                if (!in_array($ext, $allowedExts, true)) {
                    throw new RuntimeException('รองรับเฉพาะไฟล์รูปภาพ, PDF, Word, PowerPoint, TXT หรือ ZIP เท่านั้น');
                }

                $dir = __DIR__ . '/uploads/submissions';
                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new RuntimeException('ไม่สามารถสร้างโฟลเดอร์เก็บไฟล์งานได้');
                }

                $newFileName = 'sub_u' . $uid . '_ac' . $acId . '_' . time() . '.' . $ext;
                $dest = $dir . '/' . $newFileName;
                if (!move_uploaded_file($f['tmp_name'], $dest)) {
                    throw new RuntimeException('บันทึกไฟล์แนบไม่สำเร็จ');
                }

                $filePath = 'uploads/submissions/' . $newFileName;
                $fileName = basename((string)$f['name']);
            }

            if ($promptText === '' && $filePath === '') {
                throw new RuntimeException('กรุณาพิมพ์คำตอบ/Prompt หรือแนบไฟล์ชิ้นงานอย่างน้อย 1 อย่างก่อนกดส่งงาน');
            }

            $detailData = json_decode($taskRow['ac_detail'] ?? '{}', true) ?: [];
            $maxScore = (int)($detailData['max_score'] ?? 20);
            $payload = pack_submission_answer($promptText, $prevParsed['feedback'], $filePath, $fileName);

            if ($prevSub) {
                // อัปเดตงานเดิม และเปลี่ยนสถานะเป็นรอตรวจหากยังไม่ได้ผ่าน
                $scoreId = (int)$prevSub['score_id'];
                $newStatus = ($prevSub['score_status'] === 'ผ่าน') ? 'ผ่าน' : 'รอตรวจ';
                $stmt = $c->prepare('UPDATE `score` SET user_answer = ?, max_score = ?, score_status = ?, created_at = NOW() WHERE score_id = ?');
                $stmt->bind_param('sisi', $payload, $maxScore, $newStatus, $scoreId);
                $stmt->execute();
                $stmt->close();
            } else {
                // บันทึกการส่งงานใหม่ลงตาราง score
                $statusStr = 'รอตรวจ';
                $initialScore = 0;
                $stmt = $c->prepare(
                    'INSERT INTO `score` (ac_id, user_id, type_score_id, score, max_score, user_answer, score_status)
                     VALUES (?, ?, 3, ?, ?, ?, ?)'
                );
                $stmt->bind_param('iiiiss', $acId, $uid, $initialScore, $maxScore, $payload, $statusStr);
                $stmt->execute();
                $stmt->close();
            }

            $_SESSION['prac_msg'] = 'บันทึกการส่งงาน "' . $taskRow['ac_name'] . '" เรียบร้อยแล้ว!';
        }
    } catch (Throwable $e) {
        $_SESSION['prac_err'] = $e->getMessage();
    }

    header('Location: practice.php');
    exit;
}

// ดึงรายการภารกิจชิ้นงานทั้งหมดจากตาราง activity (type_score_id = 3)
$stmt = $c->prepare(
    'SELECT a.*, un.unit_name
     FROM `activity` a
     LEFT JOIN `unit` un ON un.unit_id = a.unit_id
     WHERE a.type_score_id = 3
     ORDER BY a.ac_id ASC'
);
$stmt->execute();
$activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ดึงประวัติการส่งงานล่าสุดของนักเรียนในแต่ละชิ้นงาน
$submissions = [];
$stmt = $c->prepare(
    'SELECT * FROM `score`
     WHERE user_id = ? AND type_score_id = 3
     ORDER BY score_id ASC'
);
$stmt->bind_param('i', $uid);
$stmt->execute();
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $sRow) {
    $submissions[(int)$sRow['ac_id']] = $sRow;
}
$stmt->close();

student_start($u, 'งานที่ได้รับมอบหมาย', 'practice');
?>

<h2>📝 งานที่ได้รับมอบหมายและภารกิจฝึกเขียน Prompt</h2>
<p class="muted" style="margin-top:-8px;margin-bottom:20px;">
    ส่งชิ้นงานฝึกเขียน Prompt ให้ครบทุกภารกิจเพื่อสะสมคะแนนระหว่างเรียน ($E_1$) และปลดล็อกแบบทดสอบหลังเรียน (Post-test)
</p>

<?php if ($msg): ?>
    <div class="demo" style="background:#dcfce7;color:#14532d;border-color:#86efac"><?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="demo" style="background:#fee2e2;color:#991b1b;border-color:#fca5a5"><?= h($err) ?></div>
<?php endif; ?>

<?php if (!$activities): ?>
    <div class="card"><p class="empty">ยังไม่มีงานที่ได้รับมอบหมายในระบบ</p></div>
<?php else: ?>
    <div class="grid" style="grid-template-columns: 1fr; gap: 20px;">
    <?php foreach ($activities as $item):
        $acId = (int)$item['ac_id'];
        $detail = json_decode($item['ac_detail'] ?? '{}', true) ?: [];
        $maxScore = (int)($detail['max_score'] ?? 20);
        $sub = $submissions[$acId] ?? null;
        $parsed = $sub ? parse_submission_answer($sub['user_answer'] ?? '') : [
            'prompt' => '', 'feedback' => '', 'file_path' => '', 'file_name' => ''
        ];
        $status = $sub['score_status'] ?? 'ยังไม่ส่ง';
        $tagClass = $status === 'ผ่าน' ? 'done' : ($status === 'รอตรวจ' ? 'wait' : 'locked');
    ?>
        <section class="card">
            <div class="row" style="margin-bottom:10px;">
                <span class="tag"><?= h($item['unit_name'] ?: 'ภารกิจชิ้นงาน') ?></span>
                <div>
                    <span class="tag <?= $tagClass ?>">
                        สถานะ: <?= h($status) ?>
                        <?= $sub ? ' (' . (int)$sub['score'] . '/' . (int)$sub['max_score'] . ' คะแนน)' : ' (เต็ม ' . $maxScore . ' คะแนน)' ?>
                    </span>
                </div>
            </div>

            <h3 style="margin:0 0 10px;font-size:20px;"><?= h($item['ac_name']) ?></h3>

            <?php if (!empty($detail['scenario'])): ?>
                <div style="background:#f8fafc;border-left:4px solid #0284c7;padding:12px 16px;border-radius:12px;margin-bottom:12px;">
                    <strong>📌 สถานการณ์ / โจทย์:</strong> <?= nl2br(h($detail['scenario'])) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($detail['goal'])): ?>
                <p style="margin:6px 0;"><strong>🎯 เป้าหมาย:</strong> <?= h($detail['goal']) ?></p>
            <?php endif; ?>

            <?php if (!empty($detail['success_conditions'])): ?>
                <div style="margin:8px 0;font-size:14px;color:#334155;">
                    <strong>✅ เงื่อนไขความสำเร็จของชิ้นงาน:</strong><br>
                    <?= nl2br(h($detail['success_conditions'])) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($detail['hint'])): ?>
                <p class="muted" style="margin:8px 0;">💡 <strong>คำใบ้:</strong> <?= h($detail['hint']) ?></p>
            <?php endif; ?>

            <?php if ($parsed['feedback'] !== ''): ?>
                <div style="margin:12px 0;padding:12px 16px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;color:#1e3a8a;">
                    <strong>💬 ข้อเสนอแนะจากครูผู้สอน:</strong> <?= h($parsed['feedback']) ?>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" style="margin-top:14px;padding-top:14px;border-top:1px solid #f1f5f9;">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="submit_practice">
                <input type="hidden" name="ac_id" value="<?= $acId ?>">

                <label style="display:block;font-weight:700;margin-bottom:6px;">✍️ คำตอบ / คำสั่ง Prompt ของคุณ:</label>
                <textarea name="answer_text" rows="4" placeholder="พิมพ์คำสั่ง Prompt หรือคำตอบของคุณที่นี่..." style="width:100%;padding:12px;border-radius:12px;border:1px solid #cbd5e1;font:inherit;margin-bottom:12px;resize:vertical;"><?= h($parsed['prompt']) ?></textarea>

                <div style="margin-bottom:14px;">
                    <label style="display:block;font-weight:700;margin-bottom:4px;">📎 แนบไฟล์รูปภาพหรือเอกสารประกอบ (ถ้ามี):</label>
                    <input type="file" name="attachment" accept="image/*,.pdf,.doc,.docx,.ppt,.pptx,.txt,.zip" style="font-size:14px;">
                    <?php if ($parsed['file_path'] !== ''): ?>
                        <div style="margin-top:6px;font-size:13px;">
                            ไฟล์ที่แนบไว้ล่าสุด: <a href="<?= h($parsed['file_path']) ?>" target="_blank" rel="noopener" style="font-weight:700;color:#0284c7;"><?= h($parsed['file_name'] ?: basename($parsed['file_path'])) ?></a>
                        </div>
                    <?php endif; ?>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button type="submit" class="btn">
                        🚀 <?= $sub ? 'อัปเดตการส่งงาน' : 'ส่งชิ้นงานนี้' ?>
                    </button>
                    <?php if (!empty($item['unit_id'])): ?>
                        <a href="lesson.php?id=<?= (int)$item['unit_id'] ?>" class="btn" style="background:#e0f2fe;color:#0284c7;box-shadow:none;">
                            📖 ทบทวนเนื้อหาด่านที่ <?= (int)$item['unit_id'] ?>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
student_end();
?>