<?php

namespace App\Console\Commands;

use App\Models\MemberDevice;
use Illuminate\Console\Command;

/**
 * Déconnecte les appareils membres inutilisés depuis MemberDevice::IDLE_DAYS jours
 * (téléphone changé, perdu, vendu…). L'authentification les refuse déjà ; cette tâche
 * les marque comme déconnectés pour l'affichage et les compteurs.
 */
class RevokeIdleMemberDevices extends Command
{
    protected $signature = 'members:revoke-idle-devices';

    protected $description = 'Déconnecte les appareils membres inutilisés depuis 90 jours';

    public function handle(): int
    {
        $count = MemberDevice::withoutGlobalScopes()
            ->whereNull('revoked_at')
            ->where('last_used_at', '<', now()->subDays(MemberDevice::IDLE_DAYS))
            ->update(['revoked_at' => now(), 'revoked_reason' => 'idle']);

        $this->info("$count appareil(s) déconnecté(s).");

        return self::SUCCESS;
    }
}
