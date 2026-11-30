<?php
require_once __DIR__ . '/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_post();

    $username = trim(post('username'));
    $verifyInput = trim(post('verify_info'));
    $password = post('password');
    $confirm = post('confirm_password');

    if ($username === '' || $verifyInput === '') {
        notice('ข้อมูลไม่ครบ', 'กรุณากรอกชื่อผู้ใช้งาน และอีเมลหรือชื่อ-นามสกุลให้ครบถ้วน', 'forgot_password.php');
    }

    if (
        mb_strlen($password) < 8
        || strlen($password) > 72
        || strpos($password, "\0") !== false
        || $password !== $confirm
    ) {
        notice('ตรวจสอบรหัสผ่าน', 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร ไม่เกิน 72 ไบต์ และยืนยันให้ตรงกัน', 'forgot_password.php');
    }

    $conn = db();

    try {
        $stmt = $conn->prepare(
            'SELECT user_id, username, user_name, email
             FROM `user`
             WHERE username = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $matched = false;
        if ($user) {
            $storedEmail = trim((string)($user['email'] ?? ''));
            $storedName  = trim((string)($user['user_name'] ?? ''));

            // ตรวจสอบว่าตรงกับอีเมล หรือ ตรงกับชื่อ-นามสกุล อย่างใดอย่างหนึ่ง
            $matchEmail = ($storedEmail !== '' && mb_strtolower($storedEmail) === mb_strtolower($verifyInput));
            $matchName  = ($storedName !== '' && mb_strtolower($storedName) === mb_strtolower($verifyInput));

            if ($matchEmail || $matchName) {
                $matched = true;
            }
        }

        if (!$matched) {
            notice(
                'ข้อมูลยืนยันไม่ถูกต้อง',
                'ไม่พบบัญชีที่มีชื่อผู้ใช้งานตรงกับอีเมลหรือชื่อ-นามสกุลที่ระบุ (หากจำไม่ได้ กรุณาแจ้งครูผู้สอนให้ช่วยรีเซ็ตให้)',
                'forgot_password.php'
            );
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $uid = (int)$user['user_id'];

        $upd = $conn->prepare('UPDATE `user` SET password = ? WHERE user_id = ?');
        $upd->bind_param('si', $hash, $uid);
        $upd->execute();
        $upd->close();

        notice('ตั้งรหัสผ่านใหม่สำเร็จ', 'ระบบได้เปลี่ยนรหัสผ่านใหม่เรียบร้อยแล้ว สามารถเข้าสู่ระบบได้ทันที', 'login.php');

    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        notice('ระบบยังไม่พร้อม', 'ไม่สามารถเปลี่ยนรหัสผ่านได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'forgot_password.php');
    }
}

page_start('ลืมรหัสผ่าน / ตั้งรหัสผ่านใหม่');
?>

<p class="intro">
    กรอกชื่อผู้ใช้งาน คู่กับ <strong>อีเมล</strong> หรือ <strong>ชื่อ–นามสกุล</strong> เพื่อตั้งรหัสผ่านใหม่
</p>

<form action="forgot_password.php" method="post">
    <?php csrf_field(); ?>

    <label for="username">ชื่อผู้ใช้งาน (Username)</label>
    <input
        id="username"
        name="username"
        maxlength="50"
        autocomplete="username"
        required
    >

    <label for="verify_info">อีเมล หรือ ชื่อ–นามสกุล ที่ลงทะเบียนไว้</label>
    <input
        type="text"
        id="verify_info"
        name="verify_info"
        maxlength="100"
        placeholder="กรอกอีเมล หรือ ชื่อ-นามสกุล ก็ได้"
        required
    >

    <label for="password">รหัสผ่านใหม่</label>
    <div class="password">
        <input
            type="password"
            id="password"
            name="password"
            minlength="8"
            autocomplete="new-password"
            required
        >
        <button
            type="button"
            class="toggle"
            data-password="password"
            aria-controls="password"
            aria-pressed="false"
        >แสดง</button>
    </div>
    <p class="note">อย่างน้อย 8 ตัวอักษร และไม่เกิน 72 ไบต์</p>

    <label for="confirm_password">ยืนยันรหัสผ่านใหม่</label>
    <div class="password">
        <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            minlength="8"
            autocomplete="new-password"
            required
        >
        <button
            type="button"
            class="toggle"
            data-password="confirm_password"
            aria-controls="confirm_password"
            aria-pressed="false"
        >แสดง</button>
    </div>

    <button class="submit" type="submit">บันทึกรหัสผ่านใหม่</button>
</form>

<p class="bottom">
    จำรหัสผ่านได้แล้ว? <a href="login.php">กลับไปหน้าเข้าสู่ระบบ</a>
</p>

<?php page_end(); ?>