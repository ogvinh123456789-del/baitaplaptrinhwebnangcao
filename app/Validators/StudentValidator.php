<?php
declare(strict_types=1);

namespace App\Validators;

class StudentValidator extends InputValidator
{
    public function validate(array $input): array
    {
        $errors = parent::validate($input);

        $code = trim((string)($input['student_code'] ?? ''));
        if ($code === '' || !preg_match('/^[A-Za-z0-9_-]{4,20}$/', $code)) {
            $errors['student_code'] = 'Mã học viên phải từ 4-20 ký tự chữ/số/gạch ngang.';
        }

        $name = trim((string)($input['full_name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['full_name'] = 'Họ và tên phải từ 2 đến 100 ký tự.';
        }

        $email = trim((string)($input['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Địa chỉ email không hợp lệ.';
        }

        $phone = trim((string)($input['phone'] ?? ''));
        if (!preg_match('/^[0-9]{9,12}$/', $phone)) {
            $errors['phone'] = 'Số điện thoại phải gồm 9-12 chữ số.';
        }

        $idCard = trim((string)($input['id_card'] ?? ''));
        if (!preg_match('/^[0-9]{9,12}$/', $idCard)) {
            $errors['id_card'] = 'Số định danh / CCCD phải gồm 9-12 chữ số.';
        }

        $dob = trim((string)($input['date_of_birth'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            $errors['date_of_birth'] = 'Ngày sinh phải có định dạng YYYY-MM-DD.';
        }

        $gpa = (float)($input['gpa'] ?? 0);
        if ($gpa < 0.0 || $gpa > 4.0) {
            $errors['gpa'] = 'GPA phải nằm trong khoảng 0.00 đến 4.00.';
        }

        return $errors;
    }
}
