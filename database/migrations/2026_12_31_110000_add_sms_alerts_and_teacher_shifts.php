<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Any machine counts for everyone, so machines are not grouped by campus.
        Schema::table('attendance_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campus_id');
            $table->string('allowed_ips', 500)->nullable();
        });
        Schema::dropIfExists('campuses');

        Schema::table('teachers', function (Blueprint $table) {
            $table->foreignId('attendance_shift_id')->nullable()->constrained('attendance_shifts')->nullOnDelete();
            // Days before this keep the status they were saved with.
            $table->date('attendance_shift_from')->nullable();
        });

        Schema::create('sms_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('gateway_url', 500)->nullable();
            $table->string('method', 8)->default('post'); // get, post
            $table->string('body_type', 8)->default('form'); // form, json
            $table->json('params')->nullable();
            $table->json('headers')->nullable();
            $table->string('success_text')->nullable();
            $table->text('api_key')->nullable(); // encrypted
            $table->string('sender_id')->nullable();
            $table->string('school_label', 60)->nullable();
            $table->unsignedInteger('daily_limit')->default(500);
            $table->time('send_from')->default('08:00:00');
            $table->time('send_until')->default('20:00:00');
            $table->boolean('on_absent')->default(true);
            $table->boolean('on_late')->default(false);
            $table->boolean('on_in')->default(false);
            $table->boolean('on_out')->default(false);
            $table->json('templates')->nullable();
            $table->string('alert_phones')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 120)->unique(); // one SMS per event
            $table->string('type', 16); // absent, late, in, out, fee, alert, test
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->date('event_date');
            $table->string('phone', 20);
            $table->text('body');
            $table->string('status', 16)->default('pending'); // pending, sending, sent, failed, cancelled
            $table->string('note')->nullable();
            $table->text('gateway_response')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
            $table->index('attempted_at');
        });

        Schema::create('attendance_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24); // offline, clean, clock, new_ip, blocked_ip, sms_limit
            $table->foreignId('attendance_device_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('message', 500);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'kind']);
        });

        // Hidden, not deleted. Clear this setting to show the old records again.
        if (DB::table('student_attendance')->where('date', '<', '2027-01-01')->exists()) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'student_attendance_hidden_before'],
                ['value' => '2027-01-01', 'type' => 'string', 'group' => 'attendance', 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'student_attendance_hidden_before')->delete();
        Schema::dropIfExists('attendance_alerts');
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('sms_settings');
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_shift_id');
            $table->dropColumn('attendance_shift_from');
        });
        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('attendance_devices', function (Blueprint $table) {
            $table->dropColumn('allowed_ips');
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
        });
    }
};
