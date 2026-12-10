// Trang Hồ sơ cá nhân + đổi mật khẩu (mọi vai trò).
const ProfilePage = (() => {
  async function render(root, state) {
    const { esc } = UI;
    root.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>';
    const p = await Api.get('profile');
    const u = p.user;
    const row = (k, v) => '<dt class="col-5">' + esc(k) + '</dt><dd class="col-7 text-break">' + v + '</dd>';
    let info = row('Tên đăng nhập', esc(u.username)) + row('Email', esc(u.email || '')) ;
    if (p.extra) {
      info += row(u.role === 'student' ? 'Mã học viên' : 'Mã giáo viên', esc(p.extra.code)) + row('Điện thoại', esc(p.extra.phone));
      if (u.role === 'student') {
        if (p.extra.birth_date) info += row('Ngày sinh', esc(p.extra.birth_date));
        if (p.extra.address) info += row('Địa chỉ', esc(p.extra.address));
      } else if (p.extra.specialty) {
        info += row('Chuyên môn', esc(p.extra.specialty));
      }
    }
    info += row('Đăng nhập gần nhất', p.last_login ? esc(p.last_login) : '<span class="text-muted">Chưa có</span>') + row('Ngày tạo tài khoản', esc(p.created_at));

    const pwField = (name, label, auto) =>
      '<div class="mb-3"><label class="form-label" for="pw_' + name + '">' + label + ' <span class="text-danger">*</span></label>' +
      '<input type="password" class="form-control" id="pw_' + name + '" name="' + name + '" maxlength="100" autocomplete="' + auto + '">' +
      '<div class="invalid-feedback" data-error-for="' + name + '"></div></div>';

    root.innerHTML =
      '<div class="row g-3"><div class="col-lg-5"><div class="card border-0 shadow-sm h-100"><div class="card-body">' +
      '<div class="d-flex align-items-center gap-3 mb-3"><div class="avatar-circle avatar-lg">' + esc((u.full_name || '?').charAt(0).toUpperCase()) + '</div>' +
      '<div><h5 class="mb-1">' + esc(u.full_name) + '</h5><span class="badge bg-primary-subtle text-primary-emphasis">' + esc(u.role_name) + '</span></div></div>' +
      '<dl class="row mb-0 profile-list">' + info + '</dl>' +
      '<p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> Muốn đổi họ tên, email hoặc số điện thoại, vui lòng liên hệ Giáo vụ / Quản trị viên.</p>' +
      '</div></div></div>' +
      '<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-header bg-white fw-semibold"><i class="bi bi-key text-primary"></i> Đổi mật khẩu</div>' +
      '<div class="card-body"><form id="pwForm" novalidate>' +
      pwField('current_password', 'Mật khẩu hiện tại', 'current-password') +
      pwField('new_password', 'Mật khẩu mới', 'new-password') +
      pwField('confirm_password', 'Nhập lại mật khẩu mới', 'new-password') +
      '<div class="form-text mb-3">Mật khẩu mới từ 6 đến 100 ký tự, khác mật khẩu hiện tại.</div>' +
      '<button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Đổi mật khẩu</button></form></div></div></div></div>';

    const form = root.querySelector('#pwForm');
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const btn = form.querySelector('button[type=submit]');
      UI.setBusy(btn, true);
      try {
        const r = await Api.post('auth/password', UI.formData(form));
        Api.setCsrf(r.csrf);
        form.reset();
        UI.showErrors(form, {});
        UI.toast(r.message, 'success');
      } catch (e) {
        if (e.status === 422) UI.showErrors(form, e.errors); else UI.toast(e.message, 'danger');
      } finally {
        UI.setBusy(btn, false);
      }
    });
  }
  return { title: 'Hồ sơ cá nhân', render };
})();
