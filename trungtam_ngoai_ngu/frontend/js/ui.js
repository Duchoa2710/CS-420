// Tiện ích giao diện dùng chung: escape HTML, thông báo, hộp xác nhận, hiển thị lỗi form.
const UI = (() => {
  /** Escape HTML - BẮT BUỘC dùng cho mọi dữ liệu động chèn vào template. */
  function esc(value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function toast(message, type) {
    const color = { success: 'success', danger: 'danger', warning: 'warning', info: 'primary' }[type || 'info'] || 'primary';
    const el = document.createElement('div');
    el.className = 'toast align-items-center text-bg-' + color + ' border-0';
    el.setAttribute('role', 'alert');
    el.innerHTML = '<div class="d-flex"><div class="toast-body">' + esc(message) +
      '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Đóng"></button></div>';
    document.getElementById('toasts').appendChild(el);
    const t = new bootstrap.Toast(el, { delay: 4500 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    t.show();
  }

  /** Hộp xác nhận; trả về Promise<boolean>. */
  function confirmDialog(message, okLabel) {
    return new Promise((resolve) => {
      const wrap = document.createElement('div');
      wrap.className = 'modal fade';
      wrap.tabIndex = -1;
      wrap.innerHTML = '<div class="modal-dialog modal-dialog-centered"><div class="modal-content">' +
        '<div class="modal-body pt-4"><p class="mb-0">' + esc(message) + '</p></div>' +
        '<div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>' +
        '<button type="button" class="btn btn-danger" data-ok>' + esc(okLabel || 'Đồng ý') + '</button></div></div></div>';
      document.body.appendChild(wrap);
      const modal = new bootstrap.Modal(wrap);
      let result = false;
      wrap.querySelector('[data-ok]').addEventListener('click', () => { result = true; modal.hide(); });
      wrap.addEventListener('hidden.bs.modal', () => { modal.dispose(); wrap.remove(); resolve(result); });
      modal.show();
    });
  }

  /** Xóa lỗi cũ rồi hiển thị lỗi theo từng trường: input[name] + .invalid-feedback[data-error-for]. */
  function showErrors(form, errors) {
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
    Object.keys(errors || {}).forEach((name) => {
      const input = form.querySelector('[name="' + name + '"]');
      const msg = form.querySelector('[data-error-for="' + name + '"]');
      if (input) input.classList.add('is-invalid');
      if (msg) msg.textContent = errors[name];
    });
    const first = form.querySelector('.is-invalid');
    if (first) first.focus();
  }

  function formData(form) {
    const out = {};
    new FormData(form).forEach((v, k) => { out[k] = v; });
    return out;
  }

  function setBusy(button, busy, label) {
    if (busy) {
      button.dataset.label = button.innerHTML;
      button.disabled = true;
      button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + esc(label || 'Đang xử lý...');
    } else {
      button.disabled = false;
      if (button.dataset.label) button.innerHTML = button.dataset.label;
    }
  }

  function pagination(page, pages) {
    if (pages <= 1) return '';
    const items = [];
    const from = Math.max(1, page - 2);
    const to = Math.min(pages, page + 2);
    const li = (p, label, disabled, active) =>
      '<li class="page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '') + '">' +
      '<button type="button" class="page-link" data-page="' + p + '"' + (disabled ? ' disabled' : '') + '>' + label + '</button></li>';
    items.push(li(page - 1, '&laquo;', page <= 1, false));
    for (let p = from; p <= to; p++) items.push(li(p, p, false, p === page));
    items.push(li(page + 1, '&raquo;', page >= pages, false));
    return '<nav><ul class="pagination pagination-sm mb-0">' + items.join('') + '</ul></nav>';
  }

  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

  return { esc, toast, confirmDialog, showErrors, formData, setBusy, pagination, debounce };
})();
