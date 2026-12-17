<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * What students send and the office decides, plus the records the office keeps:
 *
 * technicians                 the people maintenance requests are assigned to
 * maintenance_requests        a student's complaint about the room (+ photo)
 * maintenance_request_notes   the request's history (free text, or a system event)
 * leave_requests              temporary permission (out of hours / nights away)
 *                             or final departure from the dormitory
 * room_swap_requests          two residents ask to exchange rooms
 * medical_profiles            blood type, allergies, emergency contact (one per student)
 * health_requests             a student asks to see the on-site doctor
 * emergency_cases             illness, injury and other cases needing the office's
 *                             attention; never visible to students
 *
 * Reference codes (CMP-0001, LV-0001 ...) are given right after the row is created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technicians', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('name_ar', 80)->nullable();
            $table->enum('specialty', ['plumbing', 'electricity', 'general', 'network']);
            $table->string('phone', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->nullable()->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->enum('category', ['plumbing', 'electricity', 'noise', 'other']);
            $table->text('description');
            $table->string('image_path')->nullable();
            $table->enum('status', ['pending', 'in_progress', 'resolved'])->default('pending')->index();
            $table->foreignId('technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('maintenance_request_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->enum('author', ['admin', 'student'])->default('admin');
            $table->text('text')->nullable();
            // A system event is stored as a translation key and its parameters.
            $table->string('key', 60)->nullable();
            $table->json('params')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->nullable()->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('type', ['temporary', 'final'])->default('temporary')->index();
            $table->date('departure_date');
            $table->time('departure_time')->nullable();
            // Empty for a final departure.
            $table->date('return_date')->nullable();
            $table->time('return_time')->nullable();
            $table->string('destination', 60)->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->text('note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('room_swap_requests', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->nullable()->unique();
            $table->foreignId('requester_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('students')->cascadeOnDelete();
            // The rooms when the request was sent; the swap is refused if either student moved since.
            $table->foreignId('requester_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('target_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->text('note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('medical_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();
            $table->string('blood_type', 10)->default('');
            $table->string('allergies', 255)->default('');
            $table->string('conditions', 255)->default('');
            $table->string('medications', 255)->default('');
            $table->string('emergency_name', 120)->default('');
            $table->string('emergency_relation', 20)->default('father');
            $table->string('emergency_phone', 20)->default('');
            $table->timestamps();
        });

        Schema::create('health_requests', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->nullable()->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('urgency', ['normal', 'urgent'])->default('normal');
            $table->text('symptoms');
            $table->enum('status', ['pending', 'scheduled', 'done', 'cancelled'])->default('pending')->index();
            $table->dateTime('appointment_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('emergency_cases', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->nullable()->unique();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('health_request_id')->nullable()->constrained('health_requests')->nullOnDelete();
            $table->enum('category', ['illness', 'injury', 'mental_health', 'family', 'security', 'fire', 'other']);
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium')->index();
            $table->string('title', 160);
            $table->text('description');
            $table->text('action_taken')->nullable();
            $table->enum('status', ['open', 'monitoring', 'resolved'])->default('open')->index();
            $table->dateTime('occurred_at');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_cases');
        Schema::dropIfExists('health_requests');
        Schema::dropIfExists('medical_profiles');
        Schema::dropIfExists('room_swap_requests');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('maintenance_request_notes');
        Schema::dropIfExists('maintenance_requests');
        Schema::dropIfExists('technicians');
    }
};
