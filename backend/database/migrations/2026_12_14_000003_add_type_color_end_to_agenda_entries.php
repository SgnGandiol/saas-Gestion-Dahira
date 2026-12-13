<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rendez-vous de l'agenda : type (réunion, kourel…), couleur, et date de fin pour les rendez-vous sur plusieurs jours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agenda_entries', function (Blueprint $table) {
            $table->string('entry_type', 20)->default('autre');
            $table->string('color', 9)->nullable();
            $table->date('ends_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agenda_entries', function (Blueprint $table) {
            $table->dropColumn(['entry_type', 'color', 'ends_on']);
        });
    }
};
