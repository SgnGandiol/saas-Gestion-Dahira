<?php

namespace App\GraphQL\Directives;

use App\Models\User;
use Closure;
use GraphQL\Type\Definition\ResolveInfo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Nuwave\Lighthouse\Schema\Directives\BaseDirective;
use Nuwave\Lighthouse\Schema\Values\FieldValue;
use Nuwave\Lighthouse\Support\Contracts\FieldMiddleware;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Contrôle d'accès appliqué à TOUTES les mutations (middleware global, config/lighthouse.php).
 *
 * Défaut sûr : une mutation non listée exige un rôle de gestion. Le compte
 * « membre » (inscrit par invitation) ne peut donc rien écrire côté admin.
 *
 * - PUBLIC       : connexion, espace membre (auth par cookie d'appareil) → pas de contrôle ici.
 * - SUPER_ADMIN  : création / suppression de dahira, comptes.
 * - DAHIRA_SCOPED: mutations du modèle Dahira (non filtré par TenantScope) → id = dahira de l'utilisateur.
 * - Toute autre  : rôle de gestion + tout `dahira_id` présent dans les arguments = dahira de l'utilisateur.
 *
 * Le filtrage par dahira des lectures/écritures par id reste assuré par TenantScope,
 * dont l'en-tête X-Tenant-ID est verrouillé par ResolveTenantMiddleware.
 */
class MutationAccessDirective extends BaseDirective implements FieldMiddleware
{
    public const STAFF_ROLES = ['super_admin', 'admin', 'secretaire', 'tresorier', 'organisateur'];

    private const PUBLIC = [
        'login', 'logout', 'registerViaInvitation',
        'consumeLoginLink', 'redeemLoginCode', 'removeDeviceProfile', 'issueTransferCode',
    ];

    private const SUPER_ADMIN = ['createDahira', 'deleteDahira', 'register', 'changeUserPassword'];

    private const DAHIRA_SCOPED = ['updateDahira'];

    public static function definition(): string
    {
        return /** @lang GraphQL */ <<<'GRAPHQL'
"""Contrôle d'accès global des mutations (appliqué automatiquement)."""
directive @mutationAccess on FIELD_DEFINITION
GRAPHQL;
    }

    public function handleField(FieldValue $fieldValue): void
    {
        if ($fieldValue->getParentName() !== 'Mutation') {
            return;
        }

        $field = $fieldValue->getFieldName();
        if (in_array($field, self::PUBLIC, true)) {
            return;
        }

        $fieldValue->wrapResolver(fn (callable $resolver): Closure => function (mixed $root, array $args, GraphQLContext $context, ResolveInfo $info) use ($resolver, $field) {
            $user = Auth::guard('sanctum')->user();

            // Non authentifié : @guard (ou le résolveur) refusera avec le message habituel.
            if ($user instanceof User) {
                $this->authorize($user, $field, $args);
            }

            return $resolver($root, $args, $context, $info);
        });
    }

    private function authorize(User $user, string $field, array $args): void
    {
        if ($user->hasRole('super_admin')) {
            return;
        }

        if (in_array($field, self::SUPER_ADMIN, true)) {
            throw new AuthorizationException('Action réservée au super administrateur.');
        }

        if (! $user->hasAnyRole(self::STAFF_ROLES)) {
            throw new AuthorizationException('Action réservée aux responsables du dahira.');
        }

        $own = (int) $user->dahira_id;

        if (in_array($field, self::DAHIRA_SCOPED, true) && (int) ($args['id'] ?? 0) !== $own) {
            throw new AuthorizationException('Ce dahira n\'est pas le vôtre.');
        }

        foreach (self::dahiraIdsIn($args) as $dahiraId) {
            if ((int) $dahiraId !== $own) {
                throw new AuthorizationException('Ce dahira n\'est pas le vôtre.');
            }
        }
    }

    /** Toutes les valeurs `dahira_id` des arguments, à n'importe quelle profondeur. */
    private static function dahiraIdsIn(array $args): array
    {
        $found = [];
        array_walk_recursive($args, function ($value, $key) use (&$found) {
            if ($key === 'dahira_id' && $value !== null && $value !== '') {
                $found[] = $value;
            }
        });

        return $found;
    }
}
