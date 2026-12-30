<?php

namespace App\Support;

use App\Models\Student;

final class BdPhone
{
    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /** First mobile number in the text as 8801XXXXXXXXX, or null. */
    public static function normalize(?string $text): ?string
    {
        $text = preg_replace('/[\s().-]+/u', '', strtr((string) $text, self::DIGITS));

        return preg_match('/(?<!\d)(?:\+?88)?(01[3-9]\d{8})(?!\d)/', (string) $text, $match) ? '88'.$match[1] : null;
    }

    public static function forStudent(Student $student): ?string
    {
        foreach (['father_mobile', 'father_phone', 'mother_mobile', 'mother_phone', 'guardian_phone', 'phone'] as $field) {
            if ($number = self::normalize($student->{$field})) {
                return $number;
            }
        }

        return null;
    }

    public static function toBangla(string $text): string
    {
        return strtr($text, array_flip(self::DIGITS));
    }
}
