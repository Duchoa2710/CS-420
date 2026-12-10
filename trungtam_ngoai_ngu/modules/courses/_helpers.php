<?php
// Hàm dùng chung cho module Quản lý khóa học.

/** Các trình độ có sẵn để chọn. */
function course_levels(): array
{
    return ['Sơ cấp', 'Cơ bản', 'Trung cấp', 'Nâng cao'];
}

const COURSE_MAX_FEE   = 100000000;  // học phí tối đa: 100 triệu đồng
const COURSE_MAX_HOURS = 1000;       // thời lượng tối đa: 1000 giờ
