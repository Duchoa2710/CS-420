// Trang Tổng quan.
const DashboardPage = (() => {
  let chart = null;

  async function render(root, state) {
    const { esc } = UI;
    root.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>';
    const d = await Api.get('dashboard');

    const cards = d.cards.map((c) =>
      '<div class="col-12 col-sm-6 col-xl-3"><div class="card border-0 shadow-sm stat-card h-100"><div class="card-body d-flex align-items-center">' +
      '<div class="stat-icon bg-' + esc(c.color) + '-subtle text-' + esc(c.color) + '"><i class="bi ' + esc(c.icon) + '"></i></div>' +
      '<div class="ms-3"><div class="stat-value">' + esc(c.value) + '</div><div class="text-muted small">' + esc(c.label) + '</div></div>' +
      '</div></div></div>').join('');

    const notices = d.notices.length
      ? d.notices.map((n) => '<li class="list-group-item"><div class="fw-semibold">' + esc(n.title) + '</div><div class="small text-muted">' +
          esc(n.category) + ' &middot; ' + esc(n.created_at) + '</div></li>').join('')
      : '<li class="list-group-item text-muted text-center py-3">Chưa có thông báo.</li>';

    const logs = d.logs.length
      ? '<div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-semibold"><i class="bi bi-activity text-primary"></i> Hoạt động gần đây</div>' +
        '<ul class="list-group list-group-flush">' + d.logs.map((l) => '<li class="list-group-item"><div>' + esc(l.description) + '</div><div class="small text-muted">' +
          esc(l.who || 'Hệ thống') + ' &middot; ' + esc(l.created_at) + '</div></li>').join('') + '</ul></div></div>'
      : '';

    const hasChart = d.chart && d.chart.values.some((v) => v > 0);
    root.innerHTML =
      '<div class="card border-0 shadow-sm mb-4 welcome-card"><div class="card-body"><h4 class="mb-1">Xin chào, ' + esc(state.user.full_name) + '!</h4>' +
      '<div class="text-muted">Bạn đang đăng nhập với vai trò <strong>' + esc(state.user.role_name) + '</strong>.</div></div></div>' +
      (cards ? '<div class="row g-3 mb-4">' + cards + '</div>' : '') +
      (hasChart ? '<div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-semibold"><i class="bi bi-bar-chart-line text-primary"></i> ' + esc(d.chart.title) +
        '</div><div class="card-body"><div style="position:relative;height:260px"><canvas id="dashChart"></canvas></div></div></div>' : '') +
      '<div class="row g-3"><div class="col-lg-' + (logs ? '6' : '12') + '"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-semibold">' +
      '<i class="bi bi-bell text-primary"></i> Thông báo gần đây</div><ul class="list-group list-group-flush">' + notices + '</ul></div></div>' + logs + '</div>';

    if (chart) { chart.destroy(); chart = null; }
    if (hasChart) {
      const isBar = d.chart.type === 'bar';
      chart = new Chart(document.getElementById('dashChart'), {
        type: d.chart.type,
        data: { labels: d.chart.labels, datasets: [{ data: d.chart.values, backgroundColor: ['#1e5bb8', '#2fa36b', '#f0a30a', '#d9534f', '#6f42c1'], borderRadius: isBar ? 6 : 0 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: !isBar } }, scales: isBar ? { y: { beginAtZero: true, ticks: { precision: 0 } } } : {} },
      });
    }
  }
  return { title: 'Tổng quan', render };
})();
