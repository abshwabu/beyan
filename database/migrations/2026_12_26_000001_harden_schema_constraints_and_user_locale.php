<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Drop legacy daily unique index on attendance_records so students can attend >1 session per day
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropUnique('attendance_records_institution_id_student_id_date_unique');
        });

        // 2. Add personal locale column to users for persistent language preference across sessions
        if (! Schema::hasColumn('users', 'locale')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('locale', 10)->nullable()->after('phone');
            });
        }

        // 3. Protect historical financial and academic records when staff/teachers are deleted
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['recorded_by']);
            $table->foreignUlid('recorded_by')->nullable()->change();
            $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['institution_id', 'payment_number'], 'payments_institution_number_unique');
        });

        Schema::table('hifz_entries', function (Blueprint $table) {
            $table->dropForeign(['teacher_id']);
            $table->foreignUlid('teacher_id')->nullable()->change();
            $table->foreign('teacher_id')->references('id')->on('teachers')->nullOnDelete();
        });

        // Re-apply check constraints dropped during SQLite table rebuild
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE hifz_entries ADD CONSTRAINT chk_hifz_start_ayah_positive CHECK (start_ayah >= 1)');
            DB::statement('ALTER TABLE hifz_entries ADD CONSTRAINT chk_hifz_ayah_range CHECK (start_ayah <= end_ayah)');
        }

        Schema::table('qaida_entries', function (Blueprint $table) {
            $table->dropForeign(['teacher_id']);
            $table->foreignUlid('teacher_id')->nullable()->change();
            $table->foreign('teacher_id')->references('id')->on('teachers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->unique(['institution_id', 'student_id', 'date'], 'attendance_records_institution_id_student_id_date_unique');
        });

        if (Schema::hasColumn('users', 'locale')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('locale');
            });
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_institution_number_unique');
        });
    }
};
