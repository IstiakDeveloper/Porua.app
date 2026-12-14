<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('students')) {
            return;
        }

        $academicYearMap = [];
        if (Schema::hasTable('academic_years')) {
            foreach (DB::table('academic_years')->get(['id', 'start_date', 'name']) as $ay) {
                $academicYearMap[$ay->id] = $ay;
            }
        }

        $students = DB::table('students')
            ->orderByRaw('COALESCE(admission_date, created_at) ASC')
            ->orderBy('id')
            ->get(['id', 'user_id', 'academic_year_id', 'admission_date', 'admission_number', 'created_at']);

        // Track all already-valid 6-digit plain numbers so we never collide with them.
        $usedNumbers = [];
        $maxSeqByYear = [];

        foreach ($students as $student) {
            $adm = trim((string) ($student->admission_number ?? ''));
            if (preg_match('/^\d{6}$/', $adm)) {
                $usedNumbers[$adm] = true;
                $yy = substr($adm, 0, 2);
                $seq = (int) substr($adm, 2, 4);
                if ($seq > ($maxSeqByYear[$yy] ?? 0)) {
                    $maxSeqByYear[$yy] = $seq;
                }
            }
        }

        foreach ($students as $student) {
            $oldAdm = trim((string) ($student->admission_number ?? ''));

            // Skip students that already have a 6-digit plain numeric admission_number
            if (preg_match('/^\d{6}$/', $oldAdm)) {
                continue;
            }

            $yy = $this->resolveTwoDigitYear($student, $academicYearMap);
            $seq = ($maxSeqByYear[$yy] ?? 0) + 1;
            $newAdm = $yy.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            while (isset($usedNumbers[$newAdm])) {
                $seq++;
                $newAdm = $yy.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            }

            $maxSeqByYear[$yy] = $seq;
            $usedNumbers[$newAdm] = true;

            DB::table('students')
                ->where('id', $student->id)
                ->update(['admission_number' => $newAdm]);

            // Keep student login username in sync if it was auto-set to the old admission_number
            if ($student->user_id && $oldAdm !== '') {
                $user = DB::table('users')->where('id', $student->user_id)->first(['id', 'username']);
                if ($user && $user->username === $oldAdm) {
                    $usernameTaken = DB::table('users')
                        ->where('username', $newAdm)
                        ->where('id', '!=', $user->id)
                        ->exists();

                    if (! $usernameTaken) {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['username' => $newAdm]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: do not revert normalized admission numbers to avoid breaking logins/devices.
    }

    private function resolveTwoDigitYear(object $student, array $academicYearMap): string
    {
        $year = null;

        if (! empty($student->admission_date)) {
            $ts = strtotime((string) $student->admission_date);
            if ($ts !== false) {
                $year = (int) date('Y', $ts);
            }
        }

        if ((! $year || $year < 2000) && ! empty($student->academic_year_id) && isset($academicYearMap[$student->academic_year_id])) {
            $ay = $academicYearMap[$student->academic_year_id];
            if (! empty($ay->start_date)) {
                $ts = strtotime((string) $ay->start_date);
                if ($ts !== false) {
                    $year = (int) date('Y', $ts);
                }
            } elseif (! empty($ay->name) && preg_match('/\b(20\d{2})\b/', (string) $ay->name, $m)) {
                $year = (int) $m[1];
            }
        }

        if ((! $year || $year < 2000) && ! empty($student->created_at)) {
            $ts = strtotime((string) $student->created_at);
            if ($ts !== false) {
                $year = (int) date('Y', $ts);
            }
        }

        if (! $year || $year < 2000) {
            $year = (int) date('Y');
        }

        return substr((string) $year, -2);
    }
};
