<?php

use App\Models\Member;
use Illuminate\Database\Migrations\Migration;

/**
 * Comptes du bureau déjà rattachés à une fiche : reçoivent le téléphone de la fiche
 * comme identifiant de connexion (s'il est valide et libre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Member::withoutGlobalScopes()->whereNotNull('user_id')->whereNotNull('phone')
            ->get()->each(fn (Member $m) => $m->syncAccountPhone());
    }

    public function down(): void
    {
        // Les téléphones restent : retirer l'identifiant bloquerait la connexion par téléphone.
    }
};
