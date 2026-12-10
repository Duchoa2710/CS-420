# Hệ thống quản lý Trung tâm Ngoại ngữ (bản demo)

Đồ án môn Kiểm thử & Đảm bảo chất lượng phần mềm - Đại học Duy Tân.
Công nghệ: PHP 8+, MySQL, Bootstrap 5, PDO + Prepared Statements, chạy trên XAMPP.

## Cài đặt (XAMPP)

1. Chép thư mục `trungtam_ngoai_ngu` vào `C:\xampp\htdocs\`.
2. Mở **XAMPP Control Panel**, bấm *Start* cho **Apache** và **MySQL**.
3. Mở http://localhost/phpmyadmin → tab **Import** (Nhập):
   - chọn `database/schema.sql` → *Go*  (tạo CSDL `trungtam_ngoai_ngu` và các bảng)
   - chọn `database/seed.sql` → *Go*    (nạp dữ liệu mẫu)
4. Mở http://localhost/trungtam_ngoai_ngu/ và đăng nhập.

Nếu MySQL có mật khẩu root, sửa trong `config/database.php`.
Giao diện dùng Bootstrap qua CDN nên máy cần có Internet khi demo.

> Đã có CSDL bản cũ và muốn giữ dữ liệu: chạy **một lần** `database/migration_online.sql` (thêm cột/bảng cho học online và thanh toán online) thay vì import lại.

> Muốn làm lại dữ liệu từ đầu: import lại `schema.sql` rồi `seed.sql` (dữ liệu cũ sẽ bị xóa).

## Tài khoản demo (mật khẩu chung: `Demo@123`)

| Vai trò    | Tên đăng nhập | Ghi chú |
|------------|---------------|---------|
| Admin      | `admin`       | |
| Giáo vụ    | `giaovu`      | |
| Kế toán    | `ketoan`      | |
| Giáo viên  | `giaovien1`, `giaovien2`, `giaovien3` | giaovien1 dạy IELTS-K01 và TOEIC-K01 |
| Học viên   | `hocvien1` … `hocvien6` | `hocvien1` đã đăng ký lớp online GT-ON01 (học phí 2.400.000 đ chưa đóng) để thử thanh toán online |
| (kiểm thử) | `hocvien_khoa` | tài khoản **bị khóa**, dùng để test đăng nhập |

Ẩn bảng tài khoản demo trên trang đăng nhập: đặt `SHOW_DEMO_ACCOUNTS` = `false` trong `config/config.php`.

## Trang công khai (không cần đăng nhập)
- `index.php`: trang chủ giới thiệu trung tâm, danh sách khóa học đang tuyển sinh, giảng viên, quy trình đăng ký.
- `course.php?id=...`: chi tiết khóa học (mô tả, học phí, các lớp đang mở, số chỗ còn lại, lịch học).
- `register.php`: học viên tự đăng ký -> tạo **tài khoản vai trò Học viên + hồ sơ học viên** (mã HV tự sinh), tự đăng nhập
  và chuyển sang trang chọn lớp. Quy tắc kiểm tra giống form Thêm học viên / Thêm tài khoản của nhân viên.

## Cấu trúc thư mục

```
config/      config.php (cấu hình chung), database.php (kết nối PDO)
includes/    bootstrap.php, auth.php (đăng nhập/phân quyền), functions.php,
             menu.php, header.php, footer.php
assets/      css/style.css, js/app.js
modules/     mỗi chức năng một thư mục (sẽ bổ sung dần)
database/    schema.sql (cấu trúc), seed.sql (dữ liệu mẫu)
index.php (trang chủ công khai)  course.php (chi tiết khóa học)  register.php (đăng ký học viên)
login.php  logout.php  dashboard.php
```

Menu bên trái tự hiện thêm mục khi file chức năng tương ứng được tạo trong `modules/`.

## Cách phân quyền hoạt động

Mỗi trang gọi `require_role([...])` ngay đầu file. Người chưa đăng nhập bị chuyển về
`login.php`; người sai vai trò nhận trang **403**. Mỗi request đều kiểm tra lại CSDL nên
khi Admin khóa tài khoản hoặc đổi vai trò thì có hiệu lực ngay lập tức.

## Quy ước nghiệp vụ đã chọn (theo nguyên tắc "giải pháp đơn giản nhất")

- **Trạng thái lớp:** `open` = đang nhận đăng ký (chưa khai giảng, còn được hủy đăng ký);
  `ongoing` = đang học; `closed` = đã đóng.
- **Học phí:** mỗi lượt đăng ký có 1 dòng học phí (số phải đóng = học phí khóa học);
  mỗi lần thu tiền tạo 1 biên lai. Trạng thái: chưa đóng / đóng một phần / đã đóng.
- **Kết quả học tập (sẽ dùng ở chức năng 4.13):** điểm tổng kết = 40% điểm kiểm tra + 60% điểm cuối khóa;
  **Đạt** nếu ≥ 5.0, ngược lại **Chưa đạt**; chưa đủ điểm thì hiển thị "Chưa có kết quả".
- **Trạng thái lớp chỉ đi một chiều:** nhận đăng ký → đang học → đã đóng. Khi lớp đổi trạng thái, đăng ký của học viên tự đồng bộ
  (đang học → `studying`, đã đóng → `completed`; đăng ký đã hủy giữ nguyên). Lớp đã đóng không sửa/mở lại được.
- **Đổi giáo viên của lớp:** các buổi học từ hôm nay trở đi chuyển theo giáo viên mới (bị chặn nếu trùng giờ dạy); buổi đã qua giữ giáo viên cũ.
- **Đăng ký khóa học:** học viên không đăng ký được nếu lớp đã đủ sĩ số, đã đăng ký lớp đó, đang đăng ký/học cùng khóa ở lớp khác,
  hoặc trùng giờ học với lớp khác. Mỗi lần đăng ký tự tạo dòng học phí (= học phí khóa học lúc đăng ký).
  Chỉ hủy được khi lớp chưa khai giảng **và** chưa đóng học phí; hủy xong có thể đăng ký lại.
- **Lịch học:** giáo viên của buổi học luôn là giáo viên phụ trách lớp; giờ học trong khoảng 06:00-22:00; ngày học nằm trong thời gian của lớp;
  không trùng giờ giáo viên hoặc phòng (hai buổi chỉ "sát giờ" không tính là trùng); phòng phải đủ chỗ cho sĩ số tối đa của lớp.
  Buổi đã có điểm danh hoặc thuộc lớp đã đóng thì không xóa/đổi ngày được. Có tùy chọn lặp hàng tuần (tối đa 60 buổi, tất cả hoặc không buổi nào).
- **Phòng học:** không giảm sức chứa xuống dưới sĩ số tối đa của lớp đang dùng phòng; không đưa phòng vào bảo trì khi còn buổi học sắp tới;
  không xóa phòng đã dùng cho lớp (phòng chính) hoặc lịch học. Phòng bảo trì không được chọn khi tạo lớp/xếp lịch.
- **Học phí:** trạng thái (chưa đóng / đóng một phần / đã đóng) luôn tự tính từ số tiền, không nhập tay. Mỗi lần thu tạo một biên lai mã `BL<năm>-<số>`
  (đánh số lại từ 0001 mỗi năm). Số tiền thu không được vượt số còn nợ; ngày thanh toán không ở tương lai và không trước ngày đăng ký.
  Có thể hủy biên lai nhập nhầm: số đã đóng được tính lại từ các biên lai còn lại. Lưu ý: nếu hủy đúng biên lai có số lớn nhất,
  mã đó sẽ được cấp lại cho lần thu kế tiếp (hệ thống không giữ biên lai đã hủy).
- **Nhập điểm:** giáo viên chỉ nhập cho lớp mình phụ trách và chỉ khi lớp **đang học** (lớp đã đóng chỉ xem). Điểm từ 0 đến 10, tối đa 2 chữ số thập phân
  (nhập `7.5` hoặc `7,5`); để trống = chưa có điểm. Lưu cả lớp trong một lần: nếu một ô sai thì không lưu ô nào.
- **Điểm danh:** theo từng buổi học trong lịch (mỗi ngày tính một buổi), chỉ điểm danh được các buổi đã tới ngày (không điểm danh trước).
  Trạng thái: có mặt / đi muộn / có phép / vắng. Chỉ sửa được khi lớp đang học. Tỷ lệ tham dự = (có mặt + đi muộn) / số buổi đã điểm danh;
  dưới 80% được tô đỏ. Buổi đã điểm danh thì Giáo vụ không xóa/đổi ngày được ở mục Lịch học.
- **Xem kết quả học tập (4.13):** học viên chỉ thấy các lớp của chính mình (bỏ đăng ký đã hủy); mã học viên luôn lấy từ tài khoản đăng nhập, không nhận từ URL.
  Hiển thị điểm kiểm tra, điểm cuối khóa, điểm tổng kết và Đạt / Chưa đạt; chưa đủ 2 đầu điểm thì ghi "Chưa có kết quả". Kết quả tự cập nhật khi giáo viên sửa điểm (tính trực tiếp từ bảng `grades`).
- **Thông báo (4.14):** Admin, Giáo vụ, Kế toán được tạo thông báo; Giáo viên và Học viên chỉ xem (vào trang tạo nhận 403). Admin sửa/xóa mọi thông báo, Giáo vụ/Kế toán chỉ sửa/xóa thông báo do mình tạo.
  Đối tượng nhận: Tất cả / Giáo viên / Học viên (giáo viên không xem được thông báo của học viên và ngược lại; nhân viên xem tất cả). Loại: Chung, Lịch học, Khóa học, Học phí.
  Tiêu đề tối đa 200 ký tự, nội dung tối đa 5000 ký tự. Thông báo đăng trong 7 ngày gần nhất có nhãn "Mới".
- **Báo cáo thống kê (4.15):** chỉ Admin. Bộ lọc "từ ngày - đến ngày" (để trống = toàn bộ thời gian) áp dụng cho doanh thu (theo ngày thu của biên lai), lượt đăng ký (không tính đã hủy), học viên mới và số học viên theo khóa học
  (đếm học viên khác nhau). Các thẻ tổng học viên / giáo viên / khóa học / lớp đang hoạt động / học phí còn phải thu là số liệu hiện tại. Khoảng ngày ≤ 62 ngày thì biểu đồ doanh thu theo ngày, ngược lại theo tháng.
  Ngày bắt đầu lớn hơn ngày kết thúc hoặc ngày sai định dạng thì báo lỗi và không lọc. Có nút Xuất CSV (mở bằng Excel). Biểu đồ dùng Chart.js qua CDN (cần Internet); mất mạng thì bảng số liệu vẫn hiển thị.
- **Hồ sơ cá nhân & đổi mật khẩu (`profile.php`):** mọi vai trò đều xem được thông tin tài khoản của chính mình và tự đổi mật khẩu (cần nhập đúng mật khẩu hiện tại; mật khẩu mới 6-100 ký tự, khác mật khẩu cũ, nhập lại phải khớp). Nút "Hồ sơ" nằm ở thanh trên cùng.
- **Xuất danh sách học viên (Admin, Giáo vụ):** nút "Xuất CSV" ở trang Quản lý học viên, xuất đúng theo bộ lọc tìm kiếm/trạng thái đang chọn (mở bằng Excel).
- **Học online:** khi tạo/sửa lớp chọn *Hình thức học* = Trực tiếp hoặc Online. Lớp online bắt buộc có **link phòng học** (http/https, Zoom/Meet/Teams) và dùng phòng "ONLINE" (phòng ảo, `classrooms.is_virtual = 1`) khi xếp lịch: phòng ảo không bị báo trùng phòng, nhưng vẫn kiểm tra trùng giờ giáo viên. Lớp online không dùng phòng vật lý và ngược lại. Lớp đã có lịch học thì không đổi hình thức. Học viên đã đăng ký và giáo viên thấy nút **Vào lớp** (mở tab mới) ở Lịch học, Khóa học đã đăng ký, Lớp được phân công; tra cứu phòng trống bỏ qua phòng ảo.
- **Tài liệu học tập (4.16):** giáo viên đăng **link** tài liệu/video/bài tập cho lớp mình dạy (tối đa 100 mục/lớp, tiêu đề ≤150, link ≤500 ký tự, chỉ nhận http/https); lớp đã đóng chỉ xem. Học viên chỉ thấy tài liệu của lớp mình đã đăng ký (không tính đăng ký đã hủy). Hệ thống không lưu file.
- **Thanh toán online (4.17) - CỔNG GIẢ LẬP cho demo:** học viên chọn khoản học phí còn nợ -> nhập số tiền (đóng một phần được, tối thiểu 10.000 đ trừ khi đóng nốt phần còn lại nhỏ hơn) và hình thức (QR / ví / thẻ) -> trang cổng thanh toán giả lập (giao dịch hết hạn sau 15 phút) -> bấm *Thanh toán thành công / Mô phỏng thất bại / Hủy*. Không có tiền thật và **không nhập số thẻ**. Khi thành công, hệ thống tự lập biên lai (mã `BL<năm>-<số>`, hình thức *Thanh toán online*) và cộng vào học phí trong một transaction (khóa dòng, kiểm tra lại số còn nợ). Mỗi khoản học phí chỉ có 1 giao dịch đang chờ cùng lúc. Kế toán/Admin xem **Giao dịch online** để đối soát; hủy biên lai online thì giao dịch chuyển sang "Đã hoàn / hủy biên lai". Muốn dùng cổng thật (VNPay, MoMo...) chỉ cần thay bước `gateway.php` và gọi `online_payment_confirm()` khi cổng báo thành công.
- **Xóa dữ liệu đang được dùng** (học viên đã đăng ký, khóa học đã có lớp…) bị chặn và có thông báo rõ ràng.
- Tên đăng nhập không phân biệt hoa/thường (theo collation mặc định của MySQL).

## Tiến độ

| Giai đoạn | Nội dung | Trạng thái |
|-----------|----------|------------|
| 1 | Cơ sở dữ liệu (15 bảng) + dữ liệu mẫu | Xong |
| 2 | Đăng nhập, đăng xuất, phân quyền, khung giao diện, Dashboard cơ bản | Xong |
| 3 | 4.2 Quản lý tài khoản (Admin) | Xong |
| 4 | 4.3 Quản lý học viên (Admin, Giáo vụ) | Xong |
| 5 | 4.4 Quản lý giáo viên (Admin) | Xong |
| 6 | 4.5 Quản lý khóa học (Admin, Giáo vụ) | Xong |
| 7 | 4.6 Quản lý lớp học (Admin, Giáo vụ) | Xong |
| 8 | 4.7 Đăng ký khóa học (Học viên đăng ký/hủy; Admin, Giáo vụ theo dõi) | Xong |
| 9 | 4.8 Quản lý lịch học (Admin/Giáo vụ sắp lịch; Giáo viên, Học viên xem lịch của mình) | Xong |
| 10 | 4.9 Quản lý phòng học (Admin) + Tra cứu phòng trống (Admin, Giáo vụ) | Xong |
| 11 | 4.10 Quản lý học phí (Kế toán, Admin): thu tiền, biên lai, in biên lai | Xong |
| 12 | 4.11 Quản lý điểm số (Giáo viên) + trang Lớp được phân công | Xong |
| 13 | 4.12 Quản lý chuyên cần (Giáo viên điểm danh, lịch sử, thống kê) | Xong |
| 14 | 4.13 Xem kết quả học tập (Học viên chỉ xem kết quả của mình) | Xong |
| 15 | 4.14 Quản lý thông báo (Admin/Giáo vụ/Kế toán tạo-sửa-xóa; mọi vai trò xem phần dành cho mình) | Xong |
| 16 | 4.15 Báo cáo thống kê (Admin): thẻ tổng quan, biểu đồ, lọc theo ngày, xuất CSV + biểu đồ ở Dashboard | Xong |

| 17 | Bổ sung: Hồ sơ cá nhân + đổi mật khẩu, xuất CSV danh sách học viên, làm đẹp giao diện (bảng, nút, in ấn) | Xong |

| 18 | Học online (lớp online + link học + phòng ảo), Tài liệu học tập (4.16), Thanh toán online giả lập + đối soát giao dịch (4.17) | Xong |

**Đã hoàn thành đủ 15 chức năng + phần bổ sung + học online/thanh toán online.**

---

## Tách Frontend / Backend (giai đoạn 1)

Hệ thống có thêm **backend API (JSON)** và **frontend riêng** (HTML + JavaScript thuần, không cần Node). Hai phần giao tiếp qua API; bản giao diện PHP cũ vẫn chạy song song nên có thể chuyển đổi từng chức năng.

```
api/                      BACKEND: trả JSON, dùng lại CSDL + luật nghiệp vụ hiện có
  index.php               bộ định tuyến: index.php?r=<đường-dẫn>
  bootstrap.php           JSON helper, đăng nhập/phân quyền, kiểm tra CSRF, CORS
  routes/auth.php         đăng nhập, đăng xuất, phiên, đổi mật khẩu, hồ sơ
  routes/dashboard.php    thống kê tổng quan theo vai trò
  routes/students.php     quản lý học viên (danh sách, xem, thêm, sửa, xóa)
frontend/                 FRONTEND: giao diện (mở frontend/index.html qua Apache)
  js/config.js            địa chỉ API (sửa khi chạy frontend ở địa chỉ khác)
  js/api.js, js/ui.js     gọi API, tiện ích giao diện
  js/pages/*.js           từng trang: dashboard, students, profile
  js/app.js               khung, đăng nhập, menu theo vai trò, định tuyến #/
```

**Cách chạy:** bật Apache + MySQL, import CSDL như trên, rồi mở `http://localhost/trungtam_ngoai_ngu/frontend/`. Đăng nhập bằng tài khoản demo.
Các mục menu chưa chuyển sang giao diện mới (có biểu tượng mũi tên ↗) sẽ mở trang PHP cũ, dùng chung phiên đăng nhập.

**Đã chuyển sang API + giao diện mới:** Đăng nhập/đăng xuất, Tổng quan, Hồ sơ + đổi mật khẩu, Quản lý học viên (thêm/sửa/xóa/tìm kiếm/phân trang).
**Còn dùng giao diện cũ:** các chức năng còn lại (tài khoản, giáo viên, khóa học, lớp, lịch, đăng ký, học phí, học online, thanh toán online, báo cáo...) - sẽ chuyển dần ở các giai đoạn sau.

### API (gọi dạng `api/index.php?r=...`)
| Phương thức | `r=` | Quyền | Mô tả |
|---|---|---|---|
| GET | `auth/me` | công khai | thông tin phiên, CSRF token, menu theo vai trò |
| POST | `auth/login` | công khai | đăng nhập `{username, password}` |
| POST | `auth/logout` | đã đăng nhập | đăng xuất |
| POST | `auth/password` | đã đăng nhập | đổi mật khẩu |
| GET | `profile` | đã đăng nhập | hồ sơ cá nhân |
| GET | `dashboard` | đã đăng nhập | thẻ thống kê, biểu đồ, thông báo, hoạt động |
| GET | `students` (`q`, `status`, `page`, hoặc `id`) | Admin, Giáo vụ | danh sách / chi tiết học viên |
| GET | `students/next-code` | Admin, Giáo vụ | mã học viên gợi ý |
| POST / PUT / DELETE | `students` (PUT, DELETE kèm `id`) | Admin, Giáo vụ | thêm / sửa / xóa |

Quy ước: thành công `{"ok":true,"data":...}`; lỗi `{"ok":false,"message":"...","errors":{"truong":"..."}}` với mã HTTP 401 (chưa đăng nhập), 403 (không đủ quyền), 404, 409 (xung đột dữ liệu), 419 (CSRF hết hạn), 422 (dữ liệu không hợp lệ).
Mọi thao tác ghi bắt buộc có header `X-CSRF-Token` (lấy từ `auth/me`); phiên dùng cookie HttpOnly.

**Chạy frontend ở địa chỉ khác** (ví dụ VS Code Live Server `http://localhost:5500`): sửa `API_URL` trong `frontend/js/config.js` thành `http://localhost/trungtam_ngoai_ngu/api/index.php`; địa chỉ frontend phải có trong `API_ALLOWED_ORIGINS` (`api/bootstrap.php`, đã sẵn các cổng 5500/3000/8080).
