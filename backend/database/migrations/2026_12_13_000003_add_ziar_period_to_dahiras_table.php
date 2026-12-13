<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Période du Ziar annuel : les cotisations hebdomadaires courent de
 * ziar_start_date jusqu'au Ziar prévu (ziar_date).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dahiras', function (Blueprint $table) {
            $table->date('ziar_start_date')->nullable()->after('tour_day');
            $table->date('ziar_date')->nullable()->after('ziar_start_date');
        });
    }

    public function down(): void
    {
        Schema::table('dahiras', function (Blueprint $table) {
            $table->dropColumn(['ziar_start_date', 'ziar_date']);
        });
    }
};
