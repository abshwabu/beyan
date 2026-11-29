<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qaida_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUlid('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('lesson_number'); // 1..18
            $table->string('entry_type', 20)->default('new_lesson'); // new_lesson|revision|test
            $table->string('line_or_page', 120)->nullable();
            $table->boolean('lesson_completed')->default(false);
            $table->string('quality_rating', 20)->default('good'); // excellent|very_good|good|needs_practice
            $table->unsignedSmallInteger('mistakes_count')->default(0);
            $table->text('teacher_comment')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'date']);
            $table->index(['institution_id', 'lesson_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qaida_entries');
    }
};
