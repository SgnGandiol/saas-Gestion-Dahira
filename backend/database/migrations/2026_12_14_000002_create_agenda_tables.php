<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda du dahira :
 * - agenda_entries : rendez-vous du bureau (réunion, kourel, conférence…), visibles par les membres ;
 * - religious_dates : date d'une fête confirmée / corrigée par le bureau pour une année hégirienne
 *   (sinon la date est estimée par calcul).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agenda_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->date('starts_on');
            $table->string('start_time', 5)->nullable();         // HH:MM
            $table->string('location', 200)->nullable();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['dahira_id', 'starts_on']);
        });

        Schema::create('religious_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            $table->string('feast', 30);
            $table->unsignedSmallInteger('hijri_year');
            $table->date('date');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['dahira_id', 'feast', 'hijri_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('religious_dates');
        Schema::dropIfExists('agenda_entries');
    }
};
