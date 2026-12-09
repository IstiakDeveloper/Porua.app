<?php

namespace App\Observers;

use App\Models\BookIssue;
use App\Models\FeeCollection;
use App\Models\Notice;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Services\MobileNotificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class MobileNotificationObserver
{
    public function saved(Model $model): void
    {
        try {
            match (true) {
                $model instanceof StudentAttendance => $this->handleAttendance($model),
                $model instanceof FeeCollection => $this->handleFee($model),
                $model instanceof Result => $this->handleResult($model),
                $model instanceof Notice => $this->handleNotice($model),
                $model instanceof BookIssue => $this->handleBookIssue($model),
                default => null,
            };
        } catch (\Throwable) {
            // Never block primary academic/financial transactions if notification dispatch fails
        }
    }

    private function handleAttendance(StudentAttendance $attendance): void
    {
        if (! $attendance->wasRecentlyCreated
            && ! $attendance->wasChanged(['status', 'in_time', 'out_time'])) {
            return;
        }

        $student = $attendance->student;
        if (! $student) {
            return;
        }

        $dateStr = $attendance->date?->format('Y-m-d') ?? now()->toDateString();
        $statusLabel = ucfirst(str_replace('_', ' ', (string) $attendance->status));

        MobileNotificationService::notifyStudentAndGuardians(
            student: $student,
            type: 'attendance',
            title: "Attendance: {$statusLabel}",
            message: "{$student->full_name} marked {$statusLabel} on {$dateStr}.",
            pushTitle: 'Attendance Update',
            pushBody: 'New attendance update recorded.',
            data: ['route' => '/attendance', 'date' => $dateStr],
            eventKey: "att:{$student->id}:{$dateStr}:{$attendance->status}:{$attendance->in_time}:{$attendance->out_time}",
        );
    }

    private function handleFee(FeeCollection $fee): void
    {
        if (! $fee->wasRecentlyCreated && ! $fee->wasChanged('status')) {
            return;
        }

        $student = $fee->student;
        if (! $student) {
            return;
        }

        if ($fee->status === 'paid') {
            MobileNotificationService::notifyStudentAndGuardians(
                student: $student,
                type: 'fees',
                title: 'Fee Payment Received',
                message: "Receipt {$fee->receipt_number}: BDT {$fee->paid_amount} paid for {$student->full_name}.",
                pushTitle: 'Fee Receipt',
                pushBody: 'New fee payment receipt issued.',
                data: ['route' => "/fees/{$fee->id}/receipt", 'fee_id' => $fee->id],
                eventKey: "fee_paid:{$fee->id}:{$fee->paid_amount}",
            );
            return;
        }

        if ($fee->status === 'overdue') {
            MobileNotificationService::notifyStudentAndGuardians(
                student: $student,
                type: 'fees',
                title: 'Fee Overdue Reminder',
                message: "BDT {$fee->remaining} fee is overdue for {$student->full_name}.",
                pushTitle: 'Fee Reminder',
                pushBody: 'You have an overdue fee reminder.',
                data: ['route' => '/fees', 'fee_id' => $fee->id],
                eventKey: "fee_overdue:{$fee->id}",
            );
            return;
        }

        if ($fee->wasRecentlyCreated && $fee->status === 'pending') {
            MobileNotificationService::notifyStudentAndGuardians(
                student: $student,
                type: 'fees',
                title: 'New Fee Generated',
                message: "BDT {$fee->total_amount} fee added for {$student->full_name}.",
                pushTitle: 'Fee Update',
                pushBody: 'A new fee item has been added.',
                data: ['route' => '/fees', 'fee_id' => $fee->id],
                eventKey: "fee_new:{$fee->id}",
            );
        }
    }

    private function handleResult(Result $result): void
    {
        if (! $result->is_published) {
            return;
        }

        if (! $result->wasRecentlyCreated && ! $result->wasChanged('is_published')) {
            return;
        }

        $student = $result->student;
        if (! $student) {
            return;
        }

        $examName = $result->exam?->name ?? 'Exam';

        MobileNotificationService::notifyStudentAndGuardians(
            student: $student,
            type: 'results',
            title: "Result Published: {$examName}",
            message: "{$student->full_name} — Grade {$result->grade}, GPA {$result->gpa}.",
            pushTitle: 'Result Published',
            pushBody: 'A new exam result has been published.',
            data: ['route' => "/results/{$result->id}", 'result_id' => $result->id],
            eventKey: "result_pub:{$result->id}",
        );
    }

    private function handleNotice(Notice $notice): void
    {
        if (! $notice->is_published) {
            return;
        }

        if (! $notice->wasRecentlyCreated && ! $notice->wasChanged('is_published')) {
            return;
        }

        $audience = is_array($notice->target_audience) ? $notice->target_audience : [];
        $classes = is_array($notice->target_classes) ? $notice->target_classes : [];

        $isGeneral = collect($audience)->contains(
            fn ($a) => in_array(strtolower((string) $a), ['all', 'student', 'parent'], true)
        );

        $studentsQuery = Student::query()->where(function ($q) {
            $q->whereNull('status')->orWhere('status', 'active');
        });

        if (! $isGeneral && ! empty($classes)) {
            $studentsQuery->whereIn('class_id', $classes);
        } elseif (! $isGeneral && empty($classes)) {
            return;
        }

        $notifiedUserIds = [];
        $preview = Str::limit(strip_tags((string) $notice->content), 120);

        $studentsQuery->chunkById(100, function ($students) use ($notice, $preview, &$notifiedUserIds) {
            foreach ($students as $student) {
                foreach (MobileNotificationService::recipientUserIdsForStudent($student) as $uid) {
                    if (isset($notifiedUserIds[$uid])) {
                        continue;
                    }
                    $notifiedUserIds[$uid] = true;

                    MobileNotificationService::sendToUser(
                        userId: $uid,
                        type: 'notices',
                        title: "Notice: {$notice->title}",
                        message: $preview,
                        pushTitle: 'School Notice',
                        pushBody: 'New school notice posted.',
                        data: [
                            'route' => "/notices/{$notice->id}",
                            'notice_id' => $notice->id,
                            'student_id' => $student->id,
                        ],
                    );
                }
            }
        });
    }

    private function handleBookIssue(BookIssue $issue): void
    {
        if ($issue->issueable_type !== Student::class) {
            return;
        }

        if (! $issue->wasRecentlyCreated && ! ($issue->wasChanged('status') && $issue->status === 'overdue')) {
            return;
        }

        $student = Student::find($issue->issueable_id);
        if (! $student) {
            return;
        }

        $bookTitle = $issue->book?->title ?? 'Library Book';
        $dueStr = $issue->due_date?->format('Y-m-d') ?? '';

        MobileNotificationService::notifyStudentAndGuardians(
            student: $student,
            type: 'library',
            title: $issue->status === 'overdue' ? 'Library Book Overdue' : 'Library Book Issued',
            message: "{$bookTitle} (Due: {$dueStr}) for {$student->full_name}.",
            pushTitle: 'Library Update',
            pushBody: 'Library book update available.',
            data: ['route' => '/library', 'book_issue_id' => $issue->id],
            eventKey: "book:{$issue->id}:{$issue->status}",
        );
    }
}
