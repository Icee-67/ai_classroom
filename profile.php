<?php
require_once __DIR__ . '/student_layout.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$c = db();
$uid = (int)$_SESSION['user_id'];

$stmt = $c->prepare(
    'SELECT u.user_id, u.user_name, u.user_class, u.email, u.username, u.role_id, r.role_name
     FROM `user` u
     JOIN `role` r ON u.role_id = r.role_id
     WHERE u.user_id = ?
     LIMIT 1'
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$u) {
    unset($_SESSION['user_id']);
    header('Location: login.php');
    exit;
}

$roleId = (int)$u['role_id'];
$roleName = (string)$u['role_name'];
$isStudent = (in_array($roleName, ['นักเรียน', 'student'], true) || $roleId === 3);

if ($isStudent) {
    $u['total_xp'] = student_total_xp($c, $uid);
}

$msg = $_SESSION['prof_msg'] ?? '';
$err = $_SESSION['prof_err'] ?? '';
unset($_SESSION['prof_msg'], $_SESSION['prof_err']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_post();
    $act = post('action');

    try {
        if ($act === 'upload_avatar') {
            if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('กรุณาเลือกไฟล์รูปภาพที่ต้องการอัปโหลด');
            }

            $file = $_FILES['avatar'];
            if ($file['size'] > 2 * 1024 * 1024) {
                throw new RuntimeException('ไฟล์รูปภาพต้องมีขนาดไม่เกิน 2 MB');
            }

            $info = @getimagesize($file['tmp_name']);
            $mimeMap = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            if (!$info || !isset($mimeMap[$info['mime']])) {
                throw new RuntimeException('รองรับเฉพาะไฟล์รูปภาพนามสกุล JPG, PNG หรือ WEBP เท่านั้น');
            }

            $ext = $mimeMap[$info['mime']];
            $dir = __DIR__ . '/uploads/avatars';
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('ไม่สามารถสร้างโฟลเดอร์เก็บรูปภาพได้');
            }

            foreach (['jpg', 'png', 'webp'] as $oldExt) {
                $oldFile = $dir . '/user_' . $uid . '.' . $oldExt;
                if (is_file($oldFile)) {
                    @unlink($oldFile);
                }
            }

            $dest = $dir . '/user_' . $uid . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                throw new RuntimeException('อัปโหลดไฟล์รูปภาพไม่สำเร็จ');
            }

            $_SESSION['prof_msg'] = 'อัปเดตรูปโปรไฟล์เรียบร้อยแล้ว';

        } elseif ($act === 'update_info') {
            $name = trim(post('user_name'));
            $class = $isStudent ? (trim(post('user_class')) ?: 'ม.6/1') : ($u['user_class'] ?? null);
            $email = trim(post('email'));
            $newPass = post('new_password');
            $confirmPass = post('confirm_password');

            if ($name === '' || mb_strlen($name) > 100) {
                throw new RuntimeException('กรุณากรอกชื่อ-นามสกุลให้ถูกต้อง');
            }

            if ($newPass !== '') {
                if (mb_strlen($newPass) < 8 || strlen($newPass) > 72 || strpos($newPass, "\0") !== false) {
                    throw new RuntimeException('รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร และไม่เกิน 72 ไบต์');
                }
                if ($newPass !== $confirmPass) {
                    throw new RuntimeException('รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน');
                }
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $stmt = $c->prepare('UPDATE `user` SET user_name = ?, user_class = ?, email = ?, password = ? WHERE user_id = ?');
                $stmt->bind_param('ssssi', $name, $class, $email, $hash, $uid);
            } else {
                $stmt = $c->prepare('UPDATE `user` SET user_name = ?, user_class = ?, email = ? WHERE user_id = ?');
                $stmt->bind_param('sssi', $name, $class, $email, $uid);
            }
            $stmt->execute();
            $stmt->close();

            $_SESSION['user_name'] = $name;
            $_SESSION['user_class'] = $class;
            $_SESSION['prof_msg'] = 'บันทึกข้อมูลส่วนตัวและรหัสผ่านเรียบร้อยแล้ว';
        }
    } catch (Throwable $e) {
        $_SESSION['prof_err'] = $e->getMessage();
    }

    header('Location: profile.php');
    exit;
}

$avatarUrl = user_avatar_url($uid);
$initial = mb_substr(trim((string)$u['user_name']), 0, 1) ?: 'ผ';

if ($isStudent) {
    student_start($u, 'โปรไฟล์ของฉัน', 'profile');
} else {
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>ตั้งค่าโปรไฟล์และรหัสผ่าน | ห้องเรียน AI</title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: 'Sarabun', sans-serif; color: #16345b; background: #f4f7fc; line-height: 1.65; }
.topbar { background: #fff; border-bottom: 4px solid #2563eb; padding: 16px 5%; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
.brand { display: flex; align-items: center; gap: 12px; }
.mark { background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; border-radius: 14px; padding: 10px 14px; font-size: 20px; font-weight: 800; }
.brand h1 { margin: 0; font-size: 22px; color: #17469e; }
.brand p { margin: 2px 0 0; color: #5a708c; font-size: 13px; }
main { max-width: 1040px; margin: 0 auto; padding: 24px 5% 56px; }
h2 { color: #17469e; margin: 0 0 14px; font-size: 26px; }
h3 { margin: 0 0 10px; color: #17469e; font-size: 19px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
.card { background: #fff; border: 1px solid #dbeafe; border-radius: 18px; padding: 20px; box-shadow: 0 10px 24px rgba(29,78,216,.07); }
.btn { display: inline-block; background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-weight: 700; border: 0; font: inherit; cursor: pointer; }
.btn.secondary { background: #e8f0ff; color: #17469e; }
.muted { color: #536b8b; font-size: 14px; }
.demo { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: 12px; padding: 12px 16px; font-size: 14px; margin-bottom: 18px; font-weight: 600; }
</style>
</head>
<body>
<header class="topbar">
    <div class="brand">
        <span class="mark">AI</span>
        <div>
            <h1>ตั้งค่าโปรไฟล์และรหัสผ่าน (<?= h($roleName) ?>)</h1>
            <p>โรงเรียนชัยบาดาลพิทยาคม</p>
        </div>
    </div>
    <div>
        <a class="btn secondary" href="dashboard.php">&larr; กลับหน้าจัดการระบบ</a>
    </div>
</header>
<main>
<?php
}
?>

<h2>👤 โปรไฟล์และตั้งค่ารหัสผ่านของฉัน</h2>

<?php if ($msg): ?><div class="demo" style="background:#dcfce7;color:#14532d;border-color:#86efac"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="demo" style="background:#fee2e2;color:#991b1b;border-color:#fca5a5"><?= h($err) ?></div><?php endif; ?>

<div class="grid">
    <section class="card" style="text-align:center">
        <h3>รูปโปรไฟล์</h3>
        <div style="margin: 18px 0;">
            <?php if ($avatarUrl): ?>
                <img src="<?= h($avatarUrl) ?>" alt="รูปโปรไฟล์" style="width:130px;height:130px;border-radius:50%;object-fit:cover;border:4px solid #2563eb;box-shadow:0 8px 20px rgba(37,99,235,.2)">
            <?php else: ?>
                <div style="width:130px;height:130px;border-radius:50%;background:#dbeafe;color:#1d4ed8;display:inline-flex;align-items:center;justify-content:center;font-size:48px;font-weight:800;border:4px solid #2563eb">
                    <?= h($initial) ?>
                </div>
            <?php endif; ?>
        </div>
        <p class="muted">รองรับไฟล์รูปภาพ JPG, PNG, WEBP ขนาดไม่เกิน 2 MB</p>
        <form method="post" enctype="multipart/form-data">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="upload_avatar">
            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required style="margin:10px 0;width:100%">
            <button type="submit" class="btn" style="width:100%">📸 อัปโหลดรูปโปรไฟล์</button>
        </form>
    </section>

    <section class="card">
        <h3>แก้ไขข้อมูลส่วนตัวและเปลี่ยนรหัสผ่านด้วยตนเอง</h3>
        <form method="post">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="update_info">

            <label style="display:block;font-weight:700;margin:10px 0 4px">ชื่อผู้ใช้งาน (Username)</label>
            <input value="<?= h($u['username'] ?? '') ?>" disabled style="width:100%;padding:10px;border-radius:10px;border:1px solid #cbd5e1;background:#f1f5f9">

            <label style="display:block;font-weight:700;margin:10px 0 4px">ชื่อ–นามสกุล</label>
            <input name="user_name" value="<?= h($u['user_name']) ?>" maxlength="100" required style="width:100%;padding:10px;border-radius:10px;border:1px solid #b9ccec;font:inherit">

            <?php if ($isStudent): ?>
            <label style="display:block;font-weight:700;margin:10px 0 4px">ระดับชั้น / ห้อง</label>
            <input name="user_class" value="<?= h($u['user_class'] ?? 'ม.6/1') ?>" maxlength="50" required style="width:100%;padding:10px;border-radius:10px;border:1px solid #b9ccec;font:inherit">
            <?php endif; ?>

            <label style="display:block;font-weight:700;margin:10px 0 4px">อีเมล (ใช้สำหรับกู้คืนรหัสผ่าน)</label>
            <input type="email" name="email" value="<?= h($u['email'] ?? '') ?>" maxlength="100" required style="width:100%;padding:10px;border-radius:10px;border:1px solid #b9ccec;font:inherit">

            <label style="display:block;font-weight:700;margin:10px 0 4px">เปลี่ยนรหัสผ่านใหม่ (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)</label>
            <input type="password" name="new_password" minlength="8" placeholder="กรอกรหัสผ่านใหม่อย่างน้อย 8 ตัวอักษร" style="width:100%;padding:10px;border-radius:10px;border:1px solid #b9ccec;font:inherit">

            <label style="display:block;font-weight:700;margin:10px 0 4px">ยืนยันรหัสผ่านใหม่</label>
            <input type="password" name="confirm_password" minlength="8" placeholder="กรอกรหัสผ่านใหม่อีกครั้ง" style="width:100%;padding:10px;border-radius:10px;border:1px solid #b9ccec;font:inherit">

            <button type="submit" class="btn" style="width:100%;margin-top:16px">💾 บันทึกข้อมูลส่วนตัว</button>
        </form>
    </section>
</div>

<?php
if ($isStudent) {
    student_end();
} else {
    echo '</main></body></html>';
}
?>