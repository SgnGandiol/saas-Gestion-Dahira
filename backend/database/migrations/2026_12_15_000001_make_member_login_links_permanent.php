<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liens de connexion permanents (un par membre, réutilisables sur tous ses appareils) :
 * lien et code conservés chiffrés pour que le bureau puisse les réafficher.
 * kind = link (lien du bureau) | transfer (code 15 min, usage unique, depuis l'espace membre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_login_links', function (Blueprint $table) {
            $table->string('kind', 10)->default('link');
            $table->text('token_encrypted')->nullable();
            $table->text('code_encrypted')->nullable();
            $table->unsignedInteger('uses_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
        });

        Schema::table('member_login_links', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('member_login_links', function (Blueprint $table) {
            $table->dropColumn(['kind', 'token_encrypted', 'code_encrypted', 'uses_count', 'last_used_at']);
        });
    }
};
