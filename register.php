<?php
require_once __DIR__ . '/app.php';
page_start('ลงทะเบียน');
?>

<p class="intro">
    สมัครบัญชีนักเรียนเพื่อเข้าใช้งานคลาสรูม ai
</p>

<form action="registercheck.php" method="post">
    <?php csrf_field(); ?>

    <label for="user_name">ชื่อ–นามสกุล</label>
    <input
        id="user_name"
        name="user_name"
        maxlength="100"
        autocomplete="name"
        required
    >

    <label for="user_class">ระดับชั้น / ห้อง</label>
    <input
        id="user_class"
        name="user_class"
        maxlength="50"
        placeholder="เช่น ม.6/1"
        required
    >

    <label for="email">อีเมล</label>
    <input
        type="email"
        id="email"
        name="email"
        maxlength="100"
        autocomplete="email"
        required
    >

    <label for="username">ชื่อผู้ใช้งาน</label>
    <input
        id="username"
        name="username"
        maxlength="50"
        pattern="[A-Za-z0-9_]{4,50}"
        autocomplete="username"
        required
    >

    <p class="note">
        ใช้ตัวอักษรอังกฤษ ตัวเลข หรือ _ จำนวน 4–50 ตัว
    </p>

    <label for="password">รหัสผ่าน</label>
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

    <p class="note">
        อย่างน้อย 8 ตัวอักษร และไม่เกิน 72 ไบต์
    </p>

    <label for="confirm_password">ยืนยันรหัสผ่าน</label>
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

    <p class="note">
        บัญชีใหม่เป็นนักเรียน
        หากเป็นครูให้ติดต่อผู้ดูแลระบบเพื่อกำหนดสิทธิ์
    </p>

    <button class="submit" type="submit">ลงทะเบียน</button>
</form>

<p class="bottom">
    มีบัญชีแล้ว? <a href="login.php">เข้าสู่ระบบ</a>
</p>

<?php page_end(); ?>