    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // รองรับเมนูแบบพับ เมื่อเพิ่มเมนูจัดการภายหลัง
    document.querySelectorAll('.sidebar .dropdown').forEach(function (dropdown) {
        const toggle = dropdown.querySelector('button.menu-link');

        if (!toggle) return;

        toggle.addEventListener('click', function (event) {
            event.stopPropagation();

            const isOpen = dropdown.classList.contains('open');

            document.querySelectorAll('.sidebar .dropdown.open').forEach(function (other) {
                if (other !== dropdown) {
                    other.classList.remove('open');

                    const button = other.querySelector('button.menu-link');

                    if (button) {
                        button.setAttribute('aria-expanded', 'false');
                    }
                }
            });

            dropdown.classList.toggle('open', !isOpen);
            toggle.setAttribute('aria-expanded', String(!isOpen));
        });
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('.sidebar .dropdown')) return;

        document.querySelectorAll('.sidebar .dropdown.open').forEach(function (dropdown) {
            if (!dropdown.querySelector('.menu-link.active')) {
                dropdown.classList.remove('open');

                const button = dropdown.querySelector('button.menu-link');

                if (button) {
                    button.setAttribute('aria-expanded', 'false');
                }
            }
        });
    });
});
</script>

</body>
</html>

<?php
// ปล่อยให้ PHP ปิดการเชื่อมต่อเมื่อจบคำขอ
// เพื่อไม่ปิด $conn ซ้ำกับหน้าเนื้อหา
?>