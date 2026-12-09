<?php

class ContactValidation {
    public static function phone(string $value): bool {
        return preg_match('/\A[0-9]{10}\z/', $value) === 1;
    }

    public static function email(string $value): bool {
        return strlen($value) <= 150
            && filter_var($value, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/@[^@]+\.[^@]+$/', $value) === 1;
    }
}
