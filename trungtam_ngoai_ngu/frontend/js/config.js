// Địa chỉ backend API. Mặc định frontend nằm cùng máy chủ với backend (cùng thư mục dự án) nên dùng đường dẫn tương đối.
// Nếu chạy frontend ở địa chỉ khác (ví dụ Live Server http://localhost:5500), sửa thành địa chỉ đầy đủ:
//   API_URL: 'http://localhost/trungtam_ngoai_ngu/api/index.php'
// (và đảm bảo địa chỉ frontend có trong API_ALLOWED_ORIGINS ở api/bootstrap.php).
window.APP_CONFIG = {
  API_URL: '../api/index.php'
};
