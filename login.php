<?php
require_once __DIR__ . '/app.php';
page_start('เข้าสู่ระบบ');
?>

<p class="intro">ยินดีต้อนรับสู่คลาสรูม ai</p>

<form action="chek_login.php" method="post">
    <?php csrf_field(); ?>

    <label for="username">ชื่อผู้ใช้งาน</label>

    <input
        id="username"
        name="username"
        maxlength="50"
        autocomplete="username"
        required
    >

    <label for="password">รหัสผ่าน</label>

    <div class="password">
        <input
            type="password"
            id="password"
            name="password"
            autocomplete="current-password"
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

    <div style="text-align: right; margin-top: 8px;">
        <a href="forgot_password.php" style="font-size: 14px; font-weight: 600; text-decoration: none;">ลืมรหัสผ่าน?</a>
    </div>

    <button class="submit" type="submit">
        เข้าสู่ระบบ
    </button>
</form>

<p class="bottom">
    ยังไม่มีบัญชี?
    <a href="register.php">ลงทะเบียน</a>
</p>

<?php page_end(); ?>