<?php
require_once __DIR__ . '/app.php';

if (!function_exists('user_avatar_url')) {
    function user_avatar_url(int $uid): ?string {
        $dir = __DIR__ . '/uploads/avatars';
        foreach (['jpg', 'png', 'webp'] as $ext) {
            $file = $dir . '/user_' . $uid . '.' . $ext;
            if (is_file($file)) {
                return 'uploads/avatars/user_' . $uid . '.' . $ext . '?v=' . filemtime($file);
            }
        }
        return null;
    }
}

if (!function_exists('student_total_xp')) {
    function student_total_xp($connOrUid = null, $userId = null): int {
        if ($connOrUid instanceof mysqli) {
            $conn = $connOrUid;
            $uid = (int)$userId;
        } else {
            $conn = db();
            $uid = (int)($connOrUid ?? ($_SESSION['user_id'] ?? 0));
        }

        if ($uid <= 0) {
            return 0;
        }

        try {
            $stmt = $conn->prepare(
                "SELECT ac_id,
                        MAX(score) AS best_score,
                        MAX(CASE WHEN score_status = 'ผ่าน' THEN 1 ELSE 0 END) AS is_passed
                 FROM `score`
                 WHERE user_id = ?
                 GROUP BY ac_id"
            );
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $xp = 0;
            foreach ($rows as $r) {
                $xp += ((int)($r['best_score'] ?? 0)) * 5;
                if ((int)($r['is_passed'] ?? 0) === 1) {
                    $xp += 50;
                }
            }
            return $xp;
        } catch (Throwable $e) {
            error_log($e->getMessage());
            return 0;
        }
    }
}

function student_user() {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    $conn = db();

    try {
        $stmt = $conn->prepare(
            'SELECT u.user_id, u.user_name, u.user_class, u.email, u.username, u.role_id, r.role_name
             FROM `user` u
             JOIN `role` r ON u.role_id = r.role_id
             WHERE u.user_id = ?'
        );
        $stmt->bind_param('i', $_SESSION['user_id']);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        http_response_code(503);
        notice('ระบบยังไม่พร้อม', 'กรุณาลองใหม่อีกครั้ง', 'login.php');
    }

    if (!$u) {
        unset($_SESSION['user_id']);
        notice('ไม่มีสิทธิ์เข้าใช้งาน', 'กรุณาติดต่อผู้ดูแลระบบ', 'login.php');
    }

    $sId = (int)($u['role_id'] ?? 0);
    $sName = (string)($u['role_name'] ?? '');
    if (!in_array($sName, ['นักเรียน', 'student'], true) && $sId !== 3) {
        header('Location: dashboard.php');
        exit;
    }

    $u['total_xp'] = student_total_xp($conn, (int)$u['user_id']);
    return $u;
}

function student_start($u, $title, $active) {
    $menu = [
        'home'     => ['student_home.php', '🏠', 'หน้าหลักภารกิจ'],
        'lessons'  => ['lessons.php',      '📖', 'แผนที่บทเรียน (3 ด่าน)'],
        'practice' => ['practice.php',     '✏️', 'งานที่ได้รับมอบหมาย'],
        'quiz'     => ['quizzes.php',      '🏆', 'สอบก่อน–หลังเรียน'],
        'progress' => ['progress.php',     '📊', 'ผลคะแนนของฉัน'],
        'profile'  => ['profile.php',      '⚙️', 'ตั้งค่าโปรไฟล์'],
    ];
    $xp = (int)($u['total_xp'] ?? 0);
    [$rankName, $rankColor, $rankBg] = student_rank_title($xp);
    $avatarUrl = user_avatar_url((int)$u['user_id']);
    $initial = mb_substr(trim((string)$u['user_name']), 0, 1) ?: 'น';
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> | ห้องเรียน AI</title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: 'Sarabun', sans-serif;
    color: #1e293b;
    background: #eef4fc;
    line-height: 1.65;
    min-height: 100vh;
}
.app-shell {
    display: flex;
    min-height: 100vh;
    max-width: 1480px;
    margin: 0 auto;
    background: #f8fafc;
    box-shadow: 0 0 50px rgba(15, 23, 42, 0.06);
}
/* Left Sidebar (Lingora Style) */
.sidebar {
    width: 265px;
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
    font-size: 19px;
    font-weight: 800;
    box-shadow: 0 8px 18px rgba(0, 119, 255, 0.25);
    flex-shrink: 0;
}
.brand h1 {
    margin: 0;
    font-size: 19px;
    color: #0f172a;
    font-weight: 800;
    line-height: 1.2;
}
.brand p {
    margin: 2px 0 0;
    color: #64748b;
    font-size: 12px;
}
nav.side-menu {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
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
    transition: all .18s ease;
}
nav.side-menu a .m-ico {
    font-size: 18px;
    width: 24px;
    text-align: center;
}
nav.side-menu a:hover {
    background: #f1f5f9;
    color: #0284c7;
}
nav.side-menu a.active {
    background: #e0f2fe;
    color: #0284c7;
}
.side-promo {
    background: linear-gradient(180deg, #eff6ff 0%, #dbeafe 100%);
    border: 1px solid #bfdbfe;
    border-radius: 20px;
    padding: 16px;
    text-align: center;
    margin: 20px 0 14px;
}
.side-promo .crown {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: #fef3c7;
    color: #d97706;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 6px;
}
.side-promo strong {
    display: block;
    font-size: 14px;
    color: #1e3a8a;
}
.side-promo p {
    margin: 4px 0 10px;
    font-size: 12px;
    color: #475569;
    line-height: 1.4;
}
.side-user {
    border-top: 1px solid #f1f5f9;
    padding-top: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.avatar-link {
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: inherit;
    padding: 4px;
    border-radius: 12px;
    transition: background .15s;
    min-width: 0;
    flex: 1;
}
.avatar-link:hover { background: #f1f5f9; }
.avatar-circle {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #38bdf8;
    background: #e0f2fe;
    color: #0284c7;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 16px;
    flex-shrink: 0;
}
.u-meta { min-width: 0; }
.u-meta strong {
    display: block;
    font-size: 14px;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.u-meta .code {
    color: #64748b;
    font-size: 12px;
}
.logout-btn {
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #64748b;
    padding: 8px 10px;
    border-radius: 10px;
    cursor: pointer;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    transition: all .15s;
}
.logout-btn:hover {
    background: #fee2e2;
    color: #dc2626;
    border-color: #fecaca;
}

/* Main Workspace */
.workspace {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.topbar {
    background: #f8fafc;
    padding: 18px 32px 10px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.search-pill {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    padding: 9px 18px;
    color: #64748b;
    font-size: 14px;
    min-width: 280px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.02);
}
.stat-pills {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.xp-pill {
    background: #ffffff;
    color: #0f172a;
    border: 1px solid #e2e8f0;
    padding: 7px 14px;
    border-radius: 99px;
    font-weight: 800;
    font-size: 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
}
.lvl-pill {
    background: <?= h($rankBg) ?>;
    color: <?= h($rankColor) ?>;
    padding: 7px 14px;
    border-radius: 99px;
    font-weight: 800;
    font-size: 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

main {
    width: 100%;
    max-width: 1180px;
    margin: 0 auto;
    padding: 16px 32px 56px;
}
h2 { color: #0f172a; margin: 0 0 14px; font-size: 24px; font-weight: 800; }
h3 { margin: 0 0 10px; color: #0f172a; font-size: 18px; font-weight: 800; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; }
.card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 24px;
    padding: 22px;
    box-shadow: 0 10px 25px rgba(15, 23, 42, 0.04);
}
.card.wide { grid-column: 1 / -1; }
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: linear-gradient(135deg, #0077ff, #0284c7);
    color: #fff;
    text-decoration: none;
    padding: 11px 22px;
    border-radius: 99px;
    font-weight: 700;
    border: 0;
    font: inherit;
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(2, 132, 199, 0.22);
    transition: transform .15s, background .15s;
}
.btn:hover { background: #0369a1; transform: translateY(-1px); }
.btn.off { background: #e2e8f0; color: #64748b; cursor: not-allowed; box-shadow: none; transform: none; }
.muted { color: #64748b; font-size: 14px; }
.empty { color: #64748b; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 18px; padding: 20px; text-align: center; font-size: 15px; }
.bar { background: #e0f2fe; border-radius: 99px; height: 10px; overflow: hidden; margin: 8px 0 4px; }
.bar > i { display: block; height: 100%; background: linear-gradient(90deg, #0077ff, #38bdf8); border-radius: 99px; }
.row { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; align-items: center; }
.tag { display: inline-block; font-size: 12px; font-weight: 700; padding: 4px 12px; border-radius: 99px; background: #e0f2fe; color: #0284c7; }
.tag.done { background: #dcfce7; color: #15803d; }
.tag.wait { background: #fef3c7; color: #b45309; }
.tag.locked { background: #f1f5f9; color: #64748b; }
ul.plain { list-style: none; margin: 0; padding: 0; }
ul.plain li { padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
ul.plain li:last-child { border-bottom: 0; }
.demo { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: 16px; padding: 14px 18px; font-size: 14px; margin-bottom: 18px; }

@media (max-width: 960px) {
    .app-shell { flex-direction: column; }
    .sidebar {
        width: 100%;
        height: auto;
        position: static;
        padding: 16px;
        border-right: 0;
        border-bottom: 1px solid #e2e8f0;
    }
    nav.side-menu { flex-direction: row; overflow-x: auto; padding-bottom: 4px; }
    nav.side-menu a { white-space: nowrap; padding: 10px 14px; }
    .side-promo { display: none; }
    .topbar, main { padding-left: 18px; padding-right: 18px; }
}
</style>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div>
            <div class="brand">
                <span class="mark" aria-hidden="true">AI</span>
                <div>
                    <h1>AI Classroom</h1>
                    <p>ร.ร.ชัยบาดาลพิทยาคม</p>
                </div>
            </div>

            <nav class="side-menu" aria-label="เมนูนักเรียน">
            <?php foreach ($menu as $key => $m): ?>
                <a href="<?= h($m[0]) ?>" class="<?= $key === $active ? 'active' : '' ?>">
                    <span class="m-ico"><?= $m[1] ?></span>
                    <span><?= h($m[2]) ?></span>
                </a>
            <?php endforeach; ?>
            </nav>
        </div>

        <div>
            <div class="side-promo">
                <div class="crown">👑</div>
                <strong><?= h($rankName) ?></strong>
                <p>สะสม XP จากการเรียนสไลด์และทำแบบฝึกหัดให้ครบทั้ง 3 ด่าน!</p>
                <a href="lessons.php" class="btn" style="width:100%;padding:8px 14px;font-size:13px">เข้าสู่บทเรียน</a>
            </div>

            <div class="side-user">
                <a href="profile.php" class="avatar-link" title="คลิกเพื่อแก้ไขโปรไฟล์">
                    <?php if ($avatarUrl): ?>
                        <img src="<?= h($avatarUrl) ?>" alt="โปรไฟล์" class="avatar-circle">
                    <?php else: ?>
                        <span class="avatar-circle"><?= h($initial) ?></span>
                    <?php endif; ?>
                    <div class="u-meta">
                        <strong><?= h($u['user_name']) ?></strong>
                        <div class="code">ห้อง <?= h($u['user_class'] ?: 'ม.6') ?></div>
                    </div>
                </a>
                <form action="logout.php" method="post" style="margin:0">
                    <?php csrf_field(); ?>
                    <button type="submit" class="logout-btn" title="ออกจากระบบ">ออก</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="workspace">
        <header class="topbar">
            <div class="search-pill">
                <span>🔍</span>
                <span>บทเรียนคอมพิวเตอร์ช่วยสอน เรื่อง Generative AI (ชั้น ม.6)</span>
            </div>
            <div class="stat-pills">
                <span class="lvl-pill"><?= h($rankName) ?></span>
                <span class="xp-pill">💎 <?= number_format($xp) ?> XP</span>
            </div>
        </header>

        <main>
<?php
}

function student_end() {
?>
        </main>
    </div>
</div>
</body>
</html>
<?php
}