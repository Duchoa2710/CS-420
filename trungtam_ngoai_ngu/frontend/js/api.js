// Lớp gọi API: tự gắn CSRF token cho thao tác ghi, chuẩn hóa lỗi.
class ApiError extends Error {
  constructor(message, status, errors) {
    super(message);
    this.status = status || 0;
    this.errors = errors || {};   // lỗi theo từng trường (HTTP 422)
  }
}

const Api = (() => {
  let csrf = '';

  async function request(route, { method = 'GET', query = {}, body = null } = {}) {
    const params = new URLSearchParams({ r: route });
    Object.keys(query).forEach((k) => {
      if (query[k] !== '' && query[k] !== null && query[k] !== undefined) params.set(k, query[k]);
    });
    const headers = { Accept: 'application/json' };
    if (method !== 'GET') headers['X-CSRF-Token'] = csrf;
    if (body !== null) headers['Content-Type'] = 'application/json';

    let res;
    try {
      res = await fetch(APP_CONFIG.API_URL + '?' + params.toString(), {
        method, headers, credentials: 'include', body: body !== null ? JSON.stringify(body) : undefined,
      });
    } catch (e) {
      throw new ApiError('Không kết nối được máy chủ. Hãy kiểm tra XAMPP (Apache, MySQL) đã chạy chưa.', 0);
    }
    let json = null;
    try { json = await res.json(); } catch (e) { /* để xử lý bên dưới */ }
    if (!json) throw new ApiError('Máy chủ trả về dữ liệu không hợp lệ (HTTP ' + res.status + ').', res.status);
    if (!json.ok) {
      if (res.status === 401) document.dispatchEvent(new CustomEvent('api:unauthorized', { detail: json.message }));
      throw new ApiError(json.message || 'Có lỗi xảy ra.', res.status, json.errors || {});
    }
    return json.data;
  }

  return {
    setCsrf(token) { csrf = token || ''; },
    get: (route, query) => request(route, { query }),
    post: (route, body, query) => request(route, { method: 'POST', body: body || {}, query }),
    put: (route, body, query) => request(route, { method: 'PUT', body: body || {}, query }),
    del: (route, query) => request(route, { method: 'DELETE', query }),
  };
})();
