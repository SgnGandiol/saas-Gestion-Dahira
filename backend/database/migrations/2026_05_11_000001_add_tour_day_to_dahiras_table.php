<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dahiras', function (Blueprint $table) {
            // 0=dimanche, 1=lundi, 2=mardi, 3=mercredi, 4=jeudi, 5=vendredi, 6=samedi
            $table->tinyInteger('tour_day')->nullable()->default(null)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('dahiras', function (Blueprint $table) {
            $table->dropColumn('tour_day');
        });
    }
};
