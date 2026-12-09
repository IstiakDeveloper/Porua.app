<?php

namespace App\Services;

use App\Jobs\SendPushNotificationJob;
use App\Models\Notification;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MobileNotificationService
{
    /**
     * Resolve all active User IDs authorized to receive notifications for a student
     * (the student's own user + all linked guardians from all 3 relationship sources).
     *
     * @return list<int>
     */
    public static function recipientUserIdsForStudent(Student $student): array
    {
        $userIds = [];

        if ($student->user_id) {
            $userIds[] = (int) $student->user_id;
        }

        if ($student->parent_id) {
            $parentUserId = StudentParent::query()
                ->where('id', $student->parent_id)
                ->value('user_id');
            if ($parentUserId) {
                $userIds[] = (int) $parentUserId;
            }
        }

        $directParentUsers = StudentParent::query()
            ->where('student_id', $student->id)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();
        foreach ($directParentUsers as $uid) {
            $userIds[] = (int) $uid;
        }

        if (Schema::hasTable('student_parent_pivot')) {
            $pivotParentIds = DB::table('student_parent_pivot')
                ->where('student_id', $student->id)
                ->pluck('parent_id')
                ->all();

            if (! empty($pivotParentIds)) {
                $pivotUsers = StudentParent::query()
                    ->whereIn('id', $pivotParentIds)
                    ->whereNotNull('user_id')
                    ->pluck('user_id')
                    ->all();
                foreach ($pivotUsers as $uid) {
                    $userIds[] = (int) $uid;
                }
            }
        }

        $unique = array_values(array_unique(array_filter($userIds)));
        if (empty($unique)) {
            return [];
        }

        return User::query()
            ->whereIn('id', $unique)
            ->where('status', 'active')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Notify all authorized users for a student, deduplicated by eventKey.
     */
    public static function notifyStudentAndGuardians(
        Student $student,
        string $type,
        string $title,
        string $message,
        string $pushTitle,
        string $pushBody,
        array $data = [],
        ?string $eventKey = null,
    ): void {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        if ($eventKey && ! Cache::add("mob_notif_dedup:{$eventKey}", true, now()->addMinutes(10))) {
            return;
        }

        $payload = array_merge($data, [
            'student_id' => $student->id,
            'category' => $type,
        ]);

        foreach (self::recipientUserIdsForStudent($student) as $userId) {
            self::sendToUser($userId, $type, $title, $message, $pushTitle, $pushBody, $payload);
        }
    }

    /**
     * Create an in-app notification row and dispatch a generic privacy-safe push job.
     */
    public static function sendToUser(
        int $userId,
        string $type,
        string $title,
        string $message,
        string $pushTitle,
        string $pushBody,
        array $data = [],
    ): void {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $notification = Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'is_read' => false,
        ]);

        SendPushNotificationJob::dispatch(
            $userId,
            $pushTitle,
            $pushBody,
            array_merge($data, ['notification_id' => $notification->id])
        );
    }
}
