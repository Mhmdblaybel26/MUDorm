<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the office accepts an application it picks the day and time it will meet
 * the new resident at the dorm office. Both go into the welcome e-mail with the
 * sign-in details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('housing_applications', function (Blueprint $table) {
            $table->date('meeting_date')->nullable()->after('decision_note');
            $table->time('meeting_time')->nullable()->after('meeting_date');
        });
    }

    public function down(): void
    {
        Schema::table('housing_applications', function (Blueprint $table) {
            $table->dropColumn(['meeting_date', 'meeting_time']);
        });
    }
};
