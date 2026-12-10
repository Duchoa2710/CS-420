<?php
// Hàm dùng chung cho các trang công khai (giới thiệu khóa học).

/** Chọn biểu tượng + màu nền thẻ khóa học theo tên khóa (chỉ để trang trí). */
function course_theme(string $name): array
{
    $n = mb_strtolower($name);
    if (strpos($n, 'ielts') !== false)  { return ['bi-mortarboard', 'theme-blue']; }
    if (strpos($n, 'toeic') !== false)  { return ['bi-briefcase', 'theme-teal']; }
    if (strpos($n, 'hàn') !== false)    { return ['bi-music-note-beamed', 'theme-pink']; }
    if (strpos($n, 'nhật') !== false)   { return ['bi-flower1', 'theme-red']; }
    if (strpos($n, 'giao tiếp') !== false) { return ['bi-chat-dots', 'theme-orange']; }
    return ['bi-book', 'theme-indigo'];
}

/** Các khóa học đang mở tuyển sinh, kèm lớp sắp khai giảng gần nhất và số chỗ còn lại. */
function public_open_courses(?int $onlyId = null): array
{
    $sql = "SELECT c.id, c.course_code, c.name, c.level, c.duration_hours, c.tuition_fee, c.description,
                   (SELECT COUNT(*) FROM classes k WHERE k.course_id = c.id AND k.status = 'open') AS open_classes,
                   (SELECT MIN(k.start_date) FROM classes k WHERE k.course_id = c.id AND k.status = 'open') AS next_start
              FROM courses c
             WHERE c.status = 'open'" . ($onlyId !== null ? ' AND c.id = ?' : '') . "
             ORDER BY c.id ASC";
    $stmt = db()->prepare($sql);
    $stmt->execute($onlyId !== null ? [$onlyId] : []);
    return $stmt->fetchAll();
}
