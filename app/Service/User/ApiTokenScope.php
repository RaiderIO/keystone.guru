<?php

namespace App\Service\User;

use App\Models\Laratrust\Role;
use App\Models\User;

/**
 * The scopes an OAuth access token for API v1 can carry. Role-gated endpoints (`api_role:...`) still check the
 * user's role on top of the scope, so a scope alone never grants admin access.
 */
enum ApiTokenScope: string
{
    case RoutesRead     = 'routes:read';
    case RoutesWrite    = 'routes:write';
    case CombatLogRead  = 'combatlog:read';
    case CombatLogWrite = 'combatlog:write';
    case Admin          = 'admin';

    /**
     * Passport resolves its scope list once at boot, which under Octane is outside any request's locale - so it
     * only gets the ids, and every page that shows a scope translates it itself through description().
     *
     * @return array<string, string> Scope id => scope id, the shape Passport::tokensCan() takes
     */
    public static function passportScopes(): array
    {
        $ids = array_column(self::cases(), 'value');

        return array_combine($ids, $ids);
    }

    /**
     * The scopes an MCP client can obtain: the ones the MCP tools check.
     *
     * @return list<string>
     */
    public static function mcpScopes(): array
    {
        return [
            self::RoutesRead->value,
            self::RoutesWrite->value,
        ];
    }

    /**
     * The scopes a token of this user can carry: a scope whose every endpoint is behind the `api_role` gate is
     * available only to the roles that pass that gate.
     *
     * @param User|null $user Null for a token without a user
     *
     * @return list<string>
     */
    public static function availableTo(?User $user): array
    {
        $result = [];
        foreach (self::cases() as $scope) {
            $requiredRoles = $scope->requiredRoles();
            if ($requiredRoles === [] || $user?->hasRole($requiredRoles)) {
                $result[] = $scope->value;
            }
        }

        return $result;
    }

    /**
     * @return list<string> Any of these roles will do; empty when the scope needs none
     */
    private function requiredRoles(): array
    {
        return match ($this) {
            self::CombatLogRead, self::Admin => [Role::ROLE_ADMIN, Role::ROLE_AI_AGENT],
            // Combat log writes include the live session events, which need no role
            self::RoutesRead, self::RoutesWrite, self::CombatLogWrite => [],
        };
    }

    public function description(): string
    {
        return __(sprintf('apitokenscopes.%s', $this->value));
    }
}
