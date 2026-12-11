# Là Mộc ERP

Hệ thống quản trị nội bộ cho xưởng gỗ **Là Mộc**, xây dựng bằng **Laravel 12 + MySQL**, chạy trực tiếp trên **XAMPP**. Giao diện xanh rừng – trắng – giấy ấm, tối ưu cho công việc hằng ngày của xưởng.

Dự án gồm đầy đủ các phân hệ nghiệp vụ F01–F10, API bảo vệ bằng token, phân quyền theo vai trò và ghi nhật ký thao tác. **Không có dữ liệu nghiệp vụ mẫu** — cơ sở dữ liệu chỉ có tài khoản quản trị đầu tiên để đăng nhập.

---

## 1. Công nghệ & yêu cầu

| Thành phần | Phiên bản / ghi chú |
|---|---|
| PHP | 8.2+ (đã kiểm tra với XAMPP PHP 8.2.12) |
| Laravel | 12 |
| MySQL / MariaDB | MariaDB 10.4+ hoặc MySQL 8+ |
| Web server | Apache trong XAMPP |
| Giao diện | Blade + CSS/JS thuần (không cần npm build) |
| Xác thực | Session cho web + Bearer token cho API |

Không cần chạy `npm install`, Vite hay build frontend. Tài nguyên nằm trong `public/assets/`.

---

## 2. Cài đặt trên XAMPP

### 2.1. Đặt mã nguồn

Đặt thư mục dự án tại:

```text
C:\xampp\htdocs\LaMocKho
```

### 2.2. Tạo cơ sở dữ liệu

Mở phpMyAdmin (`http://localhost/phpmyadmin`) và tạo database:

```sql
CREATE DATABASE la_moc_kho CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2.3. Cấu hình môi trường

```powershell
cd C:\xampp\htdocs\LaMocKho
Copy-Item .env.example .env
C:\xampp\php\php.exe artisan key:generate
```

Chỉnh `.env` nếu MySQL của bạn dùng mật khẩu:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=la_moc_kho
DB_USERNAME=root
DB_PASSWORD=
```

Các cấu hình quan trọng khác đã được đặt sẵn:

```dotenv
APP_URL=http://localhost/LaMocKho/public
APP_TIMEZONE=Asia/Ho_Chi_Minh
APP_LOCALE=vi
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
```

### 2.4. Cài dependency (nếu thư mục `vendor/` chưa có)

```powershell
composer install
```

Nếu máy chưa có Composer toàn cục, tải `composer.phar` và chạy:

```powershell
C:\xampp\php\php.exe composer.phar install
```

### 2.5. Tạo bảng và tài khoản quản trị

```powershell
C:\xampp\php\php.exe artisan migrate --seed
```

Kết quả tạo tài khoản:

| Tên đăng nhập | Mật khẩu | Vai trò |
|---|---|---|
| `admin` | `Admin@123` | Quản trị viên |

> Đây là tài khoản khởi tạo duy nhất, **không phải dữ liệu demo**. Hãy đổi mật khẩu ngay sau lần đăng nhập đầu tiên tại **Quản trị → Tài khoản**.

### 2.6. Chạy ứng dụng

**Cách 1 — XAMPP Apache (khuyến nghị):**

```text
http://localhost/LaMocKho/public
```

**Cách 2 — PHP built-in server:**

```powershell
C:\xampp\php\php.exe artisan serve
```

Mở `http://127.0.0.1:8000`.

---

## 3. Đăng nhập & quên mật khẩu

- Đăng nhập bằng **tên đăng nhập + mật khẩu** (không dùng email đăng nhập).
- Có ghi nhớ đăng nhập, giới hạn 5 lần thử / phút theo tên đăng nhập + IP.
- Quên mật khẩu: nhập **email tài khoản** tại `/quen-mat-khau`.

Ở môi trường local, `MAIL_MAILER=log` nên email không được gửi thật. Liên kết đặt lại mật khẩu nằm trong:

```text
storage/logs/laravel.log
```

Tìm nhanh trên Windows:

```powershell
Select-String -Path storage\logs\laravel.log -Pattern "/dat-lai-mat-khau/" | Select-Object -Last 3
```

Khi triển khai thật, đổi `MAIL_MAILER=smtp` và cấu hình `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`.

---

## 4. Phân hệ nghiệp vụ

Sidebar được tổ chức theo nhóm và phân quyền vai trò:

| Mã | Phân hệ | Nội dung chính |
|---|---|---|
| F01 | Tổng quan | KPI đơn hàng, lệnh, tồn kho, giờ công, chất lượng; báo cáo nhanh |
| F02 | Sản phẩm & định mức | Sản phẩm, biến thể, phiên bản kỹ thuật, cấu tạo, quy cách, BOM, định mức công, nhóm thợ |
| F03 | Kho & vật tư | Vật tư, lô tồn, nhập/xuất/trả/điều chỉnh, giữ vật tư, kiểm kê |
| F04 | Mua hàng & nguồn cung | Nhà cung cấp, nguồn cung theo quy cách, yêu cầu mua, đơn mua |
| F05 | Đơn hàng & lệnh sản xuất | Khách hàng, yêu cầu, đơn hàng, lịch sử giá, lệnh, phân bổ nhu cầu, nhu cầu NVL/công |
| F06 | Kế hoạch & công suất | Lịch sản xuất, quỹ giờ làm, nhật ký công |
| F07 | Nhân sự & chấm công | Nhân viên, kỹ năng, chấm công |
| F08 | Chất lượng & nghiệm thu | Kiểm tra, lỗi, bàn giao, phân bổ nghiệm thu, phát sinh, trách nhiệm chi phí |
| F09 | Tài chính & báo cáo | Chi phí, phân bổ, kỳ kế toán, KPI; 5 báo cáo tổng hợp |
| F10 | Quản trị hệ thống | Tài khoản, vai trò, quyền, token API, nhật ký, cấu hình |

Mỗi bảng dữ liệu có:

- Tìm kiếm nhanh (debounce), lọc theo trạng thái/loại/tham chiếu, khoảng ngày, gồm bản ghi đã xóa.
- Sắp xếp theo cột, phân trang 10/25/50/100 dòng.
- Xuất CSV (UTF-8 BOM, mở tốt bằng Excel).
- Xem chi tiết, thêm/sửa trong drawer, xóa mềm có xác nhận.
- Trạng thái tải, trạng thái rỗng và thông báo lỗi rõ ràng.

---

## 5. Kiến trúc dữ liệu

### 5.1. Quy ước chung

- **Không khai báo khóa ngoại CSDL** giữa các bảng; quan hệ nghiệp vụ được xử lý ở tầng ứng dụng và cấu hình `refs` trong `config/lamoc.php`.
- Mọi bảng nghiệp vụ đều có 5 trường kiểm toán bắt buộc:

| Trường | Kiểu | Ý nghĩa |
|---|---|---|
| `deleted` | boolean | Xóa mềm (0 = còn, 1 = đã xóa) |
| `created_date` | datetime | Thời điểm tạo |
| `created_user` | bigint | ID tài khoản tạo |
| `updated_date` | datetime | Thời điểm cập nhật |
| `updated_user` | bigint | ID tài khoản cập nhật |

- API tự đóng dấu 5 trường này ở server. **Không nhận `userId`, `created_user`, `updated_user` từ trình duyệt.**
- Lọc mặc định luôn thêm `deleted = 0`. Bản ghi xóa mềm vẫn xem được khi bật “Gồm đã xóa”.
- Mật khẩu, `remember_token`, `token_hash` không bao giờ trả ra API.

### 5.2. Tệp cấu hình trung tâm

`config/lamoc.php` mô tả:

- Nhóm sidebar, phân hệ, vai trò.
- Bộ lựa chọn trạng thái dùng chung.
- Nhãn cột tiếng Việt.
- Quan hệ tham chiếu logic (bảng, cột nhãn, cột mã).
- Danh sách resource, cột hiển thị, cột tìm kiếm, form section.

Thêm một bảng mới vào hệ thống chủ yếu là thêm migration + một mục trong `config/lamoc.php`; controller, API, bảng, form và bộ lọc dùng chung sẽ tự phục vụ.

### 5.3. Migration

```text
database/migrations/
├── 2026_01_01_000001_create_system_tables.php      # tài khoản, vai trò, quyền, token, nhật ký
├── 2026_01_01_000002_create_catalog_tables.php     # sản phẩm, BOM, định mức
├── 2026_01_01_000003_create_warehouse_tables.php   # kho, lô, giữ vật tư, kiểm kê
├── 2026_01_01_000004_create_purchasing_tables.php  # nhà cung cấp, yêu cầu mua, đơn mua
├── 2026_01_01_000005_create_sales_production_tables.php
├── 2026_01_01_000006_create_planning_tables.php
├── 2026_01_01_000007_create_quality_tables.php
└── 2026_01_01_000008_create_finance_tables.php
```

Reset toàn bộ dữ liệu (cẩn thận, mất dữ liệu):

```powershell
C:\xampp\php\php.exe artisan migrate:fresh --seed
```

---

## 6. API

Tất cả endpoint dữ liệu đều yêu cầu:

```http
Authorization: Bearer <token>
Accept: application/json
```

Token do server phát hành. Web đang đăng nhập tự nhận token qua middleware `web.api-token`; client bên ngoài lấy token qua API login.

### 6.1. Lấy token

```powershell
$body = @{ ten_dang_nhap = "admin"; mat_khau = "Admin@123"; ten_thiet_bi = "Postman" } | ConvertTo-Json
Invoke-RestMethod -Method Post -Uri "http://localhost/LaMocKho/public/api/auth/login" `
  -ContentType "application/json" -Body $body
```

Phản hồi:

```json
{
  "message": "Đăng nhập thành công.",
  "token": "…",
  "token_type": "Bearer",
  "expires_at": "2026-…",
  "user": { "id": 1, "ten_dang_nhap": "admin", "vai_tro_chinh": "ADMIN" }
}
```

### 6.2. Endpoint chính

| Method | Đường dẫn | Chức năng |
|---|---|---|
| POST | `/api/auth/login` | Đăng nhập, phát hành token |
| GET | `/api/auth/me` | Thông tin tài khoản theo token |
| POST | `/api/auth/logout` | Thu hồi token hiện tại |
| GET | `/api/dashboard` | Số liệu tổng quan |
| GET | `/api/reports` | Danh mục báo cáo |
| GET | `/api/reports/{key}` | Dữ liệu báo cáo (`chi-phi-lenh`, `nang-suat-nhom`, `ton-kho`, `tien-do-lenh`, `ban-giao-thang`) |
| GET | `/api/resources/{resource}/meta` | Metadata cột, form, bộ lọc, quyền |
| GET | `/api/resources/{resource}` | Danh sách + tìm kiếm/lọc/phân trang |
| GET | `/api/resources/{resource}/{id}` | Chi tiết |
| POST | `/api/resources/{resource}` | Thêm mới |
| PUT/PATCH | `/api/resources/{resource}/{id}` | Cập nhật |
| DELETE | `/api/resources/{resource}/{id}` | Xóa mềm |
| GET | `/api/resources/{resource}/export` | Xuất CSV |
| GET | `/api/resources/{resource}/options/{field}` | Danh sách chọn cho cột tham chiếu |

Ví dụ resource key: `san-pham`, `vat-tu`, `lo-vat-tu`, `don-hang`, `lenh`, `nhan-vien`, `kiem-tra`, `chi-phi`, `tai-khoan`…

### 6.3. Tham số danh sách

```text
GET /api/resources/don-hang?page=1&per_page=25&q=HD
    &filters[trang_thai]=DANG_SAN_XUAT
    &filters[khach_hang_id]=3
    &date_from=2026-01-01&date_to=2026-12-31
    &sort=ngay_dat&direction=desc
    &include_deleted=0
```

- `q`: tìm nhanh trên các cột được cấu hình `search`.
- `filters[...]`: chỉ chấp nhận cột có thật trong bảng.
- `sort`: chỉ chấp nhận cột có thật; mặc định `id desc`.
- `include_deleted=1`: gồm bản ghi đã xóa mềm.
- `per_page`: 10, 25, 50 hoặc 100.

### 6.4. Bảo mật API

- Token lưu dạng **SHA-256 hash** trong bảng `api_token`, không lưu token gốc.
- Token có hạn dùng, có thể thu hồi; mỗi lần dùng cập nhật `lan_su_dung_cuoi`.
- Middleware `api.token` xác thực token và gắn user vào request; **không đọc user ID từ client**.
- Mọi resource kiểm tra quyền theo module/vai trò trước khi đọc hoặc ghi.
- Tài khoản bị khóa, đã xóa hoặc token hết hạn đều bị từ chối.
- Tài khoản đổi mật khẩu hoặc bị khóa sẽ bị thu hồi toàn bộ token.

---

## 7. Cấu trúc mã nguồn chính

```text
app/
├── Http/Controllers/
│   ├── Auth/LoginController.php
│   ├── Auth/PasswordResetController.php
│   ├── Api/{Auth,Resource,Dashboard,Report}Controller.php
│   └── PageController.php
├── Http/Middleware/
│   ├── AuthenticateApiToken.php
│   └── EnsureSessionApiToken.php
├── Services/
│   ├── ResourceService.php      # danh sách, ghi, xóa mềm, options, CSV
│   ├── ResourceValidator.php    # validate theo schema thật
│   ├── SchemaMeta.php           # metadata cột/form
│   └── TokenService.php         # phát hành/kiểm tra/thu hồi token
├── Support/Lamoc.php            # cấu hình, quyền, nhật ký
└── Models/User.php

config/lamoc.php                 # cấu hình phân hệ, resource, nhãn, refs
public/assets/app.css            # design system
public/assets/app.js             # datatable, form, dashboard, báo cáo
resources/views/
├── layouts/{app,guest}.blade.php
├── auth/{login,forgot-password,reset-password}.blade.php
└── app/{dashboard,module,reports}.blade.php
```

---

## 8. Kiểm tra nhanh sau cài đặt

```powershell
C:\xampp\php\php.exe artisan route:list
C:\xampp\php\php.exe artisan migrate:status
```

Mở `http://localhost/LaMocKho/public`, đăng nhập `admin / Admin@123`, vào **Quản trị → Tài khoản** để đổi mật khẩu.

---

## 9. Triển khai thật — checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `APP_URL` đúng tên miền
- [ ] Đổi mật khẩu `admin`, tạo tài khoản riêng cho từng vai trò
- [ ] Cấu hình SMTP thật cho quên mật khẩu
- [ ] Bật HTTPS
- [ ] Sao lưu database định kỳ
- [ ] Giới hạn quyền truy cập thư mục `storage/`, `.env`
- [ ] Cân nhắc đặt `public/` làm document root thay vì truy cập qua `/public`

---

## 10. Ghi chú

- Dự án không seed dữ liệu nghiệp vụ mẫu. Các bảng bắt đầu trống để xưởng nhập dữ liệu thật.
- Tài liệu nghiệp vụ gốc nằm trong thư mục `tài liệu/`.
- Token web được tạo lại khi hết hạn hoặc sau khi đổi mật khẩu; JavaScript tự tải lại trang khi gặp `401`.
