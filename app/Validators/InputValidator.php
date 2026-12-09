<?php
declare(strict_types=1);

namespace App\Validators;

class InputValidator implements ValidatorInterface
{
    public function validate(array $input): array
    {
        $errors = [];
        foreach ($input as $field => $val) {
            if (is_string($val) && mb_strlen(trim($val)) > 1000) {
                $errors[$field] = 'Giá trị vượt quá độ dài tối đa cho phép.';
            }
        }
        return $errors;
    }
}
