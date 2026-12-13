<?php

namespace App\Observers;

use App\Models\Contribution;
use App\Models\ContributionAudit;
use App\Support\Actor;

/**
 * Traçabilité de tous les paiements, quel que soit le chemin d'écriture :
 * auteur de la saisie + journal (création, correction, annulation).
 */
class ContributionObserver
{
    /** Champs suivis dans le journal. */
    private const TRACKED = ['member_id', 'event_id', 'type', 'amount', 'paid_at', 'period', 'status', 'notes'];

    public function creating(Contribution $c): void
    {
        if ($c->recorded_by_user_id === null && $c->recorded_by_member_id === null && $c->status !== 'pending') {
            $this->stampAuthor($c);
        }
    }

    public function updating(Contribution $c): void
    {
        // Une semaine « en attente » réglée : celui qui encaisse en devient l'auteur
        if ($this->isSettlement($c)) {
            $this->stampAuthor($c);
        }
    }

    public function created(Contribution $c): void
    {
        // Une ligne « en attente » créée automatiquement n'est pas un encaissement
        if ($c->status === 'pending') {
            return;
        }
        $this->log($c, ContributionAudit::CREATED, collect(self::TRACKED)
            ->mapWithKeys(fn ($f) => [$f => [null, $this->value($c, $f)]])
            ->filter(fn ($v) => $v[1] !== null)
            ->all());
    }

    public function updated(Contribution $c): void
    {
        if ($c->wasChanged('cancelled_at') && $c->cancelled_at !== null) {
            $this->log($c, ContributionAudit::CANCELLED, ['cancel_reason' => [null, $c->cancel_reason]]);

            return;
        }

        $changes = [];
        foreach (self::TRACKED as $f) {
            if ($c->wasChanged($f)) {
                $changes[$f] = [$this->original($c, $f), $this->value($c, $f)];
            }
        }
        if ($changes === []) {
            return;
        }

        $settled = ($c->getOriginal('status') === 'pending') && in_array($c->status, ['paid', 'partial'], true);
        $this->log($c, $settled ? ContributionAudit::CREATED : ContributionAudit::UPDATED, $changes);
    }

    private function isSettlement(Contribution $c): bool
    {
        return $c->isDirty('status')
            && $c->getOriginal('status') === 'pending'
            && in_array($c->status, ['paid', 'partial'], true);
    }

    private function stampAuthor(Contribution $c): void
    {
        $actor = Actor::current();
        if ($actor['user_id'] !== null || $actor['member_id'] !== null) {
            $c->recorded_by_user_id   = $actor['user_id'];
            $c->recorded_by_member_id = $actor['member_id'];
        }
    }

    private function log(Contribution $c, string $action, array $changes): void
    {
        $actor = Actor::current();
        ContributionAudit::create([
            'dahira_id'       => $c->dahira_id,
            'contribution_id' => $c->id,
            'action'          => $action,
            'actor_user_id'   => $actor['user_id'],
            'actor_member_id' => $actor['member_id'],
            'changes'         => $changes ?: null,
        ]);
    }

    private function value(Contribution $c, string $f): mixed
    {
        return $this->normalize($f, $c->getAttribute($f));
    }

    private function original(Contribution $c, string $f): mixed
    {
        return $this->normalize($f, $c->getRawOriginal($f));
    }

    private function normalize(string $f, mixed $v): mixed
    {
        if ($v === null) {
            return null;
        }
        return match ($f) {
            'amount'  => (float) $v,
            'paid_at' => substr((string) ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v), 0, 10),
            default   => is_numeric($v) && in_array($f, ['member_id', 'event_id'], true) ? (int) $v : $v,
        };
    }
}
