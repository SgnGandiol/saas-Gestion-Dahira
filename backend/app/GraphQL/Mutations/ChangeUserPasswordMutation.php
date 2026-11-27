<?php

namespace App\GraphQL\Mutations;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

final class ChangeUserPasswordMutation
{
    public function handle(null $root, array $args): bool
    {
        $caller = Auth::user();
        if (! $caller || ! $caller->hasRole('super_admin')) {
            throw new AuthenticationException('Accès réservé au super administrateur.');
        }

        $user = User::findOrFail($args['user_id']);
        $user->update(['password' => Hash::make($args['new_password'])]);

        // Révoke toutes les sessions actives de l'utilisateur
        $user->tokens()->delete();

        return true;
    }
}
