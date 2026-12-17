<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Content the office publishes and the meal system.
 *
 * announcements, dorm_rules, room_ratings
 * meal_menus               one dish per menu type (main, vegetarian, light), per meal, per day
 * meal_reservations        a student's breakfast, lunch or dinner on one day.
 *                          UNIQUE (student, date, meal): a student can never hold two
 *                          reservations of the same meal on the same date.
 * meal_reservation_items   the dishes of that reservation (one or two portions in all,
 *                          checked by App\Services\MealService). A cancelled item keeps
 *                          its last number of portions for the history.
 *
 * Text the office types once is kept as *_en / *_ar pairs; the side left empty is
 * translated in the reader's browser.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 160)->default('');
            $table->string('title_ar', 160)->default('');
            $table->text('body_en')->nullable();
            $table->text('body_ar')->nullable();
            $table->date('date');
            $table->boolean('pinned')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dorm_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('position');
            $table->string('title_en', 120)->default('');
            $table->string('title_ar', 120)->default('');
            $table->text('body_en')->nullable();
            $table->text('body_ar')->nullable();
            $table->timestamps();
        });

        // One rating per room per month; scores are whole numbers from 1 to 10.
        Schema::create('room_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7);
            $table->unsignedTinyInteger('cleanliness');
            $table->unsignedTinyInteger('discipline');
            $table->text('comment')->nullable();
            $table->string('rated_by', 120);
            $table->timestamps();
            $table->unique(['room_id', 'period']);
        });

        Schema::create('meal_menus', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->enum('meal', ['breakfast', 'lunch', 'dinner']);
            $table->enum('type', ['main', 'vegetarian', 'light']);
            $table->string('name_en', 120)->default('');
            $table->string('name_ar', 120)->default('');
            $table->timestamps();
            $table->unique(['date', 'meal', 'type']);
        });

        Schema::create('meal_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('date');
            $table->enum('meal', ['breakfast', 'lunch', 'dinner']);
            $table->enum('status', ['reserved', 'cancelled'])->default('reserved');
            $table->timestamps();
            $table->unique(['student_id', 'date', 'meal'], 'meal_reservations_one_per_meal');
            $table->index(['date', 'status']);
        });

        Schema::create('meal_reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meal_reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_id')->nullable()->constrained('meal_menus')->nullOnDelete();
            $table->unsignedTinyInteger('portions');
            $table->enum('status', ['reserved', 'cancelled'])->default('reserved');
            $table->timestamps();
            $table->unique(['meal_reservation_id', 'menu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_reservation_items');
        Schema::dropIfExists('meal_reservations');
        Schema::dropIfExists('meal_menus');
        Schema::dropIfExists('room_ratings');
        Schema::dropIfExists('dorm_rules');
        Schema::dropIfExists('announcements');
    }
};
