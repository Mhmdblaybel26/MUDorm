<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The student's academic tracker. Students keep their own records; the office
 * reads them to follow residents' progress.
 *
 * academic_courses  this term's courses (academic progress: active or completed)
 * study_sessions    hours studied on a day, for a course or general study (course_id null)
 * achievements      certificates, awards, volunteering, competitions, skills
 * exam_schedules    upcoming exams; a reminder notification goes out before each one
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('code', 12);
            $table->string('title', 120);
            $table->unsignedTinyInteger('credits');
            $table->enum('status', ['active', 'completed'])->default('active');
            $table->timestamps();
            $table->unique(['student_id', 'code']);
        });

        Schema::create('study_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('academic_courses')->nullOnDelete();
            $table->date('date');
            $table->decimal('hours', 3, 1);
            $table->string('note', 120)->nullable();
            $table->timestamps();
            $table->index(['student_id', 'date']);
        });

        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('title', 120);
            $table->enum('category', ['award', 'certificate', 'competition', 'volunteering', 'skill']);
            $table->date('date');
            $table->timestamps();
        });

        Schema::create('exam_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('academic_courses')->nullOnDelete();
            $table->string('title', 120);
            $table->date('exam_date');
            $table->time('start_time')->nullable();
            $table->string('location', 120)->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();
            $table->index(['exam_date', 'reminder_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_schedules');
        Schema::dropIfExists('achievements');
        Schema::dropIfExists('study_sessions');
        Schema::dropIfExists('academic_courses');
    }
};
