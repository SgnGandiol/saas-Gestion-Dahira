<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Qui a déconnecté l'appareil : admin (bureau), member (le membre lui-même), idle (inutilisé 90 jours). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_devices', function (Blueprint $table) {
            $table->string('revoked_reason', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('member_devices', function (Blueprint $table) {
            $table->dropColumn('revoked_reason');
        });
    }
};
