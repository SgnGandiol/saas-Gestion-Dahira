<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Event\EventTransportResolver;
use App\Models\DahiraEvent;
use App\Models\EventCategoryAmount;
use GraphQL\Error\Error;
use Illuminate\Support\Facades\DB;

final class EventMutation
{
    public function create(null $root, array $args): DahiraEvent
    {
        return DB::transaction(function () use ($args) {
            $event = DahiraEvent::create([
                'dahira_id'     => $args['dahira_id'],
                'name'          => $args['name'],
                'type'          => $args['type'],
                'target_amount' => $args['target_amount'] ?? null,
                'deadline'      => $args['deadline'] ?? null,
                'color'         => $args['color'] ?? '#8b5cf6',
                'description'   => $args['description'] ?? null,
                'status'        => 'active',
            ]);

            EventTransportResolver::replaceAmounts($event, $args['category_amounts'] ?? [], EventCategoryAmount::KIND_COTISATION);
            EventTransportResolver::replaceAmounts($event, $args['transport_amounts'] ?? [], EventCategoryAmount::KIND_TRANSPORT);

            return $event->load('categoryAmounts.category', 'transportAmounts.category');
        });
    }

    public function update(null $root, array $args): DahiraEvent
    {
        $event = DahiraEvent::findOrFail($args['id']);

        return DB::transaction(function () use ($event, $args) {
            // Champs obligatoires : modifiés seulement si fournis ; champs facultatifs :
            // une valeur null fournie les VIDE (avant, impossible d'effacer un objectif ou une date).
            $data = array_filter([
                'name'  => $args['name'] ?? null,
                'type'  => $args['type'] ?? null,
                'color' => $args['color'] ?? null,
            ], fn ($v) => $v !== null);
            foreach (['target_amount', 'deadline', 'description'] as $nullable) {
                if (array_key_exists($nullable, $args)) {
                    $data[$nullable] = $args[$nullable];
                }
            }
            $event->update($data);

            if (isset($args['category_amounts'])) {
                EventTransportResolver::replaceAmounts($event, $args['category_amounts'], EventCategoryAmount::KIND_COTISATION);
            }
            if (isset($args['transport_amounts'])) {
                EventTransportResolver::replaceAmounts($event, $args['transport_amounts'], EventCategoryAmount::KIND_TRANSPORT);
            }

            return $event->fresh(['categoryAmounts.category', 'transportAmounts.category']);
        });
    }

    public function close(null $root, array $args): DahiraEvent
    {
        $event = DahiraEvent::findOrFail($args['id']);

        if ($event->status === 'closed') {
            throw new Error('Cet événement est déjà clôturé.');
        }

        $event->update(['status' => 'closed']);

        return $event->fresh();
    }

    public function delete(null $root, array $args): DahiraEvent
    {
        $event = DahiraEvent::findOrFail($args['id']);
        $event->delete();
        return $event;
    }
}
