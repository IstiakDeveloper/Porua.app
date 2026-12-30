<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (['Campus 1', 'Campus 2'] as $name) {
            DB::table('campuses')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('attendance_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->time('in_time');
            $table->time('late_time');
            $table->time('out_time')->nullable();
            $table->time('absent_after');
            $table->timestamps();
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->foreignId('attendance_shift_id')->nullable()->constrained('attendance_shifts')->nullOnDelete();
            // Students of this class are only marked absent automatically from this date.
            $table->date('attendance_start_date')->nullable();
        });

        Schema::table('device_settings', function (Blueprint $table) {
            $table->date('staff_attendance_start_date')->nullable();
            $table->string('adms_host')->nullable();
            $table->unsignedInteger('adms_port')->nullable();
        });

        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('name');
            $table->string('model')->nullable();
            $table->string('serial_number', 64)->unique();
            $table->string('status', 16)->default('pending'); // pending, active, inactive
            $table->decimal('timezone_offset', 3, 1)->default(6);
            $table->date('accept_from')->nullable();
            $table->boolean('user_sync_enabled')->default(true);
            $table->boolean('log_clean_enabled')->default(false);
            $table->unsignedSmallInteger('log_clean_days')->default(15);
            $table->string('last_ip', 45)->nullable();
            $table->string('firmware')->nullable();
            $table->unsignedInteger('user_count')->nullable();
            $table->unsignedInteger('log_count')->nullable();
            $table->timestamp('log_count_at')->nullable();
            $table->string('attlog_stamp', 40)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('online_since')->nullable();
            $table->timestamp('last_punch_at')->nullable();
            $table->timestamp('users_read_at')->nullable();
            $table->timestamp('last_reconciled_at')->nullable();
            $table->unsignedInteger('removal_hold')->default(0);
            $table->timestamp('removal_approved_until')->nullable();
            $table->timestamp('last_cleaned_at')->nullable();
            $table->string('clean_note')->nullable();
            $table->timestamps();
        });

        // One permanent number per person. Rows stay after a person leaves, so a number is never reused.
        Schema::create('attendance_pins', function (Blueprint $table) {
            $table->id();
            $table->string('pin', 24);
            $table->string('pin_key', 24)->unique(); // pin without leading zeros
            $table->string('person_type', 16);
            $table->unsignedBigInteger('person_id');
            $table->timestamps();
            $table->unique(['person_type', 'person_id']);
        });

        Schema::create('attendance_device_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->string('pin', 24);
            $table->string('pin_key', 24);
            $table->string('name')->nullable();
            $table->boolean('has_finger')->default(false);
            $table->boolean('has_face')->default(false);
            $table->boolean('has_card')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['attendance_device_id', 'pin_key']);
        });

        Schema::create('attendance_device_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24); // add_user, delete_user, read_users, read_logs, info, clear_logs
            $table->string('pin', 24)->nullable();
            $table->text('body');
            $table->string('status', 16)->default('pending'); // pending, sent, done, failed, cancelled
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('return_code', 16)->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('acked_at')->nullable();
            $table->timestamps();
            $table->index(['attendance_device_id', 'status']);
            $table->index(['attendance_device_id', 'kind', 'pin']);
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->restrictOnDelete();
            $table->string('pin', 24);
            $table->string('pin_key', 24);
            $table->dateTime('punched_at');
            $table->string('punch_state', 8)->nullable();
            $table->string('verify_type', 8)->nullable();
            $table->string('person_type', 16)->nullable();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('status', 16)->default('pending'); // pending, processed, unmatched, ignored, failed
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['attendance_device_id', 'pin', 'punched_at'], 'attendance_punches_unique');
            $table->index(['person_type', 'person_id', 'punched_at'], 'attendance_punches_person');
            $table->index(['status', 'pin_key']);
            $table->index('punched_at');
        });
    }

    public function down(): void
    {
        foreach (['attendance_punches', 'attendance_device_commands', 'attendance_device_users', 'attendance_pins', 'attendance_devices'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('device_settings', fn (Blueprint $table) => $table->dropColumn(['staff_attendance_start_date', 'adms_host', 'adms_port']));
        Schema::table('classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_shift_id');
            $table->dropColumn('attendance_start_date');
        });
        Schema::dropIfExists('attendance_shifts');
        Schema::dropIfExists('campuses');
    }
};
