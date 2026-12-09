<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MobilePortalResolver
{
    /**
     * Return mobile portal roles permitted for the given user.
     *
     * @return list<string>
     */
    public static function permittedRoles(User $user): array
    {
        $roles = [];

        if ($user->hasRole('Student')) {
            $roles[] = 'student';
        }

        if ($user->hasRole('Parent')) {
            $roles[] = 'parent';
        }

        return $roles;
    }

    /**
     * Read-only resolution of authorized students for the user and active portal role.
     */
    public static function authorizedStudents(User $user, string $role): Collection
    {
        if (! $user->isActive()) {
            return collect();
        }

        if ($role === 'student') {
            if (! $user->hasRole('Student')) {
                return collect();
            }

            return Student::query()
                ->where('user_id', $user->id)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', 'active');
                })
                ->with(['schoolClass', 'section'])
                ->orderBy('id')
                ->get();
        }

        if ($role === 'parent') {
            if (! $user->hasRole('Parent')) {
                return collect();
            }

            $parent = StudentParent::query()
                ->where('user_id', $user->id)
                ->first();

            if (! $parent || ($parent->status && $parent->status !== 'active')) {
                return collect();
            }

            $pivotIds = $parent->students()->pluck('students.id');

            return Student::query()
                ->where(function ($query) use ($parent, $pivotIds) {
                    $query->where('parent_id', $parent->id);

                    if ($parent->student_id) {
                        $query->orWhere('id', $parent->student_id);
                    }

                    if ($pivotIds->isNotEmpty()) {
                        $query->orWhereIn('id', $pivotIds);
                    }
                })
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', 'active');
                })
                ->with(['schoolClass', 'section'])
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get()
                ->unique('id')
                ->values();
        }

        return collect();
    }

    /**
     * Resolve a single authorized student for the user and active role.
     */
    public static function resolveAuthorizedStudent(User $user, string $role, int $studentId): ?Student
    {
        return self::authorizedStudents($user, $role)->firstWhere('id', $studentId);
    }

    /**
     * Format a monetary value as a 2-decimal string.
     */
    public static function decimal(mixed $amount): string
    {
        return number_format((float) ($amount ?? 0), 2, '.', '');
    }

    /**
     * Build a consistent structured error response.
     */
    public static function errorResponse(
        string $code,
        string $message,
        int $status,
        ?Request $request = null,
        array $details = []
    ): JsonResponse {
        $requestId = $request?->attributes->get('request_id') ?? (string) Str::uuid();

        $payload = [
            'error' => [
                'code' => $code,
                'message' => $message,
                'request_id' => $requestId,
            ],
        ];

        if (! empty($details)) {
            $payload['error']['details'] = $details;
        }

        return response()->json($payload, $status);
    }
}
