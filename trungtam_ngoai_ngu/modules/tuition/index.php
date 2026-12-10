<?php
// 4.10 Quản lý học phí - Danh sách học phí của học viên, tổng hợp, tìm kiếm, lọc. Kế toán và Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../enrollments/_helpers.php';   // tuition_badge()
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ACCOUNTANT, ROLE_ADMIN]);

const TUITION_PER_PAGE = 10;

$q       = trim((string) ($_GET['q'] ?? ''));
$classId = (int) ($_GET['class'] ?? 0);
$status  = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['unpaid', 'partial', 'paid'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';
$params = [$q, $like, $like, $like, $status, $status, $classId, $classId];

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM tuition_payments tp
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN students s ON s.id = e.student_id
       JOIN classes k ON k.id = e.class_id
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR k.class_code LIKE ? ESCAPE '!')
        AND (? = '' OR tp.status = ?)
        AND (? = 0 OR e.class_id = ?)",
    $params
);
[$page, $pages, $offset] = paginate($total, TUITION_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = TUITION_PER_PAGE;

$stmt = db()->prepare(
    "SELECT tp.id, tp.amount_due, tp.amount_paid, tp.status, tp.last_paid_date,
            s.student_code, s.full_name, k.class_code, c.course_code
       FROM tuition_payments tp
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN students s ON s.id = e.student_id
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR k.class_code LIKE ? ESCAPE '!')
        AND (? = '' OR tp.status = ?)
        AND (? = 0 OR e.class_id = ?)
      ORDER BY CASE tp.status WHEN 'unpaid' THEN 0 WHEN 'partial' THEN 1 ELSE 2 END, s.student_code ASC, tp.id ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sum = db()->query(
    "SELECT COALESCE(SUM(amount_due), 0) AS due, COALESCE(SUM(amount_paid), 0) AS paid,
            COALESCE(SUM(CASE WHEN status <> 'paid' THEN 1 ELSE 0 END), 0) AS open_count
       FROM tuition_payments"
)->fetch();
$classes = db()->query('SELECT id, class_code FROM classes ORDER BY class_code')->fetchAll();
$query = ['q' => $q, 'class' => $classId ?: '', 'status' => $status];

$pageTitle = 'Quản lý học phí';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body py-3">
    <div class="text-muted small">Tổng phải thu</div><div class="fs-5 fw-bold text-primary"><?= e(format_money($sum['due'])) ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body py-3">
    <div class="text-muted small">Đã thu</div><div class="fs-5 fw-bold text-success"><?= e(format_money($sum['paid'])) ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body py-3">
    <div class="text-muted small">Còn phải thu</div><div class="fs-5 fw-bold text-danger"><?= e(format_money((float) $sum['due'] - (float) $sum['paid'])) ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body py-3">
    <div class="text-muted small">Khoản chưa đóng đủ</div><div class="fs-5 fw-bold text-warning-emphasis"><?= (int) $sum['open_count'] ?></div></div></div></div>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã HV, họ tên hoặc mã lớp">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="class">Lớp</label>
        <select class="form-select" id="class" name="class">
          <option value="0">Tất cả</option>
          <?php foreach ($classes as $k): ?><option value="<?= (int) $k['id'] ?>"<?= $classId === (int) $k['id'] ? ' selected' : '' ?>><?= e($k['class_code']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <option value="unpaid"<?= $status === 'unpaid' ? ' selected' : '' ?>>Chưa đóng</option>
          <option value="partial"<?= $status === 'partial' ? ' selected' : '' ?>>Đóng một phần</option>
          <option value="paid"<?= $status === 'paid' ? ' selected' : '' ?>>Đã đóng đủ</option>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/tuition/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Mã HV</th><th>Học viên</th><th>Lớp</th><th class="text-end">Phải đóng</th><th class="text-end">Đã đóng</th><th class="text-end">Còn lại</th><th>Trạng thái</th><th>Ngày đóng gần nhất</th><th class="text-end">Thao tác</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Không có khoản học phí nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): $left = (float) $r['amount_due'] - (float) $r['amount_paid']; ?>
          <tr>
            <td class="fw-semibold"><?= e($r['student_code']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td class="text-nowrap"><?= e($r['class_code']) ?></td>
            <td class="text-end text-nowrap"><?= e(format_money($r['amount_due'])) ?></td>
            <td class="text-end text-nowrap"><?= e(format_money($r['amount_paid'])) ?></td>
            <td class="text-end text-nowrap <?= $left > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($left)) ?></td>
            <td><?= tuition_badge($r['status']) ?></td>
            <td class="text-nowrap"><?= $r['last_paid_date'] ? e(format_date($r['last_paid_date'])) : '<span class="text-muted">-</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/tuition/detail.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-receipt"></i> Chi tiết</a>
              <?php if ($r['status'] !== 'paid'): ?>
                <a class="btn btn-sm btn-success" href="<?= e(url('modules/tuition/pay.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-cash-coin"></i> Thu tiền</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> khoản học phí</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
