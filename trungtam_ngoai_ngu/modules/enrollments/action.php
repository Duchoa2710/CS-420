<?php
// 4.7 Đăng ký khóa học - Xử lý Đăng ký / Hủy đăng ký (chỉ nhận POST). Chỉ Học viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

$action  = (string) ($_POST['action'] ?? '');
$classId = (int) ($_POST['class_id'] ?? 0);
$from    = (string) ($_POST['from'] ?? '');

// Nơi quay lại khi thất bại (chỉ nhận giá trị trong danh sách cho phép)
$failUrl = 'modules/enrollments/my.php';
if ($from === 'register') {
    $failUrl = 'modules/enrollments/register.php';
} elseif ($from === 'detail' && $classId > 0) {
    $failUrl = 'modules/enrollments/detail.php?id=' . $classId;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($failUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($failUrl);
}

$student = get_student_profile();
if (!$student) {
    set_flash('danger', 'Tài khoản của bạn chưa liên kết với hồ sơ học viên. Vui lòng liên hệ Giáo vụ.');
    redirect($failUrl);
}
if ($student['status'] !== 'active') {
    set_flash('danger', 'Hồ sơ của bạn đang ở trạng thái "Ngừng học" nên không thể thực hiện thao tác này.');
    redirect($failUrl);
}
$studentId = (int) $student['id'];
$pdo = db();

if ($action === 'register') {
    try {
        $pdo->beginTransaction();

        // Khóa dòng của lớp để 2 học viên đăng ký cùng lúc không làm vượt sĩ số
        $stmt = $pdo->prepare('SELECT k.id, k.class_code, c.tuition_fee FROM classes k JOIN courses c ON c.id = k.course_id WHERE k.id = ? FOR UPDATE');
        $stmt->execute([$classId]);
        $class = $stmt->fetch();
        if (!$class) {
            $pdo->rollBack();
            set_flash('danger', 'Lớp học không tồn tại.');
            redirect($failUrl);
        }

        $reason = register_blocker($studentId, $classId);   // kiểm tra lại toàn bộ điều kiện trong transaction
        if ($reason !== null) {
            $pdo->rollBack();
            set_flash('danger', 'Không thể đăng ký: ' . $reason);
            redirect($failUrl);
        }

        // Từng đăng ký rồi hủy -> dùng lại dòng cũ; chưa từng -> tạo mới
        $stmt = $pdo->prepare('SELECT id FROM enrollments WHERE student_id = ? AND class_id = ?');
        $stmt->execute([$studentId, $classId]);
        $old = $stmt->fetchColumn();
        if ($old !== false) {
            $enrollmentId = (int) $old;
            $pdo->prepare("UPDATE enrollments SET status = 'registered', enrolled_at = NOW() WHERE id = ?")->execute([$enrollmentId]);
            $pdo->prepare('DELETE FROM tuition_payments WHERE enrollment_id = ? AND amount_paid = 0')->execute([$enrollmentId]);
        } else {
            $pdo->prepare("INSERT INTO enrollments (student_id, class_id, status) VALUES (?, ?, 'registered')")->execute([$studentId, $classId]);
            $enrollmentId = (int) $pdo->lastInsertId();
        }
        // Tạo dòng học phí cần đóng theo học phí khóa học tại thời điểm đăng ký
        $pdo->prepare("INSERT INTO tuition_payments (enrollment_id, amount_due, amount_paid, status) VALUES (?, ?, 0, 'unpaid')")
            ->execute([$enrollmentId, $class['tuition_fee']]);
        $pdo->commit();

        log_activity('enroll', $student['full_name'] . ' đăng ký lớp ' . $class['class_code']);
        set_flash('success', 'Đăng ký lớp ' . $class['class_code'] . ' thành công. Học phí cần đóng: ' . format_money($class['tuition_fee']) . '.');
        redirect('modules/enrollments/my.php');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Lỗi đăng ký khóa học: ' . $e->getMessage());
        set_flash('danger', $e->getCode() === '23000'
            ? 'Bạn đã đăng ký lớp này rồi.'
            : 'Không đăng ký được. Vui lòng thử lại sau.');
        redirect($failUrl);
    }
} elseif ($action === 'cancel') {
    $enrollmentId = (int) ($_POST['enrollment_id'] ?? 0);

    // Điều kiện "student_id = ?" đảm bảo học viên chỉ hủy được đăng ký của CHÍNH mình
    $stmt = $pdo->prepare(
        'SELECT e.id, e.status, k.status AS class_status, k.class_code, tp.amount_paid
           FROM enrollments e
           JOIN classes k ON k.id = e.class_id
           LEFT JOIN tuition_payments tp ON tp.enrollment_id = e.id
          WHERE e.id = ? AND e.student_id = ?'
    );
    $stmt->execute([$enrollmentId, $studentId]);
    $row = $stmt->fetch();

    if (!$row) {
        set_flash('danger', 'Không tìm thấy đăng ký của bạn.');
    } elseif ($row['status'] !== 'registered') {
        set_flash('danger', 'Chỉ hủy được đăng ký đang ở trạng thái "Đã đăng ký".');
    } elseif ($row['class_status'] !== 'open') {
        set_flash('danger', 'Lớp ' . $row['class_code'] . ' đã khai giảng nên không thể hủy đăng ký.');
    } elseif ((float) ($row['amount_paid'] ?? 0) > 0) {
        set_flash('danger', 'Bạn đã đóng học phí cho lớp ' . $row['class_code'] . '. Vui lòng liên hệ kế toán hoặc giáo vụ để được hỗ trợ hủy.');
    } else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE enrollments SET status = 'cancelled' WHERE id = ?")->execute([$enrollmentId]);
            $pdo->prepare('DELETE FROM tuition_payments WHERE enrollment_id = ?')->execute([$enrollmentId]);
            $pdo->commit();
            log_activity('enroll_cancel', $student['full_name'] . ' hủy đăng ký lớp ' . $row['class_code']);
            set_flash('success', 'Đã hủy đăng ký lớp ' . $row['class_code'] . '.');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Lỗi hủy đăng ký: ' . $e->getMessage());
            set_flash('danger', 'Không hủy được đăng ký. Vui lòng thử lại sau.');
        }
    }
    redirect('modules/enrollments/my.php');
} else {
    set_flash('danger', 'Thao tác không hợp lệ.');
}
redirect($failUrl);
