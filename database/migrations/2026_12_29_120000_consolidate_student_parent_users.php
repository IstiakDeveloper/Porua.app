<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        DB::transaction(function (): void {
            $defaultPasswordHash = Hash::make('1234');

            // 1. Set default password '1234' (and sync username to admission_number if missing) for all existing student users
            if (Schema::hasTable('students')) {
                $students = DB::table('students')
                    ->whereNotNull('user_id')
                    ->select(['id', 'user_id', 'admission_number'])
                    ->get();

                foreach ($students as $student) {
                    $user = DB::table('users')->where('id', $student->user_id)->first();
                    if (! $user) {
                        continue;
                    }

                    $updates = [
                        'password' => $defaultPasswordHash,
                        'updated_at' => now(),
                    ];

                    $admission = trim((string) ($student->admission_number ?? ''));
                    if ($admission !== '' && empty($user->username)) {
                        $taken = DB::table('users')
                            ->where('username', $admission)
                            ->where('id', '!=', $user->id)
                            ->exists();

                        if (! $taken) {
                            $updates['username'] = $admission;
                        }
                    }

                    DB::table('users')->where('id', $user->id)->update($updates);
                }
            }

            // Also ensure any user with Student role has default password '1234'
            if (Schema::hasTable('roles') && Schema::hasTable('role_user')) {
                $studentRoleIds = DB::table('roles')
                    ->where('slug', 'student')
                    ->orWhere('name', 'Student')
                    ->pluck('id');

                if ($studentRoleIds->isNotEmpty()) {
                    $studentUserIds = DB::table('role_user')
                        ->whereIn('role_id', $studentRoleIds)
                        ->pluck('user_id')
                        ->unique();

                    if ($studentUserIds->isNotEmpty()) {
                        DB::table('users')
                            ->whereIn('id', $studentUserIds)
                            ->update([
                                'password' => $defaultPasswordHash,
                                'updated_at' => now(),
                            ]);
                    }
                }
            }

            // 2. Unlink all student_parents from user accounts
            if (Schema::hasTable('student_parents')) {
                DB::table('student_parents')
                    ->whereNotNull('user_id')
                    ->update(['user_id' => null]);
            }

            // 3. Remove Parent role assignments and delete Parent-only user accounts
            if (Schema::hasTable('roles') && Schema::hasTable('role_user')) {
                $parentRoleIds = DB::table('roles')
                    ->where('slug', 'parent')
                    ->orWhere('name', 'Parent')
                    ->pluck('id');

                if ($parentRoleIds->isNotEmpty()) {
                    $parentUserIds = DB::table('role_user')
                        ->whereIn('role_id', $parentRoleIds)
                        ->pluck('user_id')
                        ->unique();

                    DB::table('role_user')->whereIn('role_id', $parentRoleIds)->delete();

                    foreach ($parentUserIds as $userId) {
                        $hasOtherRoles = DB::table('role_user')->where('user_id', $userId)->exists();
                        if ($hasOtherRoles) {
                            continue;
                        }

                        $hasStudent = Schema::hasTable('students') && DB::table('students')->where('user_id', $userId)->exists();
                        $hasTeacher = Schema::hasTable('teachers') && DB::table('teachers')->where('user_id', $userId)->exists();
                        $hasStaff = Schema::hasTable('staff') && DB::table('staff')->where('user_id', $userId)->exists();

                        if ($hasStudent || $hasTeacher || $hasStaff) {
                            continue;
                        }

                        if (Schema::hasTable('personal_access_tokens')) {
                            DB::table('personal_access_tokens')
                                ->where('tokenable_type', 'App\\Models\\User')
                                ->where('tokenable_id', $userId)
                                ->delete();
                        }

                        DB::table('users')->where('id', $userId)->delete();
                    }
                }
            }
        });
    }

    public function down(): void
    {
        // One-way data consolidation migration.
    }
};
