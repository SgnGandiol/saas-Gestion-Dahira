<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profils de membres rattachés à un appareil.
 *
 * Un appareil (téléphone familial) est identifié par un secret aléatoire
 * stocké dans le cookie HttpOnly `sgd_device` ; on n'en garde que l'empreinte.
 * Une ligne = un membre sur un appareil → le sélecteur de profils liste
 * toutes les lignes actives partageant le même device_hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->char('device_hash', 64)->index();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['device_hash', 'member_id']);
        });

        Schema::table('member_login_links', function (Blueprint $table) {
            $table->foreign('used_device_id')->references('id')->on('member_devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('member_login_links', function (Blueprint $table) {
            $table->dropForeign(['used_device_id']);
        });

        Schema::dropIfExists('member_devices');
    }
};
