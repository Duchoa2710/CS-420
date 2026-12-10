// Khung ứng dụng: đăng nhập, thanh bên theo vai trò, định tuyến theo #hash.
(() => {
  const { esc } = UI;
  const state = { user: null, menu: [], appName: 'Trung tâm Ngoại ngữ' };
  const app = document.getElementById('app');

  // route -> trang. Trang ngoài danh sách này (chưa chuyển) sẽ mở bản PHP cũ từ menu.
  const PAGES = { dashboard: DashboardPage, students: StudentsPage, profile: ProfilePage };

  function applySession(me) {
    Api.setCsrf(me.csrf);
    state.appName = me.app_name || state.appName;
    state.user = me.authenticated ? me.user : null;
    state.menu = me.authenticated ? me.menu : [];
  }

  async function refreshSession() {
    try { applySession(await Api.get('auth/me')); } catch (e) { /* bỏ qua */ }
  }

  /** Vào ứng dụng sau khi đã có phiên: dựng khung và hiển thị trang theo #hash (chỉ render một lần). */
  function enterApp() {
    const needHash = !location.hash || location.hash === '#/login';
    if (needHash) location.hash = '#/dashboard';   // sẽ kích hoạt hashchange -> route()
    renderShell();
    if (!needHash) route();
  }

  // ---------- Đăng nhập ----------
  function renderLogin(message) {
    document.title = 'Đăng nhập - ' + state.appName;
    const demos = [['Quản trị viên', 'admin'], ['Giáo vụ', 'giaovu'], ['Kế toán', 'ketoan'], ['Giáo viên', 'giaovien1'], ['Học viên', 'hocvien1']];
    app.innerHTML =
      '<div class="login-wrap"><div class="card border-0 shadow-lg login-card"><div class="card-body p-4 p-md-5">' +
      '<div class="text-center mb-4"><i class="bi bi-translate login-logo"></i><h4 class="mt-2 mb-0">' + esc(state.appName) + '</h4><div class="text-muted small">Đăng nhập hệ thống</div></div>' +
      '<div class="alert alert-danger py-2' + (message ? '' : ' d-none') + '" id="loginError">' + esc(message || '') + '</div>' +
      '<form id="loginForm" novalidate>' +
      '<div class="mb-3"><label class="form-label" for="lg_username">Tên đăng nhập</label><input class="form-control" id="lg_username" name="username" autocomplete="username" placeholder="Nhập tên đăng nhập" autofocus>' +
      '<div class="invalid-feedback" data-error-for="username"></div></div>' +
      '<div class="mb-3"><label class="form-label" for="lg_password">Mật khẩu</label><input type="password" class="form-control" id="lg_password" name="password" autocomplete="current-password" placeholder="Nhập mật khẩu">' +
      '<div class="invalid-feedback" data-error-for="password"></div></div>' +
      '<button type="submit" class="btn btn-primary w-100"><i class="bi bi-box-arrow-in-right"></i> Đăng nhập</button></form>' +
      '<hr><div class="small text-muted mb-2">Tài khoản demo (mật khẩu chung: <code>Demo@123</code>):</div><div class="d-flex flex-wrap gap-1">' +
      demos.map((d) => '<button type="button" class="btn btn-sm btn-outline-secondary" data-demo="' + esc(d[1]) + '">' + esc(d[0]) + '</button>').join('') + '</div>' +
      '</div></div></div>';

    const form = app.querySelector('#loginForm');
    const errBox = app.querySelector('#loginError');
    app.querySelectorAll('[data-demo]').forEach((b) => b.addEventListener('click', () => {
      form.elements.username.value = b.dataset.demo;
      form.elements.password.value = 'Demo@123';
    }));
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      errBox.classList.add('d-none');
      const btn = form.querySelector('button[type=submit]');
      UI.setBusy(btn, true, 'Đang đăng nhập...');
      try {
        const me = await Api.post('auth/login', UI.formData(form));
        applySession(me);
        enterApp();
      } catch (e) {
        if (e.status === 422) UI.showErrors(form, e.errors);
        else {
          if (e.status === 419) await refreshSession();   // lấy lại CSRF token mới rồi cho thử lại
          errBox.textContent = e.status === 419 ? 'Phiên làm việc đã hết hạn. Vui lòng bấm Đăng nhập lại.' : e.message;
          errBox.classList.remove('d-none');
        }
        UI.setBusy(btn, false);
      }
    });
  }

  // ---------- Khung chính ----------
  function renderShell() {
    const u = state.user;
    const items = state.menu.map((m) => {
      const href = m.route ? '#/' + m.route : m.legacy_url;
      const attrs = m.route ? ' data-route="' + esc(m.route) + '"' : ' target="_self" title="Chức năng này đang dùng giao diện cũ"';
      return '<a class="sidebar-link" href="' + esc(href) + '"' + attrs + '><i class="bi ' + esc(m.icon) + '"></i><span>' + esc(m.label) + '</span>' +
        (m.route ? '' : '<i class="bi bi-box-arrow-up-right ms-auto small opacity-50"></i>') + '</a>';
    }).join('');

    app.innerHTML =
      '<aside class="sidebar" id="sidebar"><div class="sidebar-brand"><i class="bi bi-translate"></i> ' + esc(state.appName) + '</div><nav class="sidebar-nav">' + items + '</nav></aside>' +
      '<div class="sidebar-overlay" id="sidebarOverlay"></div>' +
      '<div class="main-wrapper"><header class="topbar"><button class="btn btn-outline-secondary btn-sm d-lg-none me-2" id="menuToggle" aria-label="Menu"><i class="bi bi-list"></i></button>' +
      '<h1 class="topbar-title" id="pageTitle"></h1><div class="ms-auto d-flex align-items-center gap-2">' +
      '<div class="text-end d-none d-sm-block lh-sm"><div class="fw-semibold">' + esc(u.full_name) + '</div><small class="text-muted">' + esc(u.role_name) + '</small></div>' +
      '<a href="#/profile" class="btn btn-outline-primary btn-sm" title="Hồ sơ cá nhân"><i class="bi bi-person-circle"></i><span class="d-none d-md-inline"> Hồ sơ</span></a>' +
      '<button class="btn btn-outline-danger btn-sm" id="logoutBtn"><i class="bi bi-box-arrow-right"></i><span class="d-none d-md-inline"> Đăng xuất</span></button>' +
      '</div></header><main class="content" id="content"></main>' +
      '</div>';

    const sidebar = document.getElementById('sidebar');
    const close = () => sidebar.classList.remove('open');
    document.getElementById('menuToggle').addEventListener('click', () => sidebar.classList.toggle('open'));
    document.getElementById('sidebarOverlay').addEventListener('click', close);
    sidebar.addEventListener('click', (ev) => { if (ev.target.closest('a[data-route]')) close(); });
    document.getElementById('logoutBtn').addEventListener('click', logout);
  }

  async function logout() {
    try {
      const r = await Api.post('auth/logout');
      Api.setCsrf(r.csrf);
    } catch (e) { /* vẫn quay về màn hình đăng nhập */ }
    state.user = null; state.menu = [];
    location.hash = '#/login';
    renderLogin();
  }

  // ---------- Định tuyến ----------
  let routing = 0;
  async function route() {
    if (!state.user) return;
    const name = (location.hash.replace(/^#\/?/, '').split('?')[0]) || 'dashboard';
    const allowed = name === 'profile' || state.menu.some((m) => m.route === name);
    const page = allowed ? PAGES[name] : null;
    const content = document.getElementById('content');
    if (!content) return;
    const ticket = ++routing;

    document.querySelectorAll('.sidebar-link').forEach((a) => a.classList.toggle('active', a.dataset.route === name));
    if (!page) {
      document.getElementById('pageTitle').textContent = 'Không tìm thấy trang';
      document.title = 'Không tìm thấy - ' + state.appName;
      content.innerHTML = '<div class="card border-0 shadow-sm"><div class="card-body text-center py-5"><i class="bi bi-shield-lock text-danger" style="font-size:3rem"></i>' +
        '<h5 class="mt-3">Trang không tồn tại hoặc bạn không có quyền truy cập</h5><a class="btn btn-primary mt-2" href="#/dashboard">Về trang chủ</a></div></div>';
      return;
    }
    document.getElementById('pageTitle').textContent = page.title;
    document.title = page.title + ' - ' + state.appName;
    try {
      await page.render(content, state);
    } catch (e) {
      if (ticket !== routing) return;
      content.innerHTML = '<div class="alert alert-danger">' + esc(e.message) + '</div>';
    }
  }

  window.addEventListener('hashchange', route);
  document.addEventListener('api:unauthorized', (ev) => {
    if (!state.user) return;           // lỗi đăng nhập sai thì để form tự xử lý
    state.user = null; state.menu = [];
    refreshSession().then(() => renderLogin(ev.detail || 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'));
  });

  // ---------- Khởi động ----------
  (async () => {
    try {
      applySession(await Api.get('auth/me'));
    } catch (e) {
      app.innerHTML = '<div class="login-wrap"><div class="card border-0 shadow-lg login-card"><div class="card-body p-4 text-center">' +
        '<i class="bi bi-wifi-off text-danger" style="font-size:3rem"></i><h5 class="mt-2">Không kết nối được máy chủ</h5><p class="text-muted">' + esc(e.message) +
        '</p><button class="btn btn-primary" onclick="location.reload()">Thử lại</button></div></div></div>';
      return;
    }
    if (state.user) {
      enterApp();
    } else {
      renderLogin();
    }
  })();
})();
