<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Models\Result;
use App\Models\SchoolClass;
use Illuminate\Console\Command;

class UnpublishExamResults extends Command
{
    protected $signature = 'exams:unpublish-results
        {--exam= : Exam ID to unpublish results for}
        {--class= : Optional Class ID to limit unpublishing to a specific class}
        {--all : Unpublish all published results across all exams}
        {--force : Skip confirmation prompt}';

    protected $description = 'Unpublish published exam results (revert to draft and unlock marks if no results remain published)';

    public function handle(): int
    {
        $examOption = $this->option('exam');
        $classOption = $this->option('class');
        $all = (bool) $this->option('all');
        $force = (bool) $this->option('force');

        if ($all && $examOption !== null) {
            $this->error('Cannot combine --all and --exam.');

            return self::FAILURE;
        }

        if ($classOption !== null && ! SchoolClass::whereKey($classOption)->exists()) {
            $this->error("Class ID {$classOption} not found.");

            return self::FAILURE;
        }

        if ($all) {
            return $this->unpublishAll($classOption, $force);
        }

        $exam = $this->resolveExam($examOption);
        if ($exam === null) {
            return $examOption !== null || ! $this->input->isInteractive()
                ? self::FAILURE
                : self::SUCCESS;
        }

        return $this->unpublishForExam($exam, $classOption, $force);
    }

    private function resolveExam(mixed $examOption): ?Exam
    {
        if ($examOption !== null) {
            $exam = Exam::find($examOption);
            if (! $exam) {
                $this->error("Exam ID {$examOption} not found.");
            }

            return $exam;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Please provide --exam=<id> or --all.');

            return null;
        }

        $exams = Exam::query()
            ->where(function ($query) {
                $query->whereHas('results', fn ($q) => $q->where('is_published', true))
                    ->orWhere('is_published', true);
            })
            ->orderByDesc('id')
            ->get();

        if ($exams->isEmpty()) {
            $this->info('No published exam results found.');

            return null;
        }

        $choices = $exams->mapWithKeys(fn (Exam $exam) => [
            (string) $exam->id => "[{$exam->id}] {$exam->name}",
        ])->all();

        $selected = $this->choice('Select an exam to unpublish results for', $choices);
        $selectedId = array_search($selected, $choices, true);

        return $exams->firstWhere('id', (int) $selectedId);
    }

    private function unpublishForExam(Exam $exam, mixed $classId, bool $force): int
    {
        $query = Result::query()
            ->where('exam_id', $exam->id)
            ->where('is_published', true)
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId));

        $publishedCount = $query->count();

        if ($publishedCount === 0 && ! $exam->is_published && ! $exam->marks_locked) {
            $this->info("No published results found for {$exam->name}.");

            return self::SUCCESS;
        }

        $scopeLabel = $classId !== null ? "exam \"{$exam->name}\" (class ID {$classId})" : "exam \"{$exam->name}\"";

        if (! $force && ! $this->confirm("Unpublish {$publishedCount} result(s) for {$scopeLabel}?")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $unpublished = $query->update(['is_published' => false]);
        $this->syncExamPublishState($exam->id);

        $this->info("Done. Unpublished {$unpublished} result(s) for {$exam->name}.");

        return self::SUCCESS;
    }

    private function unpublishAll(mixed $classId, bool $force): int
    {
        $query = Result::query()
            ->where('is_published', true)
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId));

        $publishedCount = $query->count();

        $affectedExamIds = Result::query()
            ->where('is_published', true)
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId))
            ->distinct()
            ->pluck('exam_id')
            ->merge(
                $classId === null
                    ? Exam::query()->where('is_published', true)->pluck('id')
                    : collect()
            )
            ->unique()
            ->values();

        if ($publishedCount === 0 && $affectedExamIds->isEmpty()) {
            $this->info('No published exam results found.');

            return self::SUCCESS;
        }

        $scopeLabel = $classId !== null ? "class ID {$classId} across all exams" : 'all exams';

        if (! $force && ! $this->confirm("Unpublish {$publishedCount} result(s) for {$scopeLabel}?")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $unpublished = $query->update(['is_published' => false]);

        foreach ($affectedExamIds as $examId) {
            $this->syncExamPublishState((int) $examId);
        }

        $this->info("Done. Unpublished {$unpublished} result(s) across {$affectedExamIds->count()} exam(s).");

        return self::SUCCESS;
    }

    private function syncExamPublishState(int $examId): void
    {
        $stillPublished = Result::query()
            ->where('exam_id', $examId)
            ->where('is_published', true)
            ->exists();

        if (! $stillPublished) {
            Exam::where('id', $examId)->update([
                'marks_locked' => false,
                'is_published' => false,
                'published_at' => null,
            ]);
        }
    }
}
