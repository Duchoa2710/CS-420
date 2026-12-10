<?php
// Tài liệu học tập của một lớp. Giáo viên phụ trách: thêm/xóa tài liệu (lớp chưa đóng). Học viên của lớp: chỉ xem.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_TEACHER, ROLE_STUDENT]);
$isTeacher = $me['role'] === ROLE_TEACHER;

$classId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = db()->prepare(
    'SELECT k.id, k.class_code, k.name, k.status, k.teacher_id, k.delivery_mode, k.meeting_url, k.meeting_info, c.name AS course_name
       FROM classes k JOIN courses c ON c.id = k.course_id WHERE k.id = ?'
);
$stmt->execute([$classId]);
$class = $stmt->fetch();

// Quyền xem: giáo viên phụ trách lớp, hoặc học viên đã đăng ký lớp (không tính đã hủy). Không có quyền -> báo như "không tìm thấy".
$allowed = false;
if ($class) {
    if ($isTeacher) {
        $allowed = (int) $class['teacher_id'] === (int) (current_teacher_id() ?? 0);
    } else {
        $allowed = (int) db_scalar("SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND student_id = ? AND status <> 'cancelled'", [$classId, current_student_id() ?? 0]) > 0;
    }
}
if (!$allowed) {
    set_flash('danger', 'Không tìm thấy lớp học hoặc bạn không có quyền xem tài liệu của lớp này.');
    redirect('modules/materials/index.php');
}
$canEdit = $isTeacher && $class['status'] !== 'closed';
$selfUrl = 'modules/materials/class.php?id=' . $classId;

$v = ['title' => '', 'url' => '', 'material_type' => 'document', 'description' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) {
        set_flash('danger', $isTeacher ? 'Lớp đã đóng nên không thể thêm hoặc xóa tài liệu.' : 'Bạn chỉ được xem tài liệu.');
        redirect($selfUrl);
    }
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            $materialId = (int) ($_POST['material_id'] ?? 0);
            $stmt = db()->prepare('SELECT id, title FROM class_materials WHERE id = ? AND class_id = ?');
            $stmt->execute([$materialId, $classId]);
            $m = $stmt->fetch();
            if (!$m) {
                set_flash('danger', 'Tài liệu không tồn tại hoặc đã bị xóa.');
            } else {
                try {
                    db()->prepare('DELETE FROM class_materials WHERE id = ?')->execute([$materialId]);
                    log_activity('material_delete', 'Xóa tài liệu "' . $m['title'] . '" lớp ' . $class['class_code']);
                    set_flash('success', 'Đã xóa tài liệu "' . $m['title'] . '".');
                } catch (PDOException $e) {
                    error_log('Lỗi xóa tài liệu: ' . $e->getMessage());
                    set_flash('danger', 'Không xóa được tài liệu. Vui lòng thử lại sau.');
                }
            }
            redirect($selfUrl);
        } elseif ($action === 'add') {
            $v['title']         = normalize_spaces((string) ($_POST['title'] ?? ''));
            $v['url']           = trim((string) ($_POST['url'] ?? ''));
            $v['material_type'] = (string) ($_POST['material_type'] ?? '');
            $v['description']   = trim((string) ($_POST['description'] ?? ''));

            if ($v['title'] === '') {
                $errors['title'] = 'Vui lòng nhập tiêu đề tài liệu.';
            } elseif (mb_strlen($v['title']) > MATERIAL_TITLE_MAX) {
                $errors['title'] = 'Tiêu đề không được quá ' . MATERIAL_TITLE_MAX . ' ký tự.';
            }
            if ($v['url'] === '') {
                $errors['url'] = 'Vui lòng nhập link tài liệu.';
            } elseif (!is_valid_material_url($v['url'])) {
                $errors['url'] = 'Link không hợp lệ: phải bắt đầu bằng http:// hoặc https:// và tối đa ' . MATERIAL_URL_MAX . ' ký tự.';
            }
            if (!isset(material_types()[$v['material_type']])) {
                $errors['material_type'] = 'Vui lòng chọn loại tài liệu.';
            }
            if (mb_strlen($v['description']) > MATERIAL_DESC_MAX) {
                $errors['description'] = 'Mô tả không được quá ' . MATERIAL_DESC_MAX . ' ký tự.';
            }
            if (!$errors && (int) db_scalar('SELECT COUNT(*) FROM class_materials WHERE class_id = ?', [$classId]) >= MATERIAL_MAX_PER_CLASS) {
                $errors['general'] = 'Mỗi lớp tối đa ' . MATERIAL_MAX_PER_CLASS . ' tài liệu. Hãy xóa bớt tài liệu cũ.';
            }
            if (!$errors) {
                try {
                    db()->prepare('INSERT INTO class_materials (class_id, title, url, material_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$classId, $v['title'], $v['url'], $v['material_type'], $v['description'] === '' ? null : $v['description'], $me['id']]);
                    log_activity('material_add', 'Đăng tài liệu "' . $v['title'] . '" lớp ' . $class['class_code']);
                    set_flash('success', 'Đã đăng tài liệu "' . $v['title'] . '".');
                    redirect($selfUrl);
                } catch (PDOException $e) {
                    error_log('Lỗi thêm tài liệu: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được tài liệu. Vui lòng thử lại sau.';
                }
            }
        } else {
            $errors['general'] = 'Thao tác không hợp lệ.';
        }
    }
}

$stmt = db()->prepare(
    'SELECT m.id, m.title, m.url, m.material_type, m.description, m.created_at, u.full_name AS author
       FROM class_materials m LEFT JOIN users u ON u.id = m.created_by
      WHERE m.class_id = ? ORDER BY m.created_at DESC, m.id DESC'
);
$stmt->execute([$classId]);
$materials = $stmt->fetchAll();

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = 'Tài liệu lớp ' . $class['class_code'];
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h5 class="mb-1"><?= e($class['class_code']) ?> - <?= e($class['name']) ?></h5>
      <div class="text-muted small"><?= e($class['course_name']) ?> &middot; <?= class_status_badge($class['status']) ?> <?= delivery_badge($class['delivery_mode']) ?></div>
      <?php if ($class['delivery_mode'] === 'online' && $class['meeting_info']): ?>
        <div class="small text-muted mt-1"><i class="bi bi-info-circle"></i> <?= e($class['meeting_info']) ?></div>
      <?php endif; ?>
    </div>
    <div class="d-flex gap-2">
      <?php if ($class['status'] !== 'closed'): ?><?= meeting_join_button($class['delivery_mode'], $class['meeting_url'], '') ?><?php endif; ?>
      <a href="<?= e(url('modules/materials/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Danh sách lớp</a>
    </div>
  </div>
</div>

<div class="row g-3">
  <?php if ($canEdit): ?>
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-plus-circle text-primary"></i> Đăng tài liệu mới</div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url($selfUrl)) ?>" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="id" value="<?= (int) $classId ?>">
          <div class="mb-3">
            <label class="form-label" for="title">Tiêu đề <span class="text-danger">*</span></label>
            <input type="text" class="form-control<?= $inv('title') ?>" id="title" name="title" maxlength="<?= MATERIAL_TITLE_MAX ?>" value="<?= e($v['title']) ?>">
            <div class="invalid-feedback"><?= e($errors['title'] ?? '') ?></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="url">Link <span class="text-danger">*</span></label>
            <input type="text" class="form-control<?= $inv('url') ?>" id="url" name="url" maxlength="<?= MATERIAL_URL_MAX ?>" value="<?= e($v['url']) ?>" placeholder="https://drive.google.com/...">
            <div class="invalid-feedback"><?= e($errors['url'] ?? '') ?></div>
            <div class="form-text">Dán link Google Drive, YouTube, OneDrive... (nhớ bật quyền xem cho học viên).</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="material_type">Loại <span class="text-danger">*</span></label>
            <select class="form-select<?= $inv('material_type') ?>" id="material_type" name="material_type">
              <?php foreach (material_types() as $code => $t): ?>
                <option value="<?= e($code) ?>"<?= $v['material_type'] === $code ? ' selected' : '' ?>><?= e($t[0]) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"><?= e($errors['material_type'] ?? '') ?></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="description">Mô tả</label>
            <input type="text" class="form-control<?= $inv('description') ?>" id="description" name="description" maxlength="<?= MATERIAL_DESC_MAX ?>" value="<?= e($v['description']) ?>">
            <div class="invalid-feedback"><?= e($errors['description'] ?? '') ?></div>
          </div>
          <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Đăng tài liệu</button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="<?= $canEdit ? 'col-lg-8' : 'col-12' ?>">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-folder2-open text-primary"></i> Danh sách tài liệu (<?= count($materials) ?>)</div>
      <?php if ($isTeacher && !$canEdit): ?>
        <div class="alert alert-secondary m-3 mb-0 py-2 small">Lớp đã đóng nên chỉ xem, không thêm hoặc xóa được tài liệu.</div>
      <?php endif; ?>
      <div class="list-group list-group-flush">
        <?php if (!$materials): ?>
          <div class="list-group-item text-center text-muted py-4">Lớp chưa có tài liệu nào.</div>
        <?php endif; ?>
        <?php foreach ($materials as $m): ?>
          <div class="list-group-item d-flex justify-content-between align-items-start gap-3">
            <div>
              <div class="mb-1"><?= material_badge($m['material_type']) ?>
                <a class="fw-semibold ms-1" href="<?= e($m['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($m['title']) ?> <i class="bi bi-box-arrow-up-right small"></i></a></div>
              <?php if ($m['description']): ?><div class="small"><?= e($m['description']) ?></div><?php endif; ?>
              <div class="small text-muted">Đăng ngày <?= e(format_datetime($m['created_at'])) ?><?= $m['author'] ? ' bởi ' . e($m['author']) : '' ?></div>
            </div>
            <?php if ($canEdit): ?>
              <form method="post" action="<?= e(url($selfUrl)) ?>" class="flex-shrink-0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $classId ?>">
                <input type="hidden" name="material_id" value="<?= (int) $m['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Xóa tài liệu '<?= e($m['title']) ?>'?"><i class="bi bi-trash"></i> Xóa</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
