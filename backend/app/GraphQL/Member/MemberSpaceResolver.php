<?php

namespace App\GraphQL\Member;

use App\Models\Contribution;
use App\Models\Member;
use App\Models\Rotation;
use App\Services\MemberLoginService;
use Illuminate\Support\Facades\Auth;

/**
 * Espace membre (@guard(with: ["member"])).
 *
 * Les réponses sont des tableaux construits ici, avec des types GraphQL dédiés :
 * un membre ne peut pas remonter vers les autres membres (téléphones, notes…)
 * via les relations des types admin.
 */
class MemberSpaceResolver
{
    public function me(): array
    {
        $m = $this->member()->loadMissing(['category', 'house', 'dahira']);

        return [
            'id'         => $m->id,
            'first_name' => $m->first_name,
            'last_name'  => $m->last_name,
            'full_name'  => trim("{$m->first_name} {$m->last_name}"),
            'phone'      => $m->phone,
            'gender'     => $m->gender,
            'photo_url'  => $m->photo_url,
            'joined_at'  => $m->joined_at,
            'category'   => $m->category ? [
                'label'         => $m->category->label,
                'weekly_amount' => (float) $m->category->weekly_amount,
                'color'         => $m->category->color,
            ] : null,
            'house'  => $m->house ? self::house($m->house) : null,
            'dahira' => [
                'id'                => $m->dahira->id,
                'name'              => $m->dahira->name,
                'city'              => $m->dahira->city,
                'logo'              => $m->dahira->logo,
                'tour_day'          => $m->dahira->tour_day,
                'default_tour_time' => $m->dahira->default_tour_time,
            ],
        ];
    }

    /** Tours qui concernent le membre : chez lui, dont il est responsable, ou où il a une tâche. */
    public function tours(null $root, array $args): array
    {
        $m        = $this->member();
        $upcoming = $args['upcoming'] ?? true;
        $limit    = max(1, min((int) ($args['limit'] ?? 20), 100));
        $today    = now()->toDateString();

        $rotations = Rotation::query()
            ->where('dahira_id', $m->dahira_id)
            ->where(function ($q) use ($m) {
                $q->where('member_id', $m->id)
                  ->orWhereHas('assignments', fn ($a) => $a->where('member_id', $m->id));
                if ($m->house_id) {
                    $q->orWhere('house_id', $m->house_id);
                }
            })
            ->when($upcoming,
                fn ($q) => $q->whereDate('scheduled_date', '>=', $today)->orderBy('scheduled_date'),
                fn ($q) => $q->whereDate('scheduled_date', '<', $today)->orderByDesc('scheduled_date'))
            ->with(['house', 'assignments' => fn ($a) => $a->where('member_id', $m->id)])
            ->limit($limit)
            ->get();

        return $rotations->map(fn (Rotation $r) => [
            'id'             => $r->id,
            'scheduled_date' => $r->scheduled_date,
            'status'         => $r->status,
            'is_my_house'    => $m->house_id !== null && $r->house_id === $m->house_id,
            'is_responsible' => $r->member_id === $m->id,
            'house'          => $r->house ? self::house($r->house) : null,
            'my_tasks'       => $r->assignments->pluck('task')->values()->all(),
        ])->all();
    }

    public function contributions(null $root, array $args): array
    {
        $m    = $this->member()->loadMissing('category');
        $year = (int) ($args['year'] ?? now()->year);

        $items = Contribution::query()
            ->where('dahira_id', $m->dahira_id)
            ->where('member_id', $m->id)
            ->whereYear('paid_at', $year)
            ->with('event')
            ->orderByDesc('paid_at')
            ->get();

        return [
            'year'          => $year,
            'weekly_amount' => $m->category ? (float) $m->category->weekly_amount : null,
            'total_paid'    => (float) $items->whereIn('status', ['paid', 'partial'])->sum('amount'),
            'items'         => $items->map(fn (Contribution $c) => [
                'id'         => $c->id,
                'type'       => $c->type,
                'amount'     => (float) $c->amount,
                'paid_at'    => $c->paid_at,
                'period'     => $c->period,
                'status'     => $c->status,
                'event_name' => $c->event?->name,
            ])->all(),
        ];
    }

    /**
     * Le membre connecté (ex. dans Safari) génère un code à usage unique pour
     * se connecter dans l'application installée, qui ne partage pas le stockage
     * du navigateur sur iPhone. Invalide les liens encore valides du membre.
     */
    public function transferCode(): array
    {
        $issued = app(MemberLoginService::class)
            ->issue($this->member(), null, MemberLoginService::TRANSFER_TTL_MINUTES);

        return [
            'code'       => $issued['code'],
            'expires_at' => $issued['link']->expires_at,
        ];
    }

    private function member(): Member
    {
        /** @var Member $member garanti par @guard(with: ["member"]) */
        $member = Auth::guard('member')->user();

        return $member;
    }

    private static function house($house): array
    {
        return [
            'id'           => $house->id,
            'label'        => $house->label,
            'address'      => $house->address,
            'neighborhood' => $house->neighborhood,
        ];
    }
}
