<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liens de connexion des membres (sans mot de passe).
 *
 * Un lien = un membre, usage unique. Il porte deux secrets équivalents :
 *  - token : dans l'URL /l/{token} (ouverture depuis WhatsApp/SMS) ;
 *  - code  : 6 chiffres, à saisir dans la PWA (cas iOS : la PWA installée
 *            ne partage pas le stockage de Safari).
 * Seules les empreintes SHA-256 sont stockées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_login_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('code_hash', 64)->index();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignId('used_device_id')->nullable(); // FK ajoutée avec member_devices
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_login_links');
    }
};
