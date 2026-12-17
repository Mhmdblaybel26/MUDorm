<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * notifications     Laravel database notifications (in-app bell of each user)
 * activity_logs     the administrative audit trail and the office's activity feed
 * email_logs        every e-mail the system tried to send, and whether it went out
 * settings          values the office changes (meal deadline, clinic details)
 * issued_passwords  digests of every temporary password handed out, so none repeats
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_id', 'read_at']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 40)->index();
            $table->json('params')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('to');
            $table->string('type', 40);
            $table->string('subject', 200);
            // sent: handed to the mail server; logged: written to the log (MAIL_MAILER=log); failed.
            $table->enum('status', ['sent', 'logged', 'failed']);
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('issued_passwords', function (Blueprint $table) {
            $table->id();
            $table->char('digest', 64)->unique();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_passwords');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('notifications');
    }
};
