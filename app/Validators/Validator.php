<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\HttpException;

/**
 * Small rule based validator producing Persian field level messages.
 *
 * Supported rules: required, email, string, min:N, max:N.
 */
final class Validator
{
    private const LABELS = [
        'business_name' => 'نام کسب‌وکار',
        'name' => 'نام',
        'email' => 'ایمیل',
        'password' => 'رمز عبور',
    ];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public static function validate(array $data, array $rules): array
    {
        $clean = [];
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $ruleset = explode('|', $ruleString);
            $value = $data[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $label = self::LABELS[$field] ?? $field;

            if ($value === null || $value === '') {
                if (in_array('required', $ruleset, true)) {
                    $errors[$field] = $label . ' الزامی است.';
                }

                continue;
            }

            if (!is_string($value)) {
                $errors[$field] = $label . ' باید متن باشد.';

                continue;
            }

            foreach ($ruleset as $rule) {
                if ($rule === 'required' || $rule === 'string') {
                    continue;
                }

                if ($rule === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $errors[$field] = 'ایمیل وارد شده معتبر نیست.';
                }

                if (str_starts_with($rule, 'min:')) {
                    $min = (int) substr($rule, 4);

                    if (mb_strlen($value) < $min) {
                        $errors[$field] = sprintf('%s باید حداقل %s کاراکتر باشد.', $label, fa_number($min));
                    }
                }

                if (str_starts_with($rule, 'max:')) {
                    $max = (int) substr($rule, 4);

                    if (mb_strlen($value) > $max) {
                        $errors[$field] = sprintf('%s نباید بیشتر از %s کاراکتر باشد.', $label, fa_number($max));
                    }
                }
            }

            $clean[$field] = $value;
        }

        if ($errors !== []) {
            throw new HttpException(422, 'اطلاعات ارسال شده معتبر نیست.', $errors);
        }

        return $clean;
    }
}
