<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profil complété par le membre lui-même (espace membre) :
 * journal des modifications (avant / après) et date de la dernière photo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_profile_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('field', 30);
            $table->text('before')->nullable();
            $table->text('after')->nullable();
            $table->foreignId('actor_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['dahira_id', 'created_at']);
            $table->index(['member_id', 'created_at']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('photo_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_profile_changes');
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('photo_updated_at');
        });
    }
};
