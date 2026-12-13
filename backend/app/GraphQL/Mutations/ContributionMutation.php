<?php

namespace App\GraphQL\Mutations;

use App\Models\Contribution;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement d'une cotisation.
 *
 * Cotisation hebdomadaire (Ziar annuel : type « cotisation », sans événement,
 * rattachée à une semaine via `period`) : si le membre a déjà une ligne
 * « en attente » pour cette semaine (tour clôturé sans paiement = différé),
 * c'est cette ligne qui est réglée — pas de nouvelle ligne. Sinon l'arriéré
 * restait « en attente » et réapparaissait au tour suivant (double paiement).
 */
final class ContributionMutation
{
    public function record(null $root, array $args): Contribution
    {
        // TenantScope : le membre doit être visible dans le dahira courant…
        $member = Member::findOrFail($args['member_id']);
        // …et appartenir au dahira indiqué (déjà vérifié = dahira du compte par MutationAccessDirective).
        if ((int) $member->dahira_id !== (int) $args['dahira_id']) {
            throw ValidationException::withMessages(['member_id' => 'Ce membre n\'appartient pas à ce dahira.']);
        }

        $settlesWeek = $args['type'] === 'cotisation'
            && empty($args['event_id'])
            && ! empty($args['period'])
            && in_array($args['status'], ['paid', 'partial'], true);

        if (! $settlesWeek) {
            return Contribution::create($args);
        }

        return DB::transaction(function () use ($args, $member) {
            $pending = Contribution::where('dahira_id', $member->dahira_id)
                ->where('member_id', $member->id)
                ->where('type', 'cotisation')
                ->whereNull('event_id')
                ->where('period', $args['period'])
                ->where('status', 'pending')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $pending) {
                return Contribution::create($args);
            }

            $pending->update([
                'amount'  => $args['amount'],
                'paid_at' => $args['paid_at'],
                'status'  => $args['status'],
                'notes'   => $args['notes'] ?? $pending->notes,
            ]);

            return $pending;
        });
    }
}
