PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;

CREATE TABLE IF NOT EXISTS roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    module TEXT NOT NULL DEFAULT 'general'
);

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INTEGER NOT NULL,
    permission_id INTEGER NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    email TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    role_id INTEGER NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    failed_attempts INTEGER NOT NULL DEFAULT 0,
    locked_until INTEGER NOT NULL DEFAULT 0,
    last_login_at TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (role_id) REFERENCES roles(id)
);

CREATE TABLE IF NOT EXISTS departments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    dean_name TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS classes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    department_id INTEGER NOT NULL,
    academic_year TEXT NOT NULL DEFAULT '2025-2026',
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

CREATE TABLE IF NOT EXISTS students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_code TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    phone TEXT NOT NULL,
    id_card TEXT NOT NULL,
    date_of_birth TEXT NOT NULL,
    address TEXT NOT NULL DEFAULT '',
    class_id INTEGER NOT NULL,
    department_id INTEGER NOT NULL,
    gpa REAL NOT NULL DEFAULT 0.0,
    status TEXT NOT NULL DEFAULT 'active',
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (class_id) REFERENCES classes(id),
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

CREATE TABLE IF NOT EXISTS courses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_code TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    credits INTEGER NOT NULL DEFAULT 3,
    max_seats INTEGER NOT NULL DEFAULT 40,
    enrolled_count INTEGER NOT NULL DEFAULT 0,
    instructor_name TEXT NOT NULL DEFAULT '',
    semester TEXT NOT NULL DEFAULT 'HK1-2026',
    status TEXT NOT NULL DEFAULT 'open',
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS enrollments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    student_id INTEGER DEFAULT NULL,
    course_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'enrolled',
    enrolled_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    UNIQUE(user_id, course_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS results (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    course_id INTEGER NOT NULL,
    midterm_score REAL NOT NULL DEFAULT 0,
    final_score REAL NOT NULL DEFAULT 0,
    total_score REAL NOT NULL DEFAULT 0,
    grade_letter TEXT NOT NULL DEFAULT 'F',
    passed INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    UNIQUE(student_id, course_id),
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_user_id INTEGER DEFAULT NULL,
    actor_username TEXT NOT NULL DEFAULT 'system',
    actor_role TEXT NOT NULL DEFAULT 'system',
    action TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id TEXT NOT NULL DEFAULT '',
    details_json TEXT NOT NULL DEFAULT '{}',
    ip_address TEXT NOT NULL DEFAULT '127.0.0.1',
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- SQLite Triggers for Lab 04 (audit trail on student & result mutations)
CREATE TRIGGER IF NOT EXISTS trg_students_after_insert
AFTER INSERT ON students
BEGIN
    INSERT INTO audit_logs (actor_username, actor_role, action, entity_type, entity_id, details_json)
    VALUES (
        'db_trigger',
        'system',
        'DB_TRIGGER_INSERT',
        'student',
        CAST(NEW.id AS TEXT),
        json_object('student_code', NEW.student_code, 'full_name', NEW.full_name, 'status', NEW.status)
    );
END;

CREATE TRIGGER IF NOT EXISTS trg_students_after_update
AFTER UPDATE ON students
BEGIN
    INSERT INTO audit_logs (actor_username, actor_role, action, entity_type, entity_id, details_json)
    VALUES (
        'db_trigger',
        'system',
        'DB_TRIGGER_UPDATE',
        'student',
        CAST(NEW.id AS TEXT),
        json_object(
            'old_gpa', OLD.gpa, 'new_gpa', NEW.gpa,
            'old_status', OLD.status, 'new_status', NEW.status,
            'old_phone', OLD.phone, 'new_phone', NEW.phone
        )
    );
END;

CREATE TRIGGER IF NOT EXISTS trg_results_after_insert
AFTER INSERT ON results
BEGIN
    INSERT INTO audit_logs (actor_username, actor_role, action, entity_type, entity_id, details_json)
    VALUES (
        'db_trigger',
        'system',
        'GRADE_RECORDED',
        'result',
        CAST(NEW.id AS TEXT),
        json_object('student_id', NEW.student_id, 'course_id', NEW.course_id, 'total_score', NEW.total_score, 'grade_letter', NEW.grade_letter)
    );
END;

CREATE TRIGGER IF NOT EXISTS trg_results_after_update
AFTER UPDATE ON results
BEGIN
    INSERT INTO audit_logs (actor_username, actor_role, action, entity_type, entity_id, details_json)
    VALUES (
        'db_trigger',
        'system',
        'GRADE_UPDATED',
        'result',
        CAST(NEW.id AS TEXT),
        json_object('student_id', NEW.student_id, 'course_id', NEW.course_id, 'old_score', OLD.total_score, 'new_score', NEW.total_score, 'grade_letter', NEW.grade_letter)
    );
END;

-- Seed Roles (4 roles required in Lab 01)
INSERT OR IGNORE INTO roles (id, code, name, description) VALUES
(1, 'admin', 'Quản trị viên', 'Toàn quyền quản trị hệ thống, người dùng, phân quyền, sao lưu và nhật ký'),
(2, 'manager', 'Cán bộ quản lý', 'Quản lý hồ sơ học viên, khóa học, kết quả học tập và xem nhật ký dữ liệu'),
(3, 'instructor', 'Giảng viên', 'Xem danh sách lớp/khóa học, nhập và cập nhật điểm học tập'),
(4, 'student', 'Học viên', 'Xem thông tin cá nhân, duyệt khóa học, đăng ký/hủy đăng ký môn học');

-- Seed Permissions
INSERT OR IGNORE INTO permissions (id, code, name, module) VALUES
(1, 'user.manage', 'Quản lý tài khoản và phân quyền', 'auth'),
(2, 'student.view', 'Xem danh sách học viên', 'students'),
(3, 'student.create', 'Thêm hồ sơ học viên', 'students'),
(4, 'student.update', 'Cập nhật hồ sơ học viên', 'students'),
(5, 'student.delete', 'Xóa hồ sơ học viên', 'students'),
(6, 'student.view_pii', 'Xem dữ liệu cá nhân đầy đủ (không che)', 'students'),
(7, 'course.manage', 'Quản lý khóa học', 'courses'),
(8, 'course.enroll', 'Đăng ký / hủy đăng ký khóa học', 'enrollments'),
(9, 'grade.manage', 'Nhập và cập nhật điểm học tập', 'grades'),
(10, 'audit.view', 'Xem nhật ký hệ thống & truy cập dữ liệu', 'audit'),
(11, 'system.backup', 'Sao lưu và kiểm tra sức khỏe hệ thống', 'ops');

-- Map Role -> Permissions
INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES
(1, 1),(1, 2),(1, 3),(1, 4),(1, 5),(1, 6),(1, 7),(1, 8),(1, 9),(1, 10),(1, 11),
(2, 2),(2, 3),(2, 4),(2, 6),(2, 7),(2, 9),(2, 10),
(3, 2),(3, 7),(3, 9),
(4, 7),(4, 8);

-- Seed Departments
INSERT OR IGNORE INTO departments (id, code, name, dean_name) VALUES
(1, 'CNTT', 'Khoa Công nghệ Thông tin', 'TS. Trần Minh Khoa'),
(2, 'KTDL', 'Khoa Kỹ thuật Dữ liệu & Hệ thống', 'ThS. Lê Thị Thu Hà'),
(3, 'QTKD', 'Khoa Quản trị & Chuyển đổi số', 'ThS. Phạm Quốc Bảo');

-- Seed Classes
INSERT OR IGNORE INTO classes (id, code, name, department_id, academic_year) VALUES
(1, 'LTW26A', 'Lập trình Web Nâng cao K26A', 1, '2026-2027'),
(2, 'CSDL26B', 'Cơ sở dữ liệu & Hệ thống K26B', 2, '2026-2027'),
(3, 'CDS26C', 'Quản trị Hệ thống Thông tin K26C', 3, '2026-2027');

-- Seed Users (password for all demo accounts is: Password@123)
-- Hash generated with password_hash('Password@123', PASSWORD_BCRYPT)
INSERT OR IGNORE INTO users (id, username, email, full_name, password_hash, role_id, is_active) VALUES
(1, 'admin', 'admin@edulms.edu.vn', 'Nguyễn Văn Quản Trị', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 1),
(2, 'canbo01', 'canbo01@edulms.edu.vn', 'Trần Thị Mai Hương', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 1),
(3, 'giangvien01', 'gv01@edulms.edu.vn', 'ThS. Đặng Hoàng Nam', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, 1),
(4, 'hocvien01', 'hv01@edulms.edu.vn', 'Lê Minh Khôi', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 1),
(5, 'hocvien02', 'hv02@edulms.edu.vn', 'Phạm Ngọc Ánh', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 1);

-- Seed Students (mock educational data)
INSERT OR IGNORE INTO students (id, student_code, full_name, email, phone, id_card, date_of_birth, address, class_id, department_id, gpa, status) VALUES
(1, 'SV2026001', 'Lê Minh Khôi', 'hv01@edulms.edu.vn', '0901234567', '094205001122', '2005-03-14', 'Phường Phú Lợi, TP. Cần Thơ', 1, 1, 3.65, 'active'),
(2, 'SV2026002', 'Phạm Ngọc Ánh', 'hv02@edulms.edu.vn', '0912345678', '094205003344', '2005-07-22', 'Phường 1, Sóc Trăng, Cần Thơ', 1, 1, 3.82, 'active'),
(3, 'SV2026003', 'Võ Quốc Tuấn', 'tuan.vq@edulms.edu.vn', '0923456789', '094205005566', '2005-11-08', 'Ninh Kiều, TP. Cần Thơ', 2, 2, 3.20, 'active'),
(4, 'SV2026004', 'Huỳnh Thảo Vy', 'vy.ht@edulms.edu.vn', '0934567890', '094205007788', '2005-01-30', 'Mỹ Xuyên, Sóc Trăng, Cần Thơ', 2, 2, 3.45, 'active'),
(5, 'SV2026005', 'Nguyễn Gia Huy', 'huy.ng@edulms.edu.vn', '0945678901', '094205009900', '2004-09-19', 'Cái Răng, TP. Cần Thơ', 3, 3, 2.95, 'active'),
(6, 'SV2026006', 'Bùi Khánh Linh', 'linh.bk@edulms.edu.vn', '0956789012', '094205001234', '2005-05-04', 'Kế Sách, Sóc Trăng, Cần Thơ', 1, 1, 3.55, 'active');

-- Seed Courses
INSERT OR IGNORE INTO courses (id, course_code, title, description, credits, max_seats, enrolled_count, instructor_name, semester, status) VALUES
(1, 'WEB401', 'Lập trình Web Nâng cao (PHP OOP & MVC)', 'Xây dựng hệ thống đào tạo trực tuyến theo kiến trúc MVC, Repository, Service, bảo mật OWASP và triển khai Linux.', 4, 45, 2, 'ThS. Đặng Hoàng Nam', 'HK1-2026', 'open'),
(2, 'DBS302', 'Quản trị Cơ sở dữ liệu & Nhật ký Hệ thống', 'Thiết kế CSDL quan hệ, Transaction, Trigger, Audit Log, sao lưu phục hồi và tối ưu truy vấn.', 3, 40, 1, 'TS. Trần Minh Khoa', 'HK1-2026', 'open'),
(3, 'SEC405', 'An toàn Thông tin Ứng dụng Web', 'Phòng chống SQLi, XSS, CSRF, IDOR, quản lý phiên an toàn và đánh giá lỗ hổng ứng dụng.', 3, 35, 1, 'ThS. Lê Thị Thu Hà', 'HK1-2026', 'open'),
(4, 'OPS410', 'Triển khai & Vận hành Hệ thống Linux Server', 'Cấu hình Apache VirtualHost, HTTPS/TLS, Security Headers, giám sát log và Health Check.', 3, 30, 0, 'ThS. Phạm Quốc Bảo', 'HK1-2026', 'open');

-- Seed Enrollments
INSERT OR IGNORE INTO enrollments (id, user_id, student_id, course_id, status) VALUES
(1, 4, 1, 1, 'enrolled'),
(2, 4, 1, 2, 'enrolled'),
(3, 5, 2, 1, 'enrolled'),
(4, 5, 2, 3, 'enrolled');

-- Seed Results
INSERT OR IGNORE INTO results (id, student_id, course_id, midterm_score, final_score, total_score, grade_letter, passed) VALUES
(1, 1, 1, 8.5, 9.0, 8.8, 'A', 1),
(2, 2, 1, 9.0, 9.5, 9.3, 'A+', 1),
(3, 3, 2, 7.5, 8.0, 7.8, 'B+', 1);

-- Initial Audit Log
INSERT OR IGNORE INTO audit_logs (actor_user_id, actor_username, actor_role, action, entity_type, entity_id, details_json) VALUES
(1, 'admin', 'admin', 'SYSTEM_SEED_INIT', 'system', '0', '{"message":"Khởi tạo dữ liệu mẫu SQLite cho 5 bài Lab PHP OOP"}');
