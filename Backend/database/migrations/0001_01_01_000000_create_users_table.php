<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * roles     the two roles of the system: admin (the dorm office) and student
 * users     every person who can sign in. The username is the administrator's
 *           chosen name, or a student's university ID.
 *
 * Student accounts are only created by the administrator; there is no sign-up.
 * The first administrator is created by `php artisan mudorm:create-admin` and must
 * complete the first-login setup (setup_completed_at) before the console opens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 20)->unique();
            $table->string('name', 60);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('username', 60)->unique();
            $table->string('name', 120);
            $table->string('name_ar', 120)->nullable();
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            // A temporary password from the office: must be replaced at the next sign-in.
            $table->boolean('must_change_password')->default(false);
            // Encrypted copy of the temporary password, shown to the office until the
            // student chooses their own. Cleared as soon as the password is changed.
            $table->text('temp_password')->nullable();
            // Administrator first-login setup (full name, personal username, new password).
            $table->timestamp('setup_completed_at')->nullable();
            $table->enum('status', ['active', 'disabled'])->default('active')->index();
            $table->string('status_note', 255)->nullable();
            $table->string('avatar_path')->nullable();
            // The administrator's bell: activity after this moment counts as unread.
            $table->timestamp('notifications_seen_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('roles');
    }
};
