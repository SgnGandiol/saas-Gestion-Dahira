<?php

namespace App\GraphQL\Directives;

use App\Support\Permissions;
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
 * Défaut sûr : une mutation non classée est refusée (sauf super_admin).
 *
 * - PUBLIC       : connexion, espace membre (auth par cookie d'appareil) → pas de contrôle ici.
 * - MEMBER       : espace membre (@guard member) → pas de contrôle ici.
 * - ANY_ACCOUNT  : tout compte connecté (bascule vers son espace membre).
 * - SUPER_ADMIN  : création / suppression de dahira, comptes de la plateforme.
 * - Permissions::MUTATIONS : permission requise (rôle ou permission individuelle).
 * - DAHIRA_SCOPED: mutations du modèle Dahira (non filtré par TenantScope) → id = dahira de l'utilisateur.
 * - Tout `dahira_id` présent dans les arguments = dahira de l'utilisateur.
 *
 * Le filtrage par dahira des lectures/écritures par id reste assuré par TenantScope,
 * dont l'en-tête X-Tenant-ID est verrouillé par ResolveTenantMiddleware.
 */
class MutationAccessDirective extends BaseDirective implements FieldMiddleware
{
    public const STAFF_ROLES = ['super_admin', 'admin', 'secretaire', 'tresorier', 'organisateur'];

    public const PUBLIC = [
        'login', 'logout', 'registerViaInvitation',
        'consumeLoginLink', 'redeemLoginCode', 'removeDeviceProfile', 'issueTransferCode',
    ];

    public const MEMBER = ['updateMyProfile', 'revokeMyDevice', 'collectorRecord', 'collectorUpdate', 'collectorCancel'];

    public const ANY_ACCOUNT = ['switchToMemberSpace'];

    public const SUPER_ADMIN = ['createDahira', 'deleteDahira', 'register', 'changeUserPassword'];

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
        if (in_array($field, self::PUBLIC, true) || in_array($field, self::MEMBER, true)) {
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

        if (in_array($field, self::ANY_ACCOUNT, true)) {
            return;
        }

        $permission = Permissions::MUTATIONS[$field] ?? null;
        if ($permission === null) {
            throw new AuthorizationException('Action non autorisée.');
        }
        if (! $user->can($permission)) {
            $label = Permissions::CATALOG[$permission][1] ?? $permission;
            throw new AuthorizationException("Votre compte n'a pas la permission : $label.");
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
