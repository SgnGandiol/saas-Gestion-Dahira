<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dahiras', function (Blueprint $table) {
            $table->time('default_tour_time')->nullable()->default('16:00:00')->after('tour_day');
            $table->boolean('reminders_24h_enabled')->default(true)->after('default_tour_time');
            $table->boolean('reminders_2h_enabled')->default(true)->after('reminders_24h_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('dahiras', function (Blueprint $table) {
            $table->dropColumn(['default_tour_time', 'reminders_24h_enabled', 'reminders_2h_enabled']);
        });
    }
};
