<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculums', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUlid('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['institution_id', 'course_id']);
        });

        Schema::create('curriculum_parts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUlid('curriculum_id')->constrained('curriculums')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['curriculum_id', 'sort_order']);
        });

        Schema::create('curriculum_progress_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUlid('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignUlid('class_group_id')->nullable()->constrained('class_groups')->nullOnDelete();
            $table->foreignUlid('curriculum_id')->nullable()->constrained('curriculums')->nullOnDelete();
            $table->foreignUlid('curriculum_part_id')->nullable()->constrained('curriculum_parts')->nullOnDelete();
            $table->foreignUlid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUlid('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('date');
            $table->string('status', 20)->default('in_progress'); // not_started|in_progress|completed|needs_review
            $table->text('custom_comment')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'date']);
            $table->index(['institution_id', 'class_group_id', 'date']);
            $table->index(['curriculum_id', 'curriculum_part_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_progress_logs');
        Schema::dropIfExists('curriculum_parts');
        Schema::dropIfExists('curriculums');
    }
};
