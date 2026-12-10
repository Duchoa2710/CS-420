// Trang Quản lý học viên: tìm kiếm, lọc, phân trang, thêm/sửa (modal), xóa.
const StudentsPage = (() => {
  const { esc } = UI;
  const view = { q: '', status: '', page: 1 };
  let root = null;
  let modal = null;
  let modalEl = null;

  const GENDERS = [['male', 'Nam'], ['female', 'Nữ'], ['other', 'Khác']];

  function field(name, label, control, extra) {
    return '<div class="' + (extra || 'col-md-6') + '"><label class="form-label" for="st_' + name + '">' + label + '</label>' + control +
      '<div class="invalid-feedback" data-error-for="' + name + '"></div></div>';
  }

  function ensureModal() {
    if (modalEl) return;
    modalEl = document.createElement('div');
    modalEl.className = 'modal fade';
    modalEl.tabIndex = -1;
    modalEl.innerHTML =
      '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><form id="studentForm" novalidate>' +
      '<div class="modal-header"><h5 class="modal-title" id="studentModalTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>' +
      '<div class="modal-body"><div class="row g-3">' +
      field('student_code', 'Mã học viên <span class="text-danger">*</span>', '<input class="form-control" id="st_student_code" name="student_code" maxlength="20">') +
      field('full_name', 'Họ và tên <span class="text-danger">*</span>', '<input class="form-control" id="st_full_name" name="full_name" maxlength="100">') +
      field('birth_date', 'Ngày sinh <span class="text-danger">*</span>', '<input type="date" class="form-control" id="st_birth_date" name="birth_date">') +
      field('gender', 'Giới tính <span class="text-danger">*</span>', '<select class="form-select" id="st_gender" name="gender"><option value="">-- Chọn --</option>' +
        GENDERS.map((g) => '<option value="' + g[0] + '">' + g[1] + '</option>').join('') + '</select>') +
      field('phone', 'Số điện thoại <span class="text-danger">*</span>', '<input class="form-control" id="st_phone" name="phone" maxlength="10" inputmode="numeric" placeholder="0905123456">') +
      field('email', 'Email <span class="text-danger">*</span>', '<input class="form-control" id="st_email" name="email" maxlength="100" placeholder="ten@gmail.com">') +
      field('address', 'Địa chỉ', '<input class="form-control" id="st_address" name="address" maxlength="255">', 'col-md-8') +
      field('status', 'Trạng thái', '<select class="form-select" id="st_status" name="status"><option value="active">Đang học</option><option value="inactive">Ngừng học</option></select>', 'col-md-4') +
      '</div><div class="alert alert-danger d-none mt-3 mb-0" id="studentFormError"></div></div>' +
      '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>' +
      '<button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Lưu</button></div></form></div></div>';
    document.body.appendChild(modalEl);
    modal = new bootstrap.Modal(modalEl);
    modalEl.querySelector('#studentForm').addEventListener('submit', onSubmit);
  }

  let editingId = 0;

  async function openForm(id) {
    ensureModal();
    const form = modalEl.querySelector('#studentForm');
    form.reset();
    UI.showErrors(form, {});
    modalEl.querySelector('#studentFormError').classList.add('d-none');
    editingId = id || 0;
    modalEl.querySelector('#studentModalTitle').textContent = id ? 'Sửa học viên' : 'Thêm học viên';
    try {
      if (id) {
        const s = await Api.get('students', { id });
        ['student_code', 'full_name', 'birth_date', 'gender', 'phone', 'email', 'address', 'status'].forEach((k) => {
          form.elements[k].value = s[k] === null ? '' : s[k];
        });
      } else {
        const c = await Api.get('students/next-code');
        form.elements.student_code.value = c.code;
      }
    } catch (e) {
      UI.toast(e.message, 'danger');
      return;
    }
    modal.show();
  }

  async function onSubmit(ev) {
    ev.preventDefault();
    const form = ev.target;
    const btn = form.querySelector('button[type=submit]');
    const box = modalEl.querySelector('#studentFormError');
    box.classList.add('d-none');
    UI.setBusy(btn, true, 'Đang lưu...');
    try {
      const data = UI.formData(form);
      const r = editingId ? await Api.put('students', data, { id: editingId }) : await Api.post('students', data);
      modal.hide();
      UI.toast(r.message, 'success');
      await load();
    } catch (e) {
      if (e.status === 422) {
        UI.showErrors(form, e.errors);
      } else {
        box.textContent = e.message;
        box.classList.remove('d-none');
      }
    } finally {
      UI.setBusy(btn, false);
    }
  }

  async function remove(id, name) {
    if (!(await UI.confirmDialog('Xóa học viên "' + name + '"? Thao tác này không thể hoàn tác.', 'Xóa'))) return;
    try {
      const r = await Api.del('students', { id });
      UI.toast(r.message, 'success');
      await load();
    } catch (e) {
      UI.toast(e.message, 'danger');
    }
  }

  function rows(items) {
    if (!items.length) return '<tr><td colspan="9" class="text-center text-muted py-4">Không có học viên nào phù hợp.</td></tr>';
    return items.map((s) =>
      '<tr><td class="fw-semibold">' + esc(s.student_code) + '</td><td>' + esc(s.full_name) + '</td>' +
      '<td class="text-nowrap">' + esc(s.birth_date_label) + '</td><td>' + esc(s.gender_label) + '</td>' +
      '<td class="text-nowrap">' + esc(s.phone) + '</td><td class="text-break">' + esc(s.email) + '</td>' +
      '<td class="text-center">' + esc(s.class_count) + '</td>' +
      '<td>' + (s.status === 'active' ? '<span class="badge bg-success-subtle text-success-emphasis">Đang học</span>' : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Ngừng học</span>') + '</td>' +
      '<td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-primary" data-edit="' + esc(s.id) + '"><i class="bi bi-pencil"></i> Sửa</button> ' +
      '<button class="btn btn-sm btn-outline-danger" data-del="' + esc(s.id) + '" data-name="' + esc(s.full_name) + '"><i class="bi bi-trash"></i> Xóa</button></td></tr>').join('');
  }

  async function load() {
    const body = root.querySelector('#stBody');
    body.innerHTML = '<tr><td colspan="9" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';
    try {
      const d = await Api.get('students', { q: view.q, status: view.status, page: view.page });
      view.page = d.page;
      body.innerHTML = rows(d.items);
      root.querySelector('#stTotal').textContent = d.total;
      root.querySelector('#stPager').innerHTML = UI.pagination(d.page, d.pages);
    } catch (e) {
      body.innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">' + esc(e.message) + '</td></tr>';
    }
  }

  async function render(container) {
    container.innerHTML = '<div id="stPage"></div>';
    root = container.querySelector('#stPage');   // phần tử mới mỗi lần vào trang => sự kiện không bị gắn trùng
    root.innerHTML =
      '<div class="card border-0 shadow-sm mb-3"><div class="card-body"><div class="row g-2 align-items-end">' +
      '<div class="col-12 col-md-5"><label class="form-label small mb-1" for="stQ">Tìm kiếm</label><input class="form-control" id="stQ" maxlength="100" placeholder="Mã, họ tên hoặc số điện thoại" value="' + esc(view.q) + '"></div>' +
      '<div class="col-6 col-md-3"><label class="form-label small mb-1" for="stStatus">Trạng thái</label><select class="form-select" id="stStatus">' +
      '<option value="">Tất cả</option><option value="active"' + (view.status === 'active' ? ' selected' : '') + '>Đang học</option><option value="inactive"' + (view.status === 'inactive' ? ' selected' : '') + '>Ngừng học</option></select></div>' +
      '<div class="col-6 col-md-4 text-md-end"><button class="btn btn-success" id="stAdd"><i class="bi bi-plus-lg"></i> Thêm học viên</button></div></div></div></div>' +
      '<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">' +
      '<thead><tr><th>Mã HV</th><th>Họ tên</th><th>Ngày sinh</th><th>Giới tính</th><th>Điện thoại</th><th>Email</th><th class="text-center">Số lớp</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>' +
      '<tbody id="stBody"></tbody></table></div>' +
      '<div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2"><small class="text-muted">Tổng số: <strong id="stTotal">0</strong> học viên</small><div id="stPager"></div></div></div>';

    root.querySelector('#stQ').addEventListener('input', UI.debounce((ev) => { view.q = ev.target.value.trim(); view.page = 1; load(); }, 300));
    root.querySelector('#stStatus').addEventListener('change', (ev) => { view.status = ev.target.value; view.page = 1; load(); });
    root.querySelector('#stAdd').addEventListener('click', () => openForm(0));
    root.addEventListener('click', (ev) => {
      const t = ev.target.closest('button');
      if (!t) return;
      if (t.dataset.edit) openForm(Number(t.dataset.edit));
      else if (t.dataset.del) remove(Number(t.dataset.del), t.dataset.name);
      else if (t.dataset.page) { view.page = Number(t.dataset.page); load(); }
    });
    await load();
  }
  return { title: 'Quản lý học viên', render };
})();
