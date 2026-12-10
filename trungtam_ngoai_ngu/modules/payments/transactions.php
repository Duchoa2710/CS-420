<?php
// Thanh toán online - Danh sách giao dịch online để đối soát. Kế toán và Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ACCOUNTANT, ROLE_ADMIN]);

const ONLINE_TXN_PER_PAGE = 15;
expire_stale_online_payments();

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['pending', 'success', 'failed', 'cancelled', 'expired', 'refunded'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';
$where = "(? = '' OR o.txn_ref LIKE ? ESCAPE '!' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR k.class_code LIKE ? ESCAPE '!')
          AND (? = '' OR o.status = ?)";
$params = [$q, $like, $like, $like, $like, $status, $status];
$from = "FROM online_payments o
         JOIN students s ON s.id = o.student_id
         JOIN tuition_payments tp ON tp.id = o.payment_id
         JOIN enrollments e ON e.id = tp.enrollment_id
         JOIN classes k ON k.id = e.class_id
         LEFT JOIN payment_receipts r ON r.id = o.receipt_id";

$total = (int) db_scalar("SELECT COUNT(*) $from WHERE $where", $params);
[$page, $pages, $offset] = paginate($total, ONLINE_TXN_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = ONLINE_TXN_PER_PAGE;

$stmt = db()->prepare(
    "SELECT o.txn_ref, o.amount, o.channel, o.status, o.created_at, o.fail_reason, r.receipt_code, r.id AS receipt_id, tp.id AS payment_id,
            s.student_code, s.full_name, k.class_code
     $from WHERE $where
     ORDER BY o.created_at DESC, o.id DESC LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Tổng quan toàn bộ giao dịch (không phụ thuộc bộ lọc)
$sum = db()->query(
    "SELECT COALESCE(SUM(CASE WHEN status = 'success' THEN amount END), 0) AS revenue,
            SUM(status = 'success') AS ok, SUM(status = 'pending') AS pending, SUM(status IN ('failed','cancelled','expired')) AS bad
       FROM online_payments"
)->fetch();

$query = ['q' => $q, 'status' => $status];
$pageTitle = 'Giao dịch thanh toán online';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Thu online thành công</div><div class="stat-value text-success"><?= e(format_money($sum['revenue'])) ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Giao dịch thành công</div><div class="stat-value"><?= (int) $sum['ok'] ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Đang chờ thanh toán</div><div class="stat-value text-warning"><?= (int) $sum['pending'] ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Thất bại / hủy / hết hạn</div><div class="stat-value text-secondary"><?= (int) $sum['bad'] ?></div></div></div></div>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã giao dịch, mã/tên học viên hoặc mã lớp">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <?php foreach (['pending' => 'Chờ thanh toán', 'success' => 'Thành công', 'failed' => 'Thất bại', 'cancelled' => 'Đã hủy', 'expired' => 'Hết hạn', 'refunded' => 'Đã hoàn / hủy biên lai'] as $code => $label): ?>
            <option value="<?= e($code) ?>"<?= $status === $code ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/payments/transactions.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Thời gian</th><th>Mã giao dịch</th><th>Học viên</th><th>Lớp</th><th>Hình thức</th><th class="text-end">Số tiền</th><th>Trạng thái</th><th>Biên lai</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Không có giao dịch nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="text-nowrap"><?= e(format_datetime($r['created_at'])) ?></td>
            <td class="text-nowrap"><code><?= e($r['txn_ref']) ?></code></td>
            <td><?= e($r['student_code']) ?> - <?= e($r['full_name']) ?></td>
            <td><?= e($r['class_code']) ?></td>
            <td class="small"><?= e(online_channel_label($r['channel'])) ?></td>
            <td class="text-end"><?= e(format_money($r['amount'])) ?></td>
            <td><?= online_status_badge($r['status']) ?><?php if ($r['fail_reason'] && in_array($r['status'], ['failed', 'expired'], true)): ?><div class="small text-muted"><?= e($r['fail_reason']) ?></div><?php endif; ?></td>
            <td class="text-nowrap"><?php if ($r['receipt_code']): ?>
              <a href="<?= e(url('modules/tuition/receipt.php?id=' . (int) $r['receipt_id'])) ?>" target="_blank"><?= e($r['receipt_code']) ?></a>
            <?php else: ?><span class="text-muted">-</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> giao dịch</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
