// JavaScript dùng chung cho toàn bộ website
document.addEventListener('DOMContentLoaded', function () {

  // 1. Mở/đóng menu bên trái trên điện thoại
  var toggle = document.getElementById('sidebarToggle');
  var overlay = document.getElementById('sidebarOverlay');
  if (toggle) toggle.addEventListener('click', function () { document.body.classList.toggle('sidebar-open'); });
  if (overlay) overlay.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });

  // 2. Nút ẩn/hiện mật khẩu: <button data-toggle-password="id_của_ô_mật_khẩu">
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      var icon = btn.querySelector('i');
      if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
  });

  // 3. Điền nhanh tài khoản demo ở trang đăng nhập
  document.querySelectorAll('[data-fill-username]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('username').value = btn.getAttribute('data-fill-username');
      document.getElementById('password').value = btn.getAttribute('data-fill-password');
    });
  });

  // 4. Hộp thoại xác nhận (dùng cho nút Xóa...): <button data-confirm="Bạn có chắc muốn xóa?">
  var modalEl = document.getElementById('confirmModal');
  if (modalEl && window.bootstrap) {
    var modal = new bootstrap.Modal(modalEl);
    var pending = null;
    document.addEventListener('click', function (ev) {
      var el = ev.target.closest('[data-confirm]');
      if (!el) return;
      ev.preventDefault();
      document.getElementById('confirmModalMessage').textContent = el.getAttribute('data-confirm');
      pending = el;
      modal.show();
    });
    document.getElementById('confirmModalOk').addEventListener('click', function () {
      if (!pending) return;
      var el = pending; pending = null;
      modal.hide();
      if (el.form) { el.form.submit(); }                 // nút trong biểu mẫu
      else if (el.href) { window.location.href = el.href; } // liên kết
    });
  }

  // 5. Tự ẩn thông báo thành công sau 5 giây
  document.querySelectorAll('.alert-success.alert-dismissible').forEach(function (a) {
    setTimeout(function () {
      if (window.bootstrap) bootstrap.Alert.getOrCreateInstance(a).close();
    }, 5000);
  });
});
