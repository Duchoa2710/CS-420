<?php
// Hàm dùng chung cho module Quản lý giáo viên.

/** Các chuyên môn có sẵn để chọn. Chuyên môn khác được nhập thêm bằng tay. */
function teacher_specialty_options(): array
{
    return ['IELTS', 'TOEIC', 'Tiếng Anh giao tiếp', 'Tiếng Hàn', 'Tiếng Nhật', 'Tiếng Trung'];
}

/**
 * Tách chuỗi chuyên môn đã lưu (ví dụ "IELTS, TOEIC, Tiếng Pháp") thành
 * [danh sách mục có sẵn đã chọn, chuỗi chuyên môn khác].
 */
function parse_specialties(string $stored): array
{
    $options = teacher_specialty_options();
    $lowerMap = array_combine(array_map('mb_strtolower', $options), $options);
    $selected = [];
    $others = [];
    foreach (explode(',', $stored) as $part) {
        $part = normalize_spaces($part);
        if ($part === '') {
            continue;
        }
        $key = mb_strtolower($part);
        if (isset($lowerMap[$key])) {
            $selected[] = $lowerMap[$key];
        } else {
            $others[] = $part;
        }
    }
    return [$selected, implode(', ', $others)];
}
