<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$uid = (int)$u['user_id'];
$conn = db();

$lessons = lesson_list($conn, $uid);

$stmt = $conn->prepare(
    "SELECT a.ac_id, a.ac_name, a.type_score_id,
            (SELECT sc.score FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id ORDER BY sc.score_id DESC LIMIT 1) AS score,
            (SELECT sc.max_score FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id ORDER BY sc.score_id DESC LIMIT 1) AS max_score
     FROM `activity` a
     WHERE a.type_score_id IN (1, 4)
     ORDER BY a.type_score_id"
);
$stmt->bind_param('ii', $uid, $uid);
$stmt->execute();
$quizzes = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $q) {
    $quizzes[(int)$q['type_score_id']] = $q;
}
$stmt->close();

// นับจำนวนงานที่ได้รับมอบหมายทั้งหมด และจำนวนงานที่นักเรียนส่งแล้ว
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total_tasks,
            SUM(CASE WHEN EXISTS(SELECT 1 FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id) THEN 1 ELSE 0 END) AS done_tasks
     FROM `activity` a
     WHERE a.type_score_id = 3"
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$taskStat = $stmt->get_result()->fetch_assoc();
$stmt->close();
$totalTasks = (int)($taskStat['total_tasks'] ?? 0);
$doneTasks = (int)($taskStat['done_tasks'] ?? 0);

$doneAll = 0;
$resume = null;
foreach ($lessons as $l) {
    if ($l['st'] === 'completed') {
        $doneAll++;
    } elseif (!$l['locked'] && $resume === null) {
        $resume = $l;
    }
}
$totalAll = count($lessons);
$pctAll = $totalAll ? (int)round($doneAll * 100 / $totalAll) : 0;
$preDone = isset($quizzes[1]) && $quizzes[1]['score'] !== null;
$postDone = isset($quizzes[4]) && $quizzes[4]['score'] !== null;

// คำนวณเป้าหมายภารกิจรวม (Pre-test 1 + 3 ด่าน + งานที่มอบหมาย + Post-test 1)
$totalGoalSteps = 1 + $totalAll + $totalTasks + 1;
$doneGoalSteps = ($preDone ? 1 : 0) + $doneAll + $doneTasks + ($postDone ? 1 : 0);
$goalPct = $totalGoalSteps > 0 ? (int)round($doneGoalSteps * 100 / $totalGoalSteps) : 0;

// ดึงรายชื่อนักเรียนที่มี XP สูงสุด 5 อันดับแรกจากฐานข้อมูลเดิมมาแสดงเป็น Leaderboard
$lbRows = [];
try {
    $lbSql = "
        SELECT u.user_id, u.user_name, u.user_class,
               COALESCE(SUM(best.best_score * 5 + CASE WHEN best.is_passed = 1 THEN 50 ELSE 0 END), 0) AS xp
        FROM `user` u
        JOIN `role` r ON r.role_id = u.role_id
        LEFT JOIN (
            SELECT user_id, ac_id,
                   MAX(score) AS best_score,
                   MAX(CASE WHEN score_status = 'ผ่าน' THEN 1 ELSE 0 END) AS is_passed
            FROM `score`
            GROUP BY user_id, ac_id
        ) AS best ON best.user_id = u.user_id
        WHERE r.role_name IN ('นักเรียน', 'student') OR u.role_id = 3
        GROUP BY u.user_id, u.user_name, u.user_class
        ORDER BY xp DESC, u.user_id ASC
        LIMIT 5
    ";
    $lbRows = $conn->query($lbSql)->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log($e->getMessage());
}

// ตรวจสอบไฟล์รูปมาสคอต (คุณสามารถนำรูปมาวางที่ uploads/mascot.png ได้เลย)
$mascotFile = '';
foreach (['uploads/mascot.png', 'uploads/mascot.webp', 'uploads/mascot.jpg', 'mascot.png'] as $cand) {
    if (is_file(__DIR__ . '/' . $cand)) {
        $mascotFile = $cand . '?v=' . filemtime(__DIR__ . '/' . $cand);
        break;
    }
}

student_start($u, 'หน้าหลักภารกิจ', 'home');
?>
<style>
.home-layout {
    display: grid;
    grid-template-columns: 1fr 310px;
    gap: 24px;
    align-items: start;
}
.hero-banner {
    background: linear-gradient(135deg, #bae6fd 0%, #7dd3fc 45%, #38bdf8 100%);
    border-radius: 28px;
    padding: 28px 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 14px 30px rgba(2, 132, 199, 0.14);
    margin-bottom: 24px;
}
.hero-content {
    max-width: 58%;
    z-index: 2;
}
.hero-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(255, 255, 255, 0.85);
    color: #0369a1;
    padding: 5px 14px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 800;
    margin-bottom: 12px;
}
.hero-content h2 {
    font-size: 28px;
    line-height: 1.25;
    margin: 0 0 8px;
    color: #0f172a;
}
.hero-content h2 span {
    color: #0066ff;
}
.hero-content p {
    margin: 0 0 18px;
    color: #1e3a8a;
    font-size: 15px;
    font-weight: 600;
}
.hero-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: #0077ff;
    color: #ffffff;
    text-decoration: none;
    padding: 13px 26px;
    border-radius: 99px;
    font-weight: 800;
    font-size: 16px;
    box-shadow: 0 8px 20px rgba(0, 119, 255, 0.32);
    transition: transform .15s, background .15s;
}
.hero-btn:hover {
    background: #005ce6;
    transform: translateY(-2px);
}
.hero-mascot {
    width: 210px;
    height: 185px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    z-index: 2;
}
.hero-mascot img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    filter: drop-shadow(0 12px 18px rgba(15, 23, 42, 0.18));
}
.mascot-placeholder {
    width: 100%;
    height: 100%;
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.55);
    border: 2px dashed rgba(2, 132, 199, 0.45);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 12px;
    text-align: center;
    color: #0369a1;
    font-size: 12px;
    font-weight: 700;
}

.sec-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 0 0 12px;
}
.sec-head h3 { margin: 0; font-size: 18px; }
.sec-head a { color: #0284c7; text-decoration: none; font-size: 14px; font-weight: 700; }

/* Continue Learning Card */
.continue-card {
    background: #eff6ff;
    border: 1px solid #dbeafe;
    border-radius: 24px;
    padding: 18px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 24px;
}
.continue-thumb {
    width: 84px;
    height: 68px;
    border-radius: 16px;
    background: linear-gradient(135deg, #0284c7, #38bdf8);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    font-weight: 800;
    flex-shrink: 0;
}
.continue-info { flex: 1; min-width: 0; }
.continue-info h4 { margin: 0 0 2px; font-size: 17px; color: #0f172a; }
.continue-info .sub { font-size: 13px; color: #475569; margin-bottom: 8px; }
.prog-row { display: flex; align-items: center; gap: 10px; }
.prog-row .bar { flex: 1; margin: 0; background: #dbeafe; }
.prog-row span { font-size: 13px; font-weight: 800; color: #0284c7; }

/* Build Your Skills (4 Pastel Cards) */
.skills-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 24px;
}
.skill-card {
    border-radius: 20px;
    padding: 16px;
    text-decoration: none;
    color: #0f172a;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 120px;
    transition: transform .15s, box-shadow .15s;
    border: 1px solid transparent;
}
.skill-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 20px rgba(15, 23, 42, 0.06);
}
.skill-card.purple { background: #f3e8ff; border-color: #e9d5ff; }
.skill-card.pink   { background: #ffe4e6; border-color: #fecdd3; }
.skill-card.green  { background: #dcfce7; border-color: #bbf7d0; }
.skill-card.amber  { background: #fef3c7; border-color: #fde68a; }
.skill-ico {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    color: #fff;
    margin-bottom: 10px;
}
.skill-card.purple .skill-ico { background: #9333ea; }
.skill-card.pink .skill-ico   { background: #e11d48; }
.skill-card.green .skill-ico  { background: #16a34a; }
.skill-card.amber .skill-ico  { background: #d97706; }
.skill-card strong { display: block; font-size: 14px; line-height: 1.3; }
.skill-card small { font-size: 12px; color: #475569; margin-top: 4px; display: block; }

/* Units Strip */
.unit-pills {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}
.unit-pill {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    padding: 14px;
    text-decoration: none;
    color: inherit;
    display: flex;
    align-items: center;
    gap: 12px;
    transition: border-color .15s, transform .15s;
}
.unit-pill:hover { border-color: #38bdf8; transform: translateY(-2px); }
.unit-badge {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: #e0f2fe;
    color: #0284c7;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 14px;
    flex-shrink: 0;
}

/* Right Column Widgets */
.right-col { display: flex; flex-direction: column; gap: 20px; }
.widget-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 24px;
    padding: 20px;
    box-shadow: 0 10px 25px rgba(15, 23, 42, 0.04);
}
.goal-wrap {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-top: 10px;
}
.goal-ring {
    width: 96px;
    height: 96px;
    border-radius: 50%;
    background: conic-gradient(#0077ff <?= $goalPct * 3.6 ?>deg, #e2e8f0 0deg);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.goal-ring-inner {
    width: 76px;
    height: 76px;
    border-radius: 50%;
    background: #ffffff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    line-height: 1.1;
}
.goal-ring-inner strong { font-size: 16px; color: #0f172a; }
.goal-ring-inner span { font-size: 11px; color: #64748b; }

.lb-list { list-style: none; margin: 12px 0 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.lb-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 12px;
    border-radius: 14px;
    background: #f8fafc;
    font-size: 14px;
}
.lb-item.me {
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    font-weight: 800;
}
.lb-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
.lb-rank {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 12px;
    background: #e2e8f0;
    color: #475569;
    flex-shrink: 0;
}
.lb-rank.r1 { background: #fef3c7; color: #d97706; }
.lb-rank.r2 { background: #f1f5f9; color: #334155; }
.lb-rank.r3 { background: #ffedd5; color: #c2410c; }
.lb-ava {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    object-fit: cover;
    background: #dbeafe;
    color: #1d4ed8;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 13px;
    flex-shrink: 0;
}
.lb-name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 125px;
}
.lb-xp { font-weight: 800; color: #0284c7; font-size: 13px; flex-shrink: 0; }

@media (max-width: 1100px) {
    .home-layout { grid-template-columns: 1fr; }
    .skills-grid { grid-template-columns: repeat(2, 1fr); }
    .unit-pills { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .hero-banner { flex-direction: column; text-align: center; }
    .hero-content { max-width: 100%; }
    .continue-card { flex-direction: column; text-align: center; }
}
</style>

<div class="home-layout">
    <!-- คอลัมน์กลาง: แบนเนอร์, ความก้าวหน้า, และ 4 ขั้นตอนการเรียนรู้ -->
    <div>
        <section class="hero-banner">
            <div class="hero-content">
                <span class="hero-chip">🎯 ภารกิจการเรียนรู้ Generative AI</span>
                <h2>สวัสดี,<br><span><?= h($u['user_name']) ?>! 👋</span></h2>
                <p>
                    <?php if (!$preDone): ?>
                        ขั้นตอนแรก: ทำแบบทดสอบก่อนเรียน (Pre-test 10 ข้อ) เพื่อปลดล็อกด่านที่ 1
                    <?php elseif ($resume): ?>
                        กำลังเรียน: <?= h($resume['unit_name']) ?> (ผ่านเกณฑ์ 80% เพื่อปลดล็อกด่านถัดไป)
                    <?php elseif ($doneTasks < $totalTasks): ?>
                        ภารกิจถัดไป: ส่งงานที่ได้รับมอบหมายให้ครบ (ส่งแล้ว <?= $doneTasks ?>/<?= $totalTasks ?> งาน)
                    <?php else: ?>
                        🎉 ยินดีด้วย! คุณเรียนและส่งงานครบแล้ว เข้าทำแบบทดสอบหลังเรียนได้ทันที
                    <?php endif; ?>
                </p>

                <?php if (!$preDone): ?>
                    <a class="hero-btn" href="quizzes.php?id=<?= (int)($quizzes[1]['ac_id'] ?? 1) ?>">เริ่มสอบก่อนเรียน &rarr;</a>
                <?php elseif ($resume): ?>
                    <a class="hero-btn" href="lesson.php?id=<?= (int)$resume['unit_id'] ?>">เรียนต่อด่านนี้ &rarr;</a>
                <?php elseif ($doneTasks < $totalTasks): ?>
                    <a class="hero-btn" href="practice.php">ไปหน้าส่งงาน &rarr;</a>
                <?php else: ?>
                    <a class="hero-btn" href="quizzes.php">ทำแบบทดสอบหลังเรียน &rarr;</a>
                <?php endif; ?>
            </div>

            <div class="hero-mascot">
                <?php if ($mascotFile !== ''): ?>
                    <img src="<?= h($mascotFile) ?>" alt="Mascot">
                <?php else: ?>
                    <div class="mascot-placeholder">
                        <div style="font-size:38px;margin-bottom:4px">🤖</div>
                        <div>วางรูปของคุณที่<br><code>uploads/mascot.png</code></div>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <div class="sec-head">
            <h3>Continue Learning (ความก้าวหน้า 3 ด่านหลัก)</h3>
            <a href="lessons.php">ดูแผนที่ทั้งหมด &rarr;</a>
        </div>

        <section class="continue-card">
            <div class="continue-thumb">AI</div>
            <div class="continue-info">
                <h4><?= $resume ? h($resume['unit_name']) : 'บทเรียนคอมพิวเตอร์ช่วยสอน เรื่อง Generative AI' ?></h4>
                <div class="sub">ผ่านแล้ว <?= $doneAll ?> จาก <?= $totalAll ?> ด่านการเรียนรู้</div>
                <div class="prog-row">
                    <div class="bar"><i style="width:<?= $pctAll ?>%"></i></div>
                    <span><?= $pctAll ?>%</span>
                </div>
            </div>
            <div>
                <a class="btn" href="<?= $resume ? 'lesson.php?id=' . (int)$resume['unit_id'] : 'lessons.php' ?>">
                    ▶ <?= $resume ? 'เริ่มเรียน' : 'เปิดด่าน' ?>
                </a>
            </div>
        </section>

        <div class="sec-head">
            <h3>ขั้นตอนการเรียนรู้ (4 ภารกิจหลัก)</h3>
        </div>

        <div class="skills-grid">
            <a class="skill-card purple" href="quizzes.php?id=<?= (int)($quizzes[1]['ac_id'] ?? 1) ?>">
                <span class="skill-ico">📝</span>
                <div>
                    <strong>1. สอบก่อนเรียน</strong>
                    <small><?= $preDone ? 'ทำแล้ว (' . (int)$quizzes[1]['score'] . '/10)' : 'Pre-test 10 ข้อ' ?> &rarr;</small>
                </div>
            </a>

            <a class="skill-card pink" href="lessons.php">
                <span class="skill-ico">🗺️</span>
                <div>
                    <strong>2. เรียนสไลด์ 3 ด่าน</strong>
                    <small>ผ่านแล้ว <?= $doneAll ?>/<?= $totalAll ?> ด่าน &rarr;</small>
                </div>
            </a>

            <a class="skill-card green" href="practice.php">
                <span class="skill-ico">💡</span>
                <div>
                    <strong>3. ส่งชิ้นงาน Prompt</strong>
                    <small>ส่งแล้ว <?= $doneTasks ?>/<?= $totalTasks ?> งาน &rarr;</small>
                </div>
            </a>

            <a class="skill-card amber" href="quizzes.php?id=<?= (int)($quizzes[4]['ac_id'] ?? 7) ?>">
                <span class="skill-ico">🏆</span>
                <div>
                    <strong>4. สอบหลังเรียน</strong>
                    <small><?= $postDone ? 'ทำแล้ว (' . (int)$quizzes[4]['score'] . '/10)' : 'Post-test 10 ข้อ' ?> &rarr;</small>
                </div>
            </a>
        </div>

        <div class="sec-head">
            <h3>หน่วยการเรียนรู้ทั้ง 3 ด่าน</h3>
            <a href="lessons.php">เปิดดูทั้งหมด &rarr;</a>
        </div>

        <div class="unit-pills">
            <?php foreach ($lessons as $l): ?>
                <a class="unit-pill" href="<?= (!$preDone || $l['locked']) ? 'lessons.php' : 'lesson.php?id=' . (int)$l['unit_id'] ?>">
                    <span class="unit-badge">U<?= (int)$l['unit_id'] ?></span>
                    <div style="min-width:0">
                        <strong style="display:block;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= h($l['unit_name']) ?></strong>
                        <div style="margin-top:4px"><?= lesson_status_tag($l['st'], $l['locked'], $preDone) ?></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- คอลัมน์ขวา: เป้าหมายการเรียน & Leaderboard 5 อันดับแรก -->
    <aside class="right-col">
        <section class="widget-card">
            <h3 style="font-size:16px;margin:0">ความสำเร็จภารกิจของคุณ</h3>
            <div class="goal-wrap">
                <div class="goal-ring">
                    <div class="goal-ring-inner">
                        <span>🔥</span>
                        <strong><?= $doneGoalSteps ?>/<?= $totalGoalSteps ?></strong>
                        <span>ภารกิจ</span>
                    </div>
                </div>
                <div>
                    <strong style="font-size:15px;color:#0f172a">
                        <?= $goalPct >= 100 ? 'ยอดเยี่ยมมาก! 🎉' : 'สู้ต่อไป! 🚀' ?>
                    </strong>
                    <p class="muted" style="margin:4px 0 0;font-size:13px">
                        ทำภารกิจสำเร็จไปแล้ว <?= $goalPct ?>% ของบทเรียนทั้งหมด
                    </p>
                </div>
            </div>
        </section>

        <section class="widget-card">
            <div class="row" style="margin-bottom:6px">
                <h3 style="font-size:16px;margin:0">🏆 Leaderboard (Top 5)</h3>
                <span class="tag">XP สูงสุด</span>
            </div>

            <?php if (!$lbRows): ?>
                <p class="empty" style="padding:12px">ยังไม่มีข้อมูลคะแนน</p>
            <?php else: ?>
                <ul class="lb-list">
                <?php foreach ($lbRows as $idx => $r):
                    $rank = $idx + 1;
                    $isMe = ((int)$r['user_id'] === $uid);
                    $ava = user_avatar_url((int)$r['user_id']);
                    $ini = mb_substr(trim((string)$r['user_name']), 0, 1) ?: 'น';
                    $rClass = $rank === 1 ? 'r1' : ($rank === 2 ? 'r2' : ($rank === 3 ? 'r3' : ''));
                ?>
                    <li class="lb-item <?= $isMe ? 'me' : '' ?>">
                        <div class="lb-left">
                            <span class="lb-rank <?= $rClass ?>"><?= $rank ?></span>
                            <?php if ($ava): ?>
                                <img src="<?= h($ava) ?>" alt="" class="lb-ava">
                            <?php else: ?>
                                <span class="lb-ava"><?= h($ini) ?></span>
                            <?php endif; ?>
                            <span class="lb-name">
                                <?= h($r['user_name']) ?><?= $isMe ? ' (คุณ)' : '' ?>
                            </span>
                        </div>
                        <span class="lb-xp">⭐ <?= number_format((int)$r['xp']) ?></span>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="widget-card" style="background:linear-gradient(135deg,#e0f2fe,#bae6fd);border-color:#7dd3fc">
            <div style="display:flex;align-items:center;gap:12px">
                <div style="font-size:34px">🎁</div>
                <div>
                    <strong style="font-size:14px;color:#0c4a6e">แบบประเมินความพึงพอใจ</strong>
                    <p style="margin:2px 0 8px;font-size:12px;color:#0369a1">ปลดล็อกเมื่อทำแบบทดสอบหลังเรียนเสร็จสิ้น</p>
                    <a href="satisfaction.php" style="font-size:13px;font-weight:800;color:#0284c7;text-decoration:none">ไปหน้าประเมิน &rarr;</a>
                </div>
            </div>
        </section>
    </aside>
</div>

<?php student_end(); ?>