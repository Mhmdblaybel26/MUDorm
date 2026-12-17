<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * students          the student profile of a user with the student role (1:1).
 *                   Name, e-mail and password live on users; the rest is here.
 * rooms             number (A-101), wing, floor, type, capacity, status
 * room_assignments  a student's stay in a room for one semester
 *
 * Rules enforced by the database:
 * - one profile per user and per university ID;
 * - one room number per room;
 * - at most one ACTIVE stay per student (unique generated column).
 * Capacity and closed rooms are enforced by App\Services\AllocationService inside a
 * transaction that locks the room row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->char('university_id', 8)->unique();
            $table->enum('gender', ['male', 'female']);
            $table->string('major', 20);
            $table->unsignedTinyInteger('year');
            $table->string('phone', 20)->nullable();
            // Weekly study-hours goal shown in the academic tracker.
            $table->unsignedTinyInteger('study_goal')->default(15);
            // Announcements published after this moment count as new in the portal.
            $table->timestamp('announcements_seen_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number', 10)->unique();
            $table->char('wing', 1)->index();
            $table->unsignedTinyInteger('floor');
            $table->enum('type', ['double', 'triple']);
            $table->unsignedTinyInteger('capacity');
            // available / full follow the residents; the office sets the closed states.
            $table->enum('status', ['available', 'full', 'maintenance', 'unavailable', 'uninhabitable'])->default('available')->index();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('room_assignments', function (Blueprint $table) {
            $table->id();
            // RESTRICT: MySQL does not allow CASCADE on a column a generated column is built
            // from (active_student_id below). Students are archived (soft deleted), never erased.
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            // A deleted room leaves its past stays in the history, shown as "No room".
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('status', ['active', 'ended'])->default('active');
            $table->unsignedSmallInteger('academic_year');
            $table->enum('semester', ['fall', 'spring', 'summer']);
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'room_id']);
            $table->index(['academic_year', 'semester']);
        });

        // NULL for ended stays (NULLs never collide), the student id for the active one.
        Schema::table('room_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('active_student_id')->nullable()->storedAs("if(`status` = 'active', `student_id`, null)");
            $table->unique('active_student_id', 'room_assignments_one_active_stay');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_assignments');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('students');
    }
};
