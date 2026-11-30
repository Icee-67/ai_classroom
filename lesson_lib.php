<?php
require_once __DIR__ . '/student_layout.php';

function parse_submission_answer(?string $raw): array {
    $default = [
        'prompt'    => '',
        'feedback'  => '',
        'file_path' => '',
        'file_name' => ''
    ];
    if ($raw === null || $raw === '') {
        return $default;
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded) && (isset($decoded['prompt']) || isset($decoded['file_path']))) {
        return [
            'prompt'    => (string)($decoded['prompt'] ?? ''),
            'feedback'  => (string)($decoded['feedback'] ?? ''),
            'file_path' => (string)($decoded['file_path'] ?? ''),
            'file_name' => (string)($decoded['file_name'] ?? '')
        ];
    }
    $default['prompt'] = $raw;
    return $default;
}

function pack_submission_answer(string $prompt, string $feedback = '', string $filePath = '', string $fileName = ''): string {
    return json_encode([
        'prompt'    => trim($prompt),
        'feedback'  => trim($feedback),
        'file_path' => trim($filePath),
        'file_name' => trim($fileName)
    ], JSON_UNESCAPED_UNICODE);
}

function is_image_file(string $path): bool {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
}

function slide_audio_mime_map(): array {
    return [
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'm4a' => 'audio/mp4',
    ];
}

function slide_audio_info(int $unitId, int $slideNo): ?array {
    foreach (slide_audio_mime_map() as $ext => $mime) {
        $relPath = 'uploads/audio/unit_' . $unitId . '_slide_' . $slideNo . '.' . $ext;
        $fullPath = __DIR__ . '/' . $relPath;
        if (is_file($fullPath)) {
            return [
                'rel_path'  => $relPath,
                'full_path' => $fullPath,
                'url'       => $relPath . '?v=' . filemtime($fullPath),
                'ext'       => $ext,
                'mime'      => $mime,
            ];
        }
    }
    return null;
}

function delete_slide_audio_files(int $unitId, int $slideNo, string $keepExt = ''): void {
    foreach (array_keys(slide_audio_mime_map()) as $ext) {
        if ($keepExt !== '' && $ext === $keepExt) {
            continue;
        }
        $fullPath = __DIR__ . '/uploads/audio/unit_' . $unitId . '_slide_' . $slideNo . '.' . $ext;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

function has_done_pretest(mysqli $conn, int $uid): bool {
    $stmt = $conn->prepare('SELECT 1 FROM `score` WHERE user_id = ? AND type_score_id = 1 LIMIT 1');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $done = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();
    return $done;
}

function has_done_posttest(mysqli $conn, int $uid): bool {
    $stmt = $conn->prepare('SELECT 1 FROM `score` WHERE user_id = ? AND type_score_id = 4 LIMIT 1');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $done = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();
    return $done;
}

function all_units_completed(mysqli $conn, int $uid): bool {
    $list = lesson_list($conn, $uid);
    if (!$list) return false;
    foreach ($list as $l) {
        if ($l['st'] !== 'completed') {
            return false;
        }
    }
    return true;
}

function all_practices_submitted(mysqli $conn, int $uid): bool {
    $stmt = $conn->prepare(
        'SELECT a.ac_id,
                (SELECT 1 FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id LIMIT 1) AS submitted
         FROM `activity` a
         WHERE a.type_score_id = 3'
    );
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!$rows) return true;
    foreach ($rows as $r) {
        if (empty($r['submitted'])) {
            return false;
        }
    }
    return true;
}

function is_posttest_unlocked(mysqli $conn, int $uid): bool {
    return has_done_pretest($conn, $uid)
        && all_units_completed($conn, $uid)
        && all_practices_submitted($conn, $uid);
}

function lesson_list($conn, $uid) {
    $pretestDone = has_done_pretest($conn, (int)$uid);

    $stmt = $conn->prepare(
        "SELECT u.unit_id, u.unit_name, u.unit_detail,
                a.ac_id, a.ac_pass,
                (SELECT sc.score_status FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id AND sc.score_status = 'ผ่าน' LIMIT 1) AS passed_status,
                (SELECT MAX(sc.score) FROM `score` sc WHERE sc.user_id = ? AND sc.ac_id = a.ac_id) AS best_score
         FROM `unit` u
         LEFT JOIN `activity` a ON a.unit_id = u.unit_id AND a.type_score_id = 2
         ORDER BY u.unit_id ASC"
    );
    $stmt->bind_param('ii', $uid, $uid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $prevDone = $pretestDone;
    foreach ($rows as $i => $r) {
        $done = ($r['passed_status'] === 'ผ่าน');
        $rows[$i]['lesson_id'] = (int)$r['unit_id'];
        $rows[$i]['level_order'] = (int)$r['unit_id'];
        $rows[$i]['title'] = $r['unit_name'];
        $rows[$i]['slides_data'] = $r['unit_detail'];
        $rows[$i]['pass_score'] = (int)($r['ac_pass'] ?? 80);
        $rows[$i]['xp_reward'] = 50;
        $rows[$i]['pretest_done'] = $pretestDone;
        $rows[$i]['st'] = $done ? 'completed' : ($prevDone ? 'in_progress' : 'new');
        $rows[$i]['locked'] = !$prevDone;
        if (!$done) {
            $prevDone = false;
        }
    }

    return $rows;
}

function lesson_status_tag($st, $locked, $pretestDone = true) {
    if (!$pretestDone) {
        return '<span class="tag locked">🔒 ต้องทำแบบทดสอบก่อนเรียนก่อน</span>';
    }
    if ($locked) {
        return '<span class="tag locked">🔒 ล็อกอยู่ (ต้องผ่านด่านก่อนหน้า 80% ก่อน)</span>';
    }
    if ($st === 'completed') {
        return '<span class="tag done">⭐ ผ่านด่านแล้ว (≥80%)</span>';
    }
    return '<span class="tag wait">🚀 เปิดให้เข้าเรียนแล้ว</span>';
}

function satisfaction_questions(): array {
    return [
        1 => 'เนื้อหาบทเรียนมีความชัดเจน เข้าใจง่าย และเรียงลำดับจากง่ายไปยากอย่างเหมาะสม',
        2 => 'รูปแบบการนำเสนอสไลด์และคำถามคั่นสไลด์ช่วยให้เข้าใจเนื้อหาเรื่อง Generative AI ได้ดียิ่งขึ้น',
        3 => 'ระบบการสะสมแต้ม (XP) และการปลดล็อกด่านช่วยให้การเรียนมีความน่าสนใจและท้าทาย',
        4 => 'งานที่ได้รับมอบหมายและภารกิจฝึกปฏิบัติช่วยให้สามารถนำความรู้ไปประยุกต์ใช้งานจริงได้',
        5 => 'ภาพรวมของบทเรียนคอมพิวเตอร์ช่วยสอนชุดนี้มีความเหมาะสมและเป็นประโยชน์ต่อการเรียนรู้'
    ];
}

function satisfaction_file_path(): string {
    return __DIR__ . '/uploads/satisfaction_data.json';
}

function get_all_satisfaction(): array {
    $file = satisfaction_file_path();
    if (!is_file($file)) return [];
    $data = json_decode((string)file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function get_user_satisfaction(int $uid): ?array {
    $all = get_all_satisfaction();
    return $all[$uid] ?? null;
}

function save_user_satisfaction(int $uid, array $ratings, string $comment = ''): void {
    $dir = dirname(satisfaction_file_path());
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $all = get_all_satisfaction();
    $all[$uid] = [
        'user_id'    => $uid,
        'ratings'    => $ratings,
        'comment'    => trim($comment),
        'updated_at' => date('Y-m-d H:i:s')
    ];
    file_put_contents(satisfaction_file_path(), json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}