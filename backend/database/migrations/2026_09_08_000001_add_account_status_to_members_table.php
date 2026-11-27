<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            // pending (créé manuellement, aucun compte) | invited (lien envoyé) | active (compte lié)
            $table->string('account_status')->default('pending')->after('is_active');
        });

        // Rétro-compatibilité : les membres déjà liés à un compte sont "active"
        DB::table('members')->whereNotNull('user_id')->update(['account_status' => 'active']);
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('account_status');
        });
    }
};
