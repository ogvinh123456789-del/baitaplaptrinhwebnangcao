# Hệ thống Quản lý Đào tạo Trực tuyến — 05 Bài Lab PHP OOP & SQLite

Dự án hiện thực đầy đủ **05 Bài Lab** trong giáo trình *Thực hành Lập trình Web Nâng cao (PHP OOP)* theo kiến trúc **MVC + Repository + Service + Middleware + Validator**, sử dụng **PDO SQLite** để chạy trực tiếp ngay mà không cần cài đặt MySQL server trước.

## Cấu trúc thư mục
- `app/Controllers/`: `AuthController`, `StudentController`, `EnrollmentController`
- `app/Models/`: `User`, `Role`, `Permission`, `Student`, `Course`, `Enrollment`, `AuditLog`
- `app/Repositories/`: `BaseRepository`, `UserRepository`, `StudentRepository`, `CourseRepository`, `EnrollmentRepository`, `ResultRepository`, `AuditLogRepository`
- `app/Services/`: `AuthService`, `StudentService`, `EnrollmentService`, `DataMaskingService`, `AuditService`, `CsrfTokenService`, `BackupService`, `HealthCheckService`
- `app/Validators/`: `ValidatorInterface`, `InputValidator`, `StudentValidator`
- `app/Middleware/`: `AuthMiddleware`, `RoleMiddleware`, `SecurityMiddleware`
- `app/Core/`: `ConfigManager`, `Database`, `Logger`, `ErrorHandler`
- `database/schema_sqlite.sql`: Lược đồ bảng, khóa ngoại, SQLite Trigger và dữ liệu mẫu 4 vai trò (`admin`, `manager`, `instructor`, `student`).
- `public/index.php`: Điểm vào ứng dụng và giao diện hiện đại kết nối SQLite.

## Cách chạy nhanh
```bash
composer dump-autoload
cp .env.example .env
php -S localhost:8080 -t public
```
Mở trình duyệt tại `http://localhost:8080`. Mật khẩu các tài khoản mẫu: `Password@123`.
