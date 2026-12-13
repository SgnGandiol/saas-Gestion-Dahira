<?php

namespace App\Support;

use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Auteur de l'action en cours : un compte du tableau de bord (sanctum)
 * ou un membre financier connecté depuis son espace (guard « member »).
 */
final class Actor
{
    /** @return array{user_id: ?int, member_id: ?int} */
    public static function current(): array
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return ['user_id' => null, 'member_id' => null];
        }

        $user = Auth::guard('sanctum')->user();
        if ($user instanceof User) {
            return ['user_id' => $user->id, 'member_id' => null];
        }

        $member = Auth::guard('member')->user();
        if ($member instanceof Member) {
            return ['user_id' => null, 'member_id' => $member->id];
        }

        return ['user_id' => null, 'member_id' => null];
    }
}
