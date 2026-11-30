<?php
require_once __DIR__ . '/lesson_lib.php';

$u = student_user();
$uid = (int)$u['user_id'];
$conn = db();
$id = (int)($_GET['id'] ?? 0);

if (!has_done_pretest($conn, $uid)) {
    notice(
        '📝 กรุณาทำแบบทดสอบก่อนเรียนก่อน',
        'นักเรียนต้องทำแบบทดสอบวัดผลสัมฤทธิ์ก่อนเรียน (Pre-test 10 ข้อ) ให้เรียบร้อยก่อน จึงจะสามารถเข้าเรียนด่านที่ 1 ได้',
        'quizzes.php?id=1'
    );
}

$list = lesson_list($conn, $uid);
$idx = null;
foreach ($list as $i => $l) {
    if ((int)$l['unit_id'] === $id) {
        $idx = $i;
        break;
    }
}

if ($idx === null) {
    notice('ไม่พบด่านบทเรียน', 'กรุณาเลือกด่านบทเรียนจากแผนที่', 'lessons.php');
}

$cur = $list[$idx];
if ($cur['locked']) {
    notice('🔒 ด่านนี้ยังล็อกอยู่', 'กรุณาทำแบบฝึกหัดท้ายด่านก่อนหน้าให้ผ่านเกณฑ์ 80% ก่อน จึงจะปลดล็อกด่านนี้ได้', 'lessons.php');
}

$slides = json_decode($cur['unit_detail'] ?? '[]', true);
if (!is_array($slides) || !$slides) {
    $slides = [['slide_no' => 1, 'type' => 'content', 'badge' => 'เนื้อหาหลัก', 'title' => $cur['unit_name'], 'html' => $cur['unit_detail']]];
}

// ตรวจสอบไฟล์เสียงประจำแต่ละสไลด์ (รองรับ .mp3, .wav, .ogg, .m4a ในโฟลเดอร์ uploads/audio/)
foreach ($slides as $i => $s) {
    $slideNo = (int)($s['slide_no'] ?? ($i + 1));
    $audioUrl = '';
    if (!empty($s['audio']) && is_file(__DIR__ . '/' . $s['audio'])) {
        $audioUrl = $s['audio'] . '?v=' . filemtime(__DIR__ . '/' . $s['audio']);
    } else {
        $audioInfo = slide_audio_info($id, $slideNo);
        if ($audioInfo !== null) {
            $audioUrl = $audioInfo['url'];
        }
    }
    $slides[$i]['_audio_url'] = $audioUrl;
}

$stmt = $conn->prepare('SELECT * FROM `activity` WHERE unit_id = ? AND type_score_id = 2 ORDER BY ac_id LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$quizAct = $stmt->get_result()->fetch_assoc();
$stmt->close();

$questions = $quizAct ? (json_decode($quizAct['ac_detail'] ?? '[]', true) ?: []) : [];
$needPercent = (int)($quizAct['ac_pass'] ?? 80);

$result = null;
$status = $cur['st'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $quizAct) {
    check_post();
    $given = (isset($_POST['q']) && is_array($_POST['q'])) ? $_POST['q'] : [];
    $right = 0;
    $detail = [];

    foreach ($questions as $n => $q) {
        $qNo = (int)($q['q_no'] ?? ($n + 1));
        $ansKey = $q['ans'] ?? ($q['correct_option'] ?? 'a');
        $chosen = $given[$qNo] ?? '';
        $ok = ($chosen !== '' && $chosen === $ansKey);
        if ($ok) $right++;
        $detail[$qNo] = ['chosen' => $chosen, 'ok' => $ok];
    }

    $total = count($questions);
    $percent = $total ? (int)round($right * 100 / $total) : 0;
    $passed = ($percent >= $needPercent);
    $statusStr = $passed ? 'ผ่าน' : 'ไม่ผ่าน';
    $ansJson = json_encode($given, JSON_UNESCAPED_UNICODE);
    $acId = (int)$quizAct['ac_id'];

    $stmt = $conn->prepare(
        'INSERT INTO `score` (ac_id, user_id, type_score_id, score, max_score, user_answer, score_status)
         VALUES (?, ?, 2, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iiiiss', $acId, $uid, $right, $total, $ansJson, $statusStr);
    $stmt->execute();
    $stmt->close();

    if ($passed) {
        $status = 'completed';
    }

    $result = [
        'right' => $right,
        'total' => $total,
        'percent' => $percent,
        'need' => $needPercent,
        'passed' => $passed,
        'detail' => $detail
    ];
}

// หากส่งคำตอบแล้ว หรือเคยผ่านด่านนี้แล้ว ให้เปิดกล่องแบบฝึกหัดท้ายด่านได้ทันที
$quizInitiallyOpen = ($result !== null || $status === 'completed');

$prev = $idx > 0 ? $list[$idx - 1] : null;
$next = $idx < count($list) - 1 ? $list[$idx + 1] : null;

student_start($u, $cur['unit_name'], 'lessons');
?>
<style>
.slide-player {
    background: #fff;
    border: 1px solid #dbeafe;
    border-radius: 26px;
    padding: 26px;
    margin-bottom: 22px;
    box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
}
/* แถบควบคุมเสียงบรรยาย (Voice Narration Bar) */
.voice-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 1px solid #bae6fd;
    border-radius: 18px;
    padding: 10px 16px;
    margin-bottom: 18px;
}
.voice-info {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    font-weight: 700;
    color: #0369a1;
}
.voice-wave {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    height: 16px;
}
.voice-wave i {
    display: inline-block;
    width: 3px;
    height: 6px;
    background: #0284c7;
    border-radius: 99px;
    transition: height .15s;
}
.voice-bar.speaking .voice-wave i:nth-child(1) { animation: vwave .6s infinite ease-in-out; }
.voice-bar.speaking .voice-wave i:nth-child(2) { animation: vwave .6s .15s infinite ease-in-out; }
.voice-bar.speaking .voice-wave i:nth-child(3) { animation: vwave .6s .3s infinite ease-in-out; }
@keyframes vwave {
    0%, 100% { height: 5px; }
    50% { height: 16px; }
}
.voice-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.v-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #ffffff;
    color: #0284c7;
    border: 1px solid #7dd3fc;
    border-radius: 99px;
    padding: 7px 14px;
    font: inherit;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
    transition: all .15s;
}
.v-btn:hover {
    background: #0284c7;
    color: #ffffff;
    border-color: #0284c7;
}
.v-btn.primary {
    background: #0077ff;
    color: #ffffff;
    border-color: #0077ff;
}
.v-btn.primary:hover {
    background: #005ce6;
}
.v-btn.muted-on {
    background: #fee2e2;
    color: #dc2626;
    border-color: #fca5a5;
}

.slide-dots { display: flex; gap: 8px; margin-bottom: 18px; }
.slide-dot { flex: 1; height: 10px; border-radius: 99px; background: #e2e8f0; transition: background .2s; }
.slide-dot.active { background: #0077ff; }
.slide-dot.done { background: #10b981; }
.slide-card { display: none; }
.slide-card.active { display: block; }
.key-box { background: #eff6ff; border-left: 5px solid #0077ff; padding: 14px 18px; border-radius: 14px; margin-top: 16px; font-weight: 600; }
.checkpoint-box { background: #fffbeb; border: 2px solid #f59e0b; border-radius: 18px; padding: 18px; margin-top: 12px; }
.opt-btn { display: block; width: 100%; text-align: left; margin: 8px 0; padding: 12px 16px; border: 2px solid #dbeafe; border-radius: 14px; background: #fff; font: inherit; cursor: pointer; transition: border-color .15s; }
.opt-btn:hover { border-color: #38bdf8; }
.opt-btn.correct { border-color: #10b981; background: #dcfce7; font-weight: 700; }
.opt-btn.wrong { border-color: #ef4444; background: #fee2e2; }
.quiz-lock-box { background: #f8fafc; border: 2px dashed #94a3b8; border-radius: 22px; padding: 28px 20px; text-align: center; margin-bottom: 18px; color: #475569; }
</style>

<p class="muted"><a href="lessons.php" style="color:#0284c7;text-decoration:none;font-weight:700">&larr; กลับแผนที่บทเรียน</a></p>
<div class="row" style="margin-bottom:14px">
    <h2 style="margin:0"><?= h($cur['unit_name']) ?></h2>
    <?= lesson_status_tag($status, false, true) ?>
</div>

<section class="slide-player">
    <div class="row" style="margin-bottom:10px">
        <strong id="slide-counter" style="color:#0284c7">สไลด์ที่ 1 / <?= count($slides) ?></strong>
        <span class="muted">อ่านสไลด์และตอบคำถามคั่นสไลด์ให้ครบทุกหน้าเพื่อปลดล็อกแบบฝึกหัดท้ายด่าน</span>
    </div>

    <div class="slide-dots">
        <?php foreach ($slides as $i => $s): ?>
            <div class="slide-dot <?= $i === 0 ? 'active' : '' ?>" data-idx="<?= $i ?>"></div>
        <?php endforeach; ?>
    </div>

    <!-- แถบเสียงบรรยายสไลด์ (Voice Narration) พร้อมปุ่มเปิด/ปิดเสียง -->
    <div class="voice-bar" id="voice-bar">
        <div class="voice-info">
            <span class="voice-wave" aria-hidden="true"><i></i><i></i><i></i></span>
            <span id="voice-status-text">🎧 เสียงบรรยายสไลด์พร้อมใช้งาน</span>
        </div>
        <div class="voice-controls">
            <button type="button" class="v-btn primary" id="btn-voice-play">
                ▶ ฟังเสียงบรรยาย
            </button>
            <button type="button" class="v-btn" id="btn-voice-mute" aria-pressed="false" title="เปิดหรือปิดเสียงบรรยาย">
                🔊 เปิดเสียงอยู่
            </button>
        </div>
    </div>

    <?php foreach ($slides as $i => $s):
        $isCheck = ($s['type'] ?? 'content') === 'checkpoint';
    ?>
        <div class="slide-card <?= $i === 0 ? 'active' : '' ?>"
             data-idx="<?= $i ?>"
             data-unlocked="<?= ($isCheck && !$quizInitiallyOpen) ? '0' : '1' ?>"
             data-audio="<?= h($s['_audio_url'] ?? '') ?>">
            <span class="tag" style="margin-bottom:10px"><?= h($s['badge'] ?? 'สไลด์การสอน') ?></span>
            <h3 class="slide-title" style="font-size:22px;margin:4px 0 14px"><?= h($s['title'] ?? '') ?></h3>

            <?php if ($isCheck): ?>
                <div class="checkpoint-box">
                    <p class="cp-question" style="font-weight:700;margin-top:0">❓ <?= h($s['question'] ?? '') ?></p>
                    <?php foreach (($s['options'] ?? []) as $k => $v): ?>
                        <button type="button" class="opt-btn"
                                data-key="<?= h($k) ?>"
                                data-correct="<?= h($s['correct'] ?? 'b') ?>"
                                data-exp="<?= h($s['explanation'] ?? 'ถูกต้อง!') ?>">
                            <strong><?= strtoupper(h($k)) ?>.</strong> <span class="opt-text"><?= h($v) ?></span>
                        </button>
                    <?php endforeach; ?>
                    <p class="cp-feedback muted" style="margin:10px 0 0">เลือกคำตอบที่ถูกต้องเพื่อเปิดสไลด์ถัดไป</p>
                </div>
            <?php else: ?>
                <div class="slide-body" style="font-size:17px;line-height:1.8"><?= $s['html'] ?? '' ?></div>
                <?php if (!empty($s['key_point'])): ?>
                    <div class="key-box">💡 <strong>สรุปจำง่าย:</strong> <span class="slide-keypoint"><?= h($s['key_point']) ?></span></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <div class="row" style="margin-top:22px;padding-top:16px;border-top:1px solid #e2e8f0">
        <button type="button" class="btn off" id="prev-slide" disabled>&larr; สไลด์ก่อนหน้า</button>
        <button type="button" class="btn" id="next-slide">สไลด์ถัดไป &rarr;</button>
    </div>
</section>

<div id="quiz-locked-banner" class="quiz-lock-box" style="<?= $quizInitiallyOpen ? 'display:none' : '' ?>">
    <div style="font-size:34px;margin-bottom:6px">🔒</div>
    <h3 style="margin:0 0 6px;color:#334155">แบบฝึกหัดท้ายด่านยังล็อกอยู่</h3>
    <p style="margin:0">กรุณากดศึกษาสไลด์ด้านบนและตอบคำถามคั่นสไลด์ให้ครบทั้ง <strong><?= count($slides) ?> หน้า</strong> ระบบจึงจะเปิดแบบฝึกหัดท้ายด่านให้ทำ</p>
</div>

<section class="card" id="unlock-quiz-section" style="margin-bottom:18px;border:2px solid #0077ff;<?= $quizInitiallyOpen ? '' : 'display:none' ?>">
    <h3>🏆 แบบฝึกหัดท้ายด่าน (เกณฑ์ผ่าน <?= $needPercent ?>%)</h3>
    <p class="muted" style="margin-top:-6px">ระบบสลับลำดับตัวเลือกอัตโนมัติ กรุณาอ่านโจทย์และตัวเลือกอย่างรอบคอบก่อนส่งคำตอบ</p>

    <?php if ($result): ?>
        <div class="demo" style="background:<?= $result['passed'] ? '#dcfce7' : '#fee2e2' ?>;color:<?= $result['passed'] ? '#14532d' : '#7f1d1d' ?>">
            <strong>ได้คะแนน <?= (int)$result['right'] ?>/<?= (int)$result['total'] ?> ข้อ (<?= (int)$result['percent'] ?>%)</strong>
            — <?= $result['passed'] ? '🎉 ยินดีด้วย! คุณผ่านเกณฑ์ของด่านนี้ และปลดล็อกด่านถัดไปเรียบร้อยแล้ว' : 'ยังไม่ถึงเกณฑ์ ' . $needPercent . '% ลองทบทวนเนื้อหาในสไลด์แล้วทำแบบฝึกหัดใหม่อีกครั้ง (ระบบได้สลับตัวเลือกใหม่แล้ว)' ?>
        </div>
    <?php endif; ?>

    <form method="post" action="lesson.php?id=<?= (int)$id ?>#unlock-quiz-section">
        <?php csrf_field(); ?>
        <?php
        $thaiLabels = ['ก', 'ข', 'ค', 'ง'];
        foreach ($questions as $n => $q):
            $qNo = (int)($q['q_no'] ?? ($n + 1));
            $optKeys = ['a', 'b', 'c', 'd'];
            shuffle($optKeys);
        ?>
            <fieldset style="border:1px solid #dbeafe;border-radius:16px;padding:16px;margin:0 0 16px">
                <legend style="font-weight:700;padding:0 8px">ข้อที่ <?= $n + 1 ?>: <?= h($q['stem']) ?></legend>
                <?php foreach ($optKeys as $posIdx => $o):
                    $optText = $q[$o] ?? ($q['option_' . $o] ?? '');
                    $thai = $thaiLabels[$posIdx] ?? '';
                ?>
                    <label style="display:block;margin:8px 0;padding:8px 12px;border-radius:10px;background:#f8fafc;cursor:pointer">
                        <input type="radio" style="width:auto" name="q[<?= $qNo ?>]" value="<?= h($o) ?>" required>
                        <strong><?= h($thai) ?>.</strong> <?= h($optText) ?>
                    </label>
                <?php endforeach; ?>
                <?php if ($result && $result['passed'] && !empty($q['explanation'])): ?>
                    <div class="muted" style="margin-top:6px">💡 <?= h($q['explanation']) ?></div>
                <?php endif; ?>
            </fieldset>
        <?php endforeach; ?>
        <button class="btn" type="submit">🚀 ส่งคำตอบแบบฝึกหัดท้ายด่าน</button>
    </form>
</section>

<div class="row">
    <?php if ($prev): ?>
        <a class="btn" href="lesson.php?id=<?= (int)$prev['unit_id'] ?>">&larr; ด่านก่อนหน้า</a>
    <?php else: ?>
        <span class="btn off">&larr; ด่านแรกสุด</span>
    <?php endif; ?>

    <?php if (!$next): ?>
        <?php if ($status === 'completed'): ?>
            <a class="btn" style="background:#059669" href="practice.php">ไปส่งชิ้นงาน Prompt &rarr;</a>
        <?php else: ?>
            <span class="btn off">🔒 ต้องผ่านด่านที่ 3 ก่อน</span>
        <?php endif; ?>
    <?php elseif ($status === 'completed'): ?>
        <a class="btn" style="background:#059669" href="lesson.php?id=<?= (int)$next['unit_id'] ?>">ไปด่านถัดไป (<?= h($next['unit_name']) ?>) &rarr;</a>
    <?php else: ?>
        <span class="btn off">🔒 ด่านถัดไป (ต้องผ่านด่านนี้ 80% ก่อน)</span>
    <?php endif; ?>
</div>

<script>
(() => {
    const cards = [...document.querySelectorAll('.slide-card')];
    const dots = [...document.querySelectorAll('.slide-dot')];
    const prevBtn = document.getElementById('prev-slide');
    const nextBtn = document.getElementById('next-slide');
    const counter = document.getElementById('slide-counter');
    const quizBox = document.getElementById('unlock-quiz-section');
    const lockBanner = document.getElementById('quiz-locked-banner');

    // ตัวแปรควบคุมเสียงบรรยาย
    const voiceBar = document.getElementById('voice-bar');
    const statusText = document.getElementById('voice-status-text');
    const playBtn = document.getElementById('btn-voice-play');
    const muteBtn = document.getElementById('btn-voice-mute');

    let cur = 0;
    let isMuted = localStorage.getItem('ai_cai_muted') === '1';
    let isSpeaking = false;
    let audioPlayer = new Audio();
    const hasTTS = 'speechSynthesis' in window;

    function unlockQuizSection() {
        if (lockBanner) lockBanner.style.display = 'none';
        if (quizBox) quizBox.style.display = 'block';
    }

    // ดึงข้อความในสไลด์ปัจจุบันมาอ่านออกเสียง
    function getSlideNarrationText(card) {
        const parts = [];
        const title = card.querySelector('.slide-title');
        if (title) parts.push(title.innerText.trim());

        const body = card.querySelector('.slide-body');
        if (body) parts.push(body.innerText.replace(/\s+/g, ' ').trim());

        const keypoint = card.querySelector('.slide-keypoint');
        if (keypoint) parts.push('สรุปจำง่าย: ' + keypoint.innerText.trim());

        const cpQ = card.querySelector('.cp-question');
        if (cpQ) {
            parts.push('คำถามคั่นสไลด์: ' + cpQ.innerText.replace('❓', '').trim());
            card.querySelectorAll('.opt-btn').forEach(btn => {
                parts.push(btn.innerText.trim());
            });
        }
        return parts.join('. ');
    }

    function updateVoiceUI() {
        if (isMuted) {
            muteBtn.innerHTML = '🔇 ปิดเสียงอยู่';
            muteBtn.classList.add('muted-on');
            muteBtn.setAttribute('aria-pressed', 'true');
            playBtn.innerHTML = '▶ ฟังเสียงบรรยาย';
            statusText.textContent = '🔇 ปิดเสียงบรรยายอยู่ (กดปุ่มเพื่อเปิดเสียง)';
            voiceBar.classList.remove('speaking');
        } else {
            muteBtn.innerHTML = '🔊 เปิดเสียงอยู่';
            muteBtn.classList.remove('muted-on');
            muteBtn.setAttribute('aria-pressed', 'false');
            if (isSpeaking) {
                playBtn.innerHTML = '⏹ หยุดฟัง';
                statusText.textContent = '🔊 กำลังเล่นเสียงบรรยายสไลด์ที่ ' + (cur + 1) + '...';
                voiceBar.classList.add('speaking');
            } else {
                playBtn.innerHTML = '▶ ฟังเสียงบรรยาย';
                statusText.textContent = '🎧 กดปุ่ม ▶ เพื่อฟังเสียงบรรยายสไลด์นี้';
                voiceBar.classList.remove('speaking');
            }
        }
    }

    function stopNarration() {
        if (hasTTS) {
            window.speechSynthesis.cancel();
        }
        if (!audioPlayer.paused) {
            audioPlayer.pause();
            audioPlayer.currentTime = 0;
        }
        isSpeaking = false;
        updateVoiceUI();
    }

    function startNarration() {
        if (isMuted) {
            // ถ้าผู้ใช้ตั้งใจกดปุ่ม "ฟังเสียงบรรยาย" ตอนปิดเสียงอยู่ ให้เปิดเสียงให้อัตโนมัติ
            isMuted = false;
            localStorage.setItem('ai_cai_muted', '0');
        }

        stopNarration();
        const card = cards[cur];
        const customAudio = card.getAttribute('data-audio');

        // 1. หากมีไฟล์ MP3 ประจำสไลด์ ให้เล่นไฟล์ MP3 ก่อน
        if (customAudio) {
            audioPlayer.src = customAudio;
            audioPlayer.muted = isMuted;
            isSpeaking = true;
            updateVoiceUI();
            audioPlayer.play().catch(() => {
                isSpeaking = false;
                updateVoiceUI();
            });
            audioPlayer.onended = () => {
                isSpeaking = false;
                updateVoiceUI();
            };
            return;
        }

        // 2. หากไม่มีไฟล์ MP3 ให้ใช้ระบบสังเคราะห์เสียงภาษาไทย (Web Speech API)
        if (!hasTTS) {
            statusText.textContent = '⚠️ เบราว์เซอร์ของคุณไม่รองรับระบบอ่านออกเสียงอัตโนมัติ';
            return;
        }

        const text = getSlideNarrationText(card);
        if (!text) return;

        const utter = new SpeechSynthesisUtterance(text);
        utter.lang = 'th-TH';
        utter.rate = 1.0;

        const voices = window.speechSynthesis.getVoices();
        const thVoice = voices.find(v => v.lang && v.lang.toLowerCase().includes('th'));
        if (thVoice) utter.voice = thVoice;

        utter.onstart = () => {
            isSpeaking = true;
            updateVoiceUI();
        };
        utter.onend = () => {
            isSpeaking = false;
            updateVoiceUI();
        };
        utter.onerror = () => {
            isSpeaking = false;
            updateVoiceUI();
        };

        window.speechSynthesis.speak(utter);
    }

    playBtn.addEventListener('click', () => {
        if (isSpeaking) {
            stopNarration();
        } else {
            startNarration();
        }
    });

    muteBtn.addEventListener('click', () => {
        isMuted = !isMuted;
        localStorage.setItem('ai_cai_muted', isMuted ? '1' : '0');
        if (isMuted) {
            stopNarration();
        } else {
            startNarration();
        }
        updateVoiceUI();
    });

    function render(autoSpeak = false) {
        cards.forEach((c, i) => c.classList.toggle('active', i === cur));
        dots.forEach((d, i) => {
            d.classList.toggle('active', i === cur);
            if (i < cur) d.classList.add('done');
        });
        counter.textContent = 'สไลด์ที่ ' + (cur + 1) + ' / ' + cards.length;
        prevBtn.disabled = cur === 0;
        prevBtn.classList.toggle('off', cur === 0);

        const unlocked = cards[cur].getAttribute('data-unlocked') === '1';

        if (cur === cards.length - 1 && unlocked) {
            dots[cur].classList.add('done');
            unlockQuizSection();
        }

        nextBtn.textContent = cur === cards.length - 1
            ? (unlocked ? 'ลงไปทำแบบฝึกหัดท้ายด่าน ↓' : '🔒 ตอบคำถามคั่นสไลด์ก่อน')
            : (unlocked ? 'สไลด์ถัดไป →' : '🔒 ตอบคำถามคั่นสไลด์ก่อน');
        nextBtn.disabled = !unlocked;
        nextBtn.classList.toggle('off', !unlocked);

        stopNarration();
        if (autoSpeak && !isMuted) {
            startNarration();
        }
    }

    prevBtn.addEventListener('click', () => {
        if (cur > 0) {
            cur--;
            render(true);
        }
    });

    nextBtn.addEventListener('click', () => {
        if (cards[cur].getAttribute('data-unlocked') !== '1') return;
        if (cur < cards.length - 1) {
            cur++;
            render(true);
        } else {
            stopNarration();
            unlockQuizSection();
            quizBox.scrollIntoView({behavior: 'smooth'});
        }
    });

    document.querySelectorAll('.opt-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const box = btn.closest('.checkpoint-box');
            const card = btn.closest('.slide-card');
            const chosen = btn.getAttribute('data-key');
            const correct = btn.getAttribute('data-correct');
            const exp = btn.getAttribute('data-exp');
            const fb = box.querySelector('.cp-feedback');
            box.querySelectorAll('.opt-btn').forEach(b => b.classList.remove('correct', 'wrong'));
            if (chosen === correct) {
                btn.classList.add('correct');
                fb.textContent = '✅ ' + exp;
                card.setAttribute('data-unlocked', '1');
                render(false);
            } else {
                btn.classList.add('wrong');
                fb.textContent = '❌ ยังไม่ถูกต้อง ลองอ่านทวนแล้วเลือกใหม่อีกครั้ง!';
            }
        });
    });

    // หยุดเสียงทันทีเมื่อผู้ใช้เปลี่ยนหน้าหรือปิดแท็บ
    window.addEventListener('beforeunload', stopNarration);
    if (hasTTS) {
        window.speechSynthesis.onvoiceschanged = () => {};
    }

    render(false);
    updateVoiceUI();
})();
</script>
<?php student_end(); ?>