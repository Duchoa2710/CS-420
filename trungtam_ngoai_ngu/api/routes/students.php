<?php
// Quản lý học viên qua API (Admin, Giáo vụ): danh sách + tìm kiếm + phân trang, xem, thêm, sửa, xóa.
// Luật kiểm tra dữ liệu giống hệt trang PHP cũ.
const API_STUDENTS_PER_PAGE = 10;

function students_next_code(): void
{
    api_role([ROLE_ADMIN, ROLE_ACADEMIC]);
    $n = (int) db_scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(student_code, 3) AS UNSIGNED)), 0) FROM students WHERE student_code LIKE 'HV%'") + 1;
    json_ok(['code' => 'HV' . str_pad((string) $n, 3, '0', STR_PAD_LEFT)]);
}

function students_get(): void
{
    api_role([ROLE_ADMIN, ROLE_ACADEMIC]);
    $id = query_id();
    if ($id > 0) {
        $stmt = db()->prepare('SELECT id, student_code, full_name, birth_date, gender, phone, email, address, status FROM students WHERE id = ?');
        $stmt->execute([$id]);
        $s = $stmt->fetch();
        if (!$s) {
            json_fail('Không tìm thấy học viên.', 404);
        }
        json_ok($s);
    }

    $q = trim((string) ($_GET['q'] ?? ''));
    $status = (string) ($_GET['status'] ?? '');
    if (!in_array($status, ['active', 'inactive'], true)) {
        $status = '';
    }
    $like = '%' . escape_like($q) . '%';
    $where = "(? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR s.phone LIKE ? ESCAPE '!') AND (? = '' OR s.status = ?)";
    $params = [$q, $like, $like, $like, $status, $status];

    $total = (int) db_scalar("SELECT COUNT(*) FROM students s WHERE $where", $params);
    [$page, $pages, $offset] = paginate($total, API_STUDENTS_PER_PAGE, (int) ($_GET['page'] ?? 1));
    $perPage = API_STUDENTS_PER_PAGE;

    $stmt = db()->prepare(
        "SELECT s.id, s.student_code, s.full_name, s.birth_date, s.gender, s.phone, s.email, s.status, u.username,
                (SELECT COUNT(*) FROM enrollments e WHERE e.student_id = s.id AND e.status <> 'cancelled') AS class_count
           FROM students s LEFT JOIN users u ON u.id = s.user_id
          WHERE $where ORDER BY s.student_code ASC LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $items = array_map(function ($s) {
        $s['id'] = (int) $s['id'];
        $s['class_count'] = (int) $s['class_count'];
        $s['gender_label'] = gender_label($s['gender']);
        $s['birth_date_label'] = format_date($s['birth_date']);
        return $s;
    }, $stmt->fetchAll());
    json_ok(['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => $perPage]);
}

/** Kiểm tra dữ liệu học viên. Trả về [giá trị đã chuẩn hóa, lỗi theo trường]. */
function validate_student(array $in, int $id): array
{
    $v = [
        'student_code' => trim(body_str($in, 'student_code')),
        'full_name'    => trim(preg_replace('/\s+/u', ' ', body_str($in, 'full_name'))),
        'birth_date'   => trim(body_str($in, 'birth_date')),
        'gender'       => body_str($in, 'gender'),
        'phone'        => trim(body_str($in, 'phone')),
        'email'        => trim(body_str($in, 'email')),
        'address'      => trim(body_str($in, 'address')),
        'status'       => body_str($in, 'status') ?: 'active',
    ];
    $errors = [];

    if ($v['student_code'] === '') {
        $errors['student_code'] = 'Vui lòng nhập mã học viên.';
    } elseif (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $v['student_code'])) {
        $errors['student_code'] = 'Mã học viên gồm 3-20 ký tự: chữ không dấu, số hoặc dấu gạch ngang.';
    } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE student_code = ? AND id <> ?', [$v['student_code'], $id])) {
        $errors['student_code'] = 'Mã học viên này đã tồn tại.';
    }

    if ($v['full_name'] === '') {
        $errors['full_name'] = 'Vui lòng nhập họ tên.';
    } elseif (mb_strlen($v['full_name']) > 100) {
        $errors['full_name'] = 'Họ tên không được quá 100 ký tự.';
    } elseif (!preg_match('/^\p{L}[\p{L} .\'-]*$/u', $v['full_name'])) {
        $errors['full_name'] = 'Họ tên chỉ được chứa chữ cái và khoảng trắng (không chứa số hoặc ký tự đặc biệt).';
    }

    if ($v['birth_date'] === '') {
        $errors['birth_date'] = 'Vui lòng chọn ngày sinh.';
    } elseif (!is_valid_date($v['birth_date'])) {
        $errors['birth_date'] = 'Ngày sinh không hợp lệ.';
    } elseif ($v['birth_date'] > date('Y-m-d')) {
        $errors['birth_date'] = 'Ngày sinh không được ở tương lai.';
    } elseif ($v['birth_date'] > date('Y-m-d', strtotime('-5 years'))) {
        $errors['birth_date'] = 'Học viên phải từ 5 tuổi trở lên.';
    } elseif ($v['birth_date'] < date('Y-m-d', strtotime('-100 years'))) {
        $errors['birth_date'] = 'Ngày sinh không hợp lý (quá 100 tuổi).';
    }

    if (!in_array($v['gender'], ['male', 'female', 'other'], true)) {
        $errors['gender'] = 'Vui lòng chọn giới tính.';
    }

    if ($v['phone'] === '') {
        $errors['phone'] = 'Vui lòng nhập số điện thoại.';
    } elseif (!preg_match('/^0\d{9}$/', $v['phone'])) {
        $errors['phone'] = 'Số điện thoại gồm 10 chữ số và bắt đầu bằng số 0 (ví dụ: 0905123456).';
    } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE phone = ? AND id <> ?', [$v['phone'], $id])) {
        $errors['phone'] = 'Số điện thoại này đã được dùng cho học viên khác.';
    }

    if ($v['email'] === '') {
        $errors['email'] = 'Vui lòng nhập email.';
    } elseif (mb_strlen($v['email']) > 100 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email không đúng định dạng (ví dụ: ten@gmail.com).';
    } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE email = ? AND id <> ?', [$v['email'], $id])) {
        $errors['email'] = 'Email này đã được dùng cho học viên khác.';
    }

    if (mb_strlen($v['address']) > 255) {
        $errors['address'] = 'Địa chỉ không được quá 255 ký tự.';
    }
    if (!in_array($v['status'], ['active', 'inactive'], true)) {
        $errors['status'] = 'Trạng thái không hợp lệ.';
    }
    return [$v, $errors];
}

function students_create(): void
{
    api_role([ROLE_ADMIN, ROLE_ACADEMIC]);
    [$v, $errors] = validate_student(api_body(), 0);
    if ($errors) {
        json_fail('Vui lòng kiểm tra lại các trường báo lỗi.', 422, $errors);
    }
    try {
        db()->prepare('INSERT INTO students (student_code, full_name, birth_date, gender, phone, email, address, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$v['student_code'], $v['full_name'], $v['birth_date'], $v['gender'], $v['phone'], $v['email'], $v['address'] === '' ? null : $v['address'], $v['status']]);
        $newId = (int) db()->lastInsertId();
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            json_fail('Mã học viên, số điện thoại hoặc email đã tồn tại. Vui lòng kiểm tra lại.', 409);
        }
        error_log('Lỗi thêm học viên (API): ' . $e->getMessage());
        json_fail('Không lưu được dữ liệu. Vui lòng thử lại sau.', 500);
    }
    log_activity('student_create', 'Thêm học viên ' . $v['student_code'] . ' - ' . $v['full_name']);
    json_ok(['id' => $newId, 'message' => 'Đã thêm học viên "' . $v['full_name'] . '".'], 201);
}

function students_update(): void
{
    api_role([ROLE_ADMIN, ROLE_ACADEMIC]);
    $id = query_id();
    if ($id <= 0 || !db_scalar('SELECT COUNT(*) FROM students WHERE id = ?', [$id])) {
        json_fail('Không tìm thấy học viên cần sửa.', 404);
    }
    [$v, $errors] = validate_student(api_body(), $id);
    if ($errors) {
        json_fail('Vui lòng kiểm tra lại các trường báo lỗi.', 422, $errors);
    }
    try {
        db()->prepare('UPDATE students SET student_code = ?, full_name = ?, birth_date = ?, gender = ?, phone = ?, email = ?, address = ?, status = ? WHERE id = ?')
            ->execute([$v['student_code'], $v['full_name'], $v['birth_date'], $v['gender'], $v['phone'], $v['email'], $v['address'] === '' ? null : $v['address'], $v['status'], $id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            json_fail('Mã học viên, số điện thoại hoặc email đã tồn tại. Vui lòng kiểm tra lại.', 409);
        }
        error_log('Lỗi sửa học viên (API): ' . $e->getMessage());
        json_fail('Không lưu được dữ liệu. Vui lòng thử lại sau.', 500);
    }
    log_activity('student_update', 'Cập nhật học viên ' . $v['student_code'] . ' - ' . $v['full_name']);
    json_ok(['id' => $id, 'message' => 'Đã cập nhật học viên "' . $v['full_name'] . '".']);
}

function students_delete(): void
{
    api_role([ROLE_ADMIN, ROLE_ACADEMIC]);
    $id = query_id();
    $stmt = db()->prepare('SELECT id, student_code, full_name FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) {
        json_fail('Học viên không tồn tại hoặc đã bị xóa.', 404);
    }
    if ((int) db_scalar('SELECT COUNT(*) FROM enrollments WHERE student_id = ?', [$id]) > 0) {
        json_fail('Không thể xóa "' . $s['full_name'] . '" vì học viên đã có đăng ký khóa học. Hãy chuyển trạng thái sang "Ngừng học".', 409);
    }
    try {
        db()->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
    } catch (PDOException $e) {
        error_log('Lỗi xóa học viên (API): ' . $e->getMessage());
        json_fail('Không thể xóa học viên này vì dữ liệu đang được sử dụng.', 409);
    }
    log_activity('student_delete', 'Xóa học viên ' . $s['student_code'] . ' - ' . $s['full_name']);
    json_ok(['message' => 'Đã xóa học viên "' . $s['full_name'] . '".']);
}
