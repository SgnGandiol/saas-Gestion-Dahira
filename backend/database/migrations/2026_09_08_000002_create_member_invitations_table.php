<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            // null = lien général de la dahira (crée un nouveau membre) — sinon lien individuel (active un membre existant)
            $table->foreignId('member_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('token', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable(); // null = illimité (lien général uniquement)
            $table->unsignedInteger('uses_count')->default(0);
            $table->timestamp('used_at')->nullable(); // pertinent seulement pour les liens individuels

            $table->timestamps();

            $table->index(['dahira_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_invitations');
    }
};
