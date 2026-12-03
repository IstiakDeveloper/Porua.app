<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class FinancialPostingDate implements ValidationRule
{
    private function __construct(private readonly User $user) {}

    public static function rules(User $user, bool $required = true): array
    {
        return ['bail', $required ? 'required' : 'nullable', 'date_format:Y-m-d', new self($user)];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $today = now(config('app.timezone'))->toDateString();

        if ($value === $today) {
            return;
        }

        if (! $this->user->isSuperAdmin()) {
            $fail('পোস্টিংয়ের তারিখ আজকের হতে হবে। তারিখ বদলে গেলে পেজটি রিফ্রেশ করুন।');
        } elseif ($value > $today) {
            $fail('ভবিষ্যতের তারিখে আর্থিক পোস্টিং দেওয়া যাবে না।');
        }
    }
}
