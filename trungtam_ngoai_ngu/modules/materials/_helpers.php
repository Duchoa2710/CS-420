<?php
// Hàm dùng chung cho module Tài liệu học tập (học online): giáo viên đăng link tài liệu/video/bài tập cho lớp,
// học viên của lớp xem. Hệ thống chỉ lưu LINK (Google Drive, YouTube...), không lưu file.
const MATERIAL_MAX_PER_CLASS = 100;
const MATERIAL_TITLE_MAX     = 150;
const MATERIAL_URL_MAX       = 500;
const MATERIAL_DESC_MAX      = 255;

/** Loại tài liệu: mã => [nhãn, biểu tượng, lớp màu]. */
function material_types(): array
{
    return [
        'document' => ['Tài liệu',  'bi-file-earmark-text', 'bg-primary-subtle text-primary-emphasis'],
        'video'    => ['Video',     'bi-play-circle',       'bg-danger-subtle text-danger-emphasis'],
        'exercise' => ['Bài tập',   'bi-pencil-square',     'bg-warning-subtle text-warning-emphasis'],
        'other'    => ['Khác',      'bi-link-45deg',        'bg-secondary-subtle text-secondary-emphasis'],
    ];
}

function material_badge(string $type): string
{
    $all = material_types();
    [$label, $icon, $cls] = $all[$type] ?? $all['other'];
    return '<span class="badge ' . $cls . '"><i class="bi ' . $icon . '"></i> ' . e($label) . '</span>';
}

/** Link hợp lệ: http:// hoặc https://, tối đa 500 ký tự (chặn javascript:, data:...). */
function is_valid_material_url(string $url): bool
{
    return mb_strlen($url) <= MATERIAL_URL_MAX
        && preg_match('#^https?://#i', $url) === 1
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
}
