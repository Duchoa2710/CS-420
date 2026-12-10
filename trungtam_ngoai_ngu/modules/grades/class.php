<?php
// 4.11 Quản lý điểm số - Nhập / sửa điểm cho cả lớp trong một lần lưu. Chỉ Giáo viên của lớp đó.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_TEACHER]);

$teacherId = current_teacher_id();
$classId = (int) ($_GET['id'] ?? 0);

// Chỉ lấy được lớp do CHÍNH giáo viên này phụ trách (lớp của người khác hoặc không tồn tại đều báo giống nhau)
$stmt = db()->prepare(
    'SELECT k.id, k.class_code, k.name, k.status, c.name AS course_name
       FROM classes k JOIN courses c ON c.id = k.course_id
      WHERE k.id = ? AND k.teacher_id = ?'
);
$stmt->execute([$classId, $teacherId ?? 0]);
$class = $stmt->fetch();
if (!$class) {
    set_flash('danger', 'Không tìm thấy lớp hoặc bạn không được phân công lớp này.');
    redirect('modules/grades/index.php');
}
if ($class['status'] === 'open') {
    set_flash('warning', 'Lớp ' . $class['class_code'] . ' chưa khai giảng nên chưa nhập điểm được.');
    redirect('modules/grades/index.php');
}
$editable = $class['status'] === 'ongoing';   // lớp đã đóng: chỉ xem

// Học viên đang học / đã hoàn thành của lớp, kèm điểm hiện có
$stmt = db()->prepare(
    "SELECT e.id AS enrollment_id, e.status AS enroll_status, s.student_code, s.full_name,
            g.id AS grade_id, g.test_score, g.final_score, g.updated_at
       FROM enrollments e
       JOIN students s ON s.id = e.student_id
       LEFT JOIN grades g ON g.enrollment_id = e.id
      WHERE e.class_id = ? AND e.status IN ('studying', 'completed')
      ORDER BY s.student_code"
);
$stmt->execute([$classId]);
$students = $stmt->fetchAll();

$input = [];    // giá trị hiển thị trong ô nhập: [mã đăng ký => ['test' => '...', 'final' => '...']]
foreach ($students as $s) {
    $input[(int) $s['enrollment_id']] = ['test' => format_score($s['test_score']) === '-' ? '' : format_score($s['test_score']),
                                         'final' => format_score($s['final_score']) === '-' ? '' : format_score($s['final_score'])];
}
$errors = [];   // [mã đăng ký => ['test' => lỗi, 'final' => lỗi]]
$general = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$editable) {
        set_flash('danger', 'Lớp đã đóng nên không thể sửa điểm.');
        redirect('modules/grades/class.php?id=' . $classId);
    }
    if (!csrf_verify()) {
        $general = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $postedTest  = is_array($_POST['test'] ?? null) ? $_POST['test'] : [];
        $postedFinal = is_array($_POST['final'] ?? null) ? $_POST['final'] : [];
        $changes = [];   // các dòng cần ghi

        // Chỉ xử lý các mã đăng ký THUỘC lớp này; mã lạ do người dùng sửa form sẽ bị bỏ qua
        foreach ($students as $s) {
            $eid = (int) $s['enrollment_id'];
            $rawTest  = array_key_exists($eid, $postedTest)  ? (string) $postedTest[$eid]  : $input[$eid]['test'];
            $rawFinal = array_key_exists($eid, $postedFinal) ? (string) $postedFinal[$eid] : $input[$eid]['final'];
            $input[$eid] = ['test' => trim($rawTest), 'final' => trim($rawFinal)];

            [$okT, $hT, $errT] = parse_score($rawTest);
            [$okF, $hF, $errF] = parse_score($rawFinal);
            if (!$okT) { $errors[$eid]['test'] = $errT; }
            if (!$okF) { $errors[$eid]['final'] = $errF; }
            if ($okT && $okF) {
                $oldT = score_to_hundredths($s['test_score']);
                $oldF = score_to_hundredths($s['final_score']);
                if ($hT !== $oldT || $hF !== $oldF) {
                    $changes[] = ['eid' => $eid, 'grade_id' => $s['grade_id'], 'test' => $hT, 'final' => $hF, 'name' => $s['full_name']];
                }
            }
        }

        if ($errors) {
            $general = 'Có điểm không hợp lệ, chưa lưu gì cả. Vui lòng sửa các ô báo lỗi rồi lưu lại.';
        } elseif (!$changes) {
            set_flash('info', 'Không có thay đổi nào để lưu.');
            redirect('modules/grades/class.php?id=' . $classId);
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                foreach ($changes as $c) {
                    if ($c['test'] === null && $c['final'] === null) {
                        // Xóa hết điểm của học viên -> bỏ dòng điểm
                        if ($c['grade_id']) {
                            $pdo->prepare('DELETE FROM grades WHERE id = ?')->execute([$c['grade_id']]);
                        }
                    } elseif ($c['grade_id']) {
                        $pdo->prepare('UPDATE grades SET test_score = ?, final_score = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')
                            ->execute([hundredths_to_db($c['test']), hundredths_to_db($c['final']), $me['id'], $c['grade_id']]);
                    } else {
                        $pdo->prepare('INSERT INTO grades (enrollment_id, test_score, final_score, updated_by) VALUES (?, ?, ?, ?)')
                            ->execute([$c['eid'], hundredths_to_db($c['test']), hundredths_to_db($c['final']), $me['id']]);
                    }
                }
                $pdo->commit();
                log_activity('grade_update', 'Cập nhật điểm ' . count($changes) . ' học viên lớp ' . $class['class_code']);
                set_flash('success', 'Đã lưu điểm cho ' . count($changes) . ' học viên.');
                redirect('modules/grades/class.php?id=' . $classId);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Lỗi lưu điểm: ' . $e->getMessage());
                $general = 'Không lưu được điểm. Vui lòng thử lại sau.';
            }
        }
    }
}

// Thống kê lớp từ điểm đã lưu
$passCount = $failCount = $noResult = 0;
foreach ($students as $s) {
    $res = grade_result(grade_average_tenths(score_to_hundredths($s['test_score']), score_to_hundredths($s['final_score'])));
    if ($res === 'pass') { $passCount++; } elseif ($res === 'fail') { $failCount++; } else { $noResult++; }
}

$pageTitle = 'Điểm lớp ' . $class['class_code'];
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body d-flex justify-content-between flex-wrap gap-2">
    <div>
      <h5 class="mb-1"><?= e($class['class_code']) ?> - <?= e($class['name']) ?> <?= class_status_badge($class['status']) ?></h5>
      <div class="text-muted small"><?= e($class['course_name']) ?> | <?= count($students) ?> học viên |
        <span class="text-success"><?= $passCount ?> đạt</span>, <span class="text-danger"><?= $failCount ?> chưa đạt</span>, <?= $noResult ?> chưa có kết quả</div>
    </div>
    <a href="<?= e(url('modules/grades/index.php')) ?>" class="btn btn-outline-secondary align-self-start"><i class="bi bi-arrow-left"></i> Quay lại</a>
  </div>
</div>

<?php if (!$editable): ?>
  <div class="alert alert-info"><i class="bi bi-lock"></i> Lớp đã đóng nên điểm chỉ để xem, không thể chỉnh sửa.</div>
<?php endif; ?>
<?php if ($general): ?><div class="alert alert-danger"><?= e($general) ?></div><?php endif; ?>

<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table align-middle mb-0" id="gradeTable">
        <thead>
          <tr><th>Mã HV</th><th>Họ tên</th><th style="width:150px">Điểm kiểm tra (0-10)</th><th style="width:150px">Điểm cuối khóa (0-10)</th>
              <th class="text-center">Tổng kết</th><th>Kết quả</th><th>Cập nhật lần cuối</th></tr>
        </thead>
        <tbody>
          <?php if (!$students): ?><tr><td colspan="7" class="text-center text-muted py-4">Lớp chưa có học viên đang học.</td></tr><?php endif; ?>
          <?php foreach ($students as $s):
              $eid = (int) $s['enrollment_id'];
              $avg = grade_average_tenths(score_to_hundredths($s['test_score']), score_to_hundredths($s['final_score'])); ?>
            <tr data-row>
              <td class="fw-semibold"><?= e($s['student_code']) ?></td>
              <td><?= e($s['full_name']) ?></td>
              <td>
                <input type="text" inputmode="decimal" class="form-control form-control-sm<?= isset($errors[$eid]['test']) ? ' is-invalid' : '' ?>"
                       name="test[<?= $eid ?>]" value="<?= e($input[$eid]['test']) ?>" data-test<?= $editable ? '' : ' disabled' ?>>
                <?php if (isset($errors[$eid]['test'])): ?><div class="invalid-feedback d-block"><?= e($errors[$eid]['test']) ?></div><?php endif; ?>
              </td>
              <td>
                <input type="text" inputmode="decimal" class="form-control form-control-sm<?= isset($errors[$eid]['final']) ? ' is-invalid' : '' ?>"
                       name="final[<?= $eid ?>]" value="<?= e($input[$eid]['final']) ?>" data-final<?= $editable ? '' : ' disabled' ?>>
                <?php if (isset($errors[$eid]['final'])): ?><div class="invalid-feedback d-block"><?= e($errors[$eid]['final']) ?></div><?php endif; ?>
              </td>
              <td class="text-center fw-semibold" data-avg><?= e(format_tenths($avg)) ?></td>
              <td data-result><?= grade_result_badge(grade_result($avg)) ?></td>
              <td class="small text-muted text-nowrap"><?= $s['updated_at'] ? e(format_datetime($s['updated_at'])) : '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($editable && $students): ?>
      <div class="card-footer bg-white d-flex align-items-center gap-3">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Lưu điểm cả lớp</button>
        <span class="small text-muted">Để trống ô = chưa có điểm. Cột Tổng kết và Kết quả ở trên là xem trước, kết quả chính thức tính khi lưu.</span>
      </div>
    <?php endif; ?>
  </div>
</form>

<script>
// Xem trước điểm tổng kết ngay khi gõ (cùng công thức với máy chủ: 40% kiểm tra + 60% cuối khóa, làm tròn 0.1, đạt >= 5.0)
(function () {
  function parse(v) {
    v = v.trim();
    if (v === '') return {ok: true, h: null};
    if (!/^\d{1,2}([.,]\d{1,2})?$/.test(v)) return {ok: false};
    var h = Math.round(parseFloat(v.replace(',', '.')) * 100);
    return (h < 0 || h > 1000) ? {ok: false} : {ok: true, h: h};
  }
  var badge = {
    pass: '<span class="badge bg-success-subtle text-success-emphasis">Đạt</span>',
    fail: '<span class="badge bg-danger-subtle text-danger-emphasis">Chưa đạt</span>',
    none: '<span class="badge bg-secondary-subtle text-secondary-emphasis">Chưa có kết quả</span>'
  };
  document.querySelectorAll('tr[data-row]').forEach(function (row) {
    var t = row.querySelector('[data-test]'), f = row.querySelector('[data-final]');
    function refresh() {
      var a = parse(t.value), b = parse(f.value), avgCell = row.querySelector('[data-avg]'), resCell = row.querySelector('[data-result]');
      if (!a.ok || !b.ok || a.h === null || b.h === null) { avgCell.textContent = '-'; resCell.innerHTML = badge.none; return; }
      var tenths = Math.floor((40 * a.h + 60 * b.h + 500) / 1000);
      avgCell.textContent = (tenths / 10).toFixed(1).replace('.', ',');
      resCell.innerHTML = tenths >= 50 ? badge.pass : badge.fail;
    }
    t.addEventListener('input', refresh); f.addEventListener('input', refresh);
  });
})();
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
