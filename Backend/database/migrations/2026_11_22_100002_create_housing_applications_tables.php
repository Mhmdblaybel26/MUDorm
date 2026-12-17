<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * application_form_fields  the housing application form, one row per field; the
 *                          office edits it, the public homepage draws it.
 * housing_applications     what applicants sent. Standard answers have their own
 *                          columns; the office's own questions go to "extra" with a
 *                          copy of the question, so they stay readable later.
 *
 * An application is not an account: the office reviews it and, when it is accepted,
 * creates the student's account from it (student_id links the two).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_form_fields', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->enum('section', ['personal', 'family', 'contact', 'studies', 'housing', 'health', 'confirm']);
            $table->enum('type', ['text', 'textarea', 'number', 'date', 'email', 'tel', 'select', 'radio', 'checkbox']);
            $table->boolean('required')->default(false);
            // system: needed to create the account; can be reworded and moved, never deleted or made optional.
            $table->boolean('system')->default(false);
            // builtin: part of the standard form; its type and choices are fixed.
            $table->boolean('builtin')->default(false);
            $table->string('label_en', 200)->default('');
            $table->string('label_ar', 200)->default('');
            $table->string('hint_en', 255)->default('');
            $table->string('hint_ar', 255)->default('');
            $table->string('placeholder_en', 120)->default('');
            $table->string('placeholder_ar', 120)->default('');
            $table->json('options')->nullable();
            // The script the answer must be written in ("en" Latin letters, "ar" Arabic letters).
            $table->char('lang', 2)->nullable();
            $table->boolean('ltr')->default(false);
            $table->unsignedSmallInteger('position');
            $table->timestamps();
        });

        Schema::create('housing_applications', function (Blueprint $table) {
            $table->id();
            // APP-<year>-<number>, given right after the row is created.
            $table->string('ref', 20)->nullable()->unique();
            $table->enum('status', ['pending', 'accepted', 'rejected'])->default('pending')->index();
            $table->string('first_name_en', 60);
            $table->string('first_name_ar', 60);
            $table->string('father_name_en', 60)->nullable();
            $table->string('father_name_ar', 60)->nullable();
            $table->string('last_name_en', 60);
            $table->string('last_name_ar', 60);
            $table->string('full_name', 120);
            $table->string('full_name_ar', 120);
            $table->string('mother_name_en', 120)->nullable();
            $table->string('mother_name_ar', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('place_of_birth', 120)->nullable();
            $table->string('nationality', 30)->nullable();
            $table->enum('gender', ['male', 'female']);
            $table->string('guardian_name', 120)->nullable();
            $table->string('guardian_relation', 20)->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->char('university_id', 8)->index();
            $table->string('email')->index();
            $table->string('phone', 20);
            $table->string('governorate', 30)->nullable();
            $table->string('home_town', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('major', 20);
            $table->unsignedTinyInteger('year');
            $table->enum('room_type', ['double', 'triple']);
            $table->text('reason')->nullable();
            $table->string('blood_type', 10)->nullable();
            $table->text('medical_notes')->nullable();
            $table->unsignedSmallInteger('academic_year');
            $table->enum('semester', ['fall', 'spring', 'summer']);
            $table->json('extra')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['academic_year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('housing_applications');
        Schema::dropIfExists('application_form_fields');
    }
};
