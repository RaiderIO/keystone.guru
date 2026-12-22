<?php

namespace App\Overrides;

use App\Models\User;
use App\Service\User\ApiTokenScope;
use Laravel\Passport\Bridge\ScopeRepository;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use Override;

/**
 * Every grant passes the scopes of the token it is about to issue through finalizeScopes(), a refresh included. This
 * one keeps the scopes available to the user's current role.
 */
class RoleAwareScopeRepository extends ScopeRepository
{
    /** Passport's "every scope" wildcard */
    private const string SCOPE_WILDCARD = '*';

    /**
     * @param array<int, ScopeEntityInterface> $scopes
     * @param string|null                      $userIdentifier Null for a grant without a user (client credentials)
     *
     * @return list<ScopeEntityInterface>
     *
     * @throws OAuthServerException When scopes were requested and none of them is available to the user
     */
    #[Override]
    public function finalizeScopes(
        array                 $scopes,
        string                $grantType,
        ClientEntityInterface $clientEntity,
        ?string               $userIdentifier = null,
        ?string               $authCodeId = null,
    ): array {
        $finalizedScopes = parent::finalizeScopes($scopes, $grantType, $clientEntity, $userIdentifier, $authCodeId);

        $user                = $userIdentifier === null ? null : User::query()->find($userIdentifier);
        $availableScopes     = ApiTokenScope::availableTo($user);
        $hasEveryScope       = count($availableScopes) === count(ApiTokenScope::cases());
        $userAvailableScopes = array_values(array_filter(
            $finalizedScopes,
            static fn(ScopeEntityInterface $scope): bool => $scope->getIdentifier() === self::SCOPE_WILDCARD
                ? $hasEveryScope
                : in_array($scope->getIdentifier(), $availableScopes, true),
        ));

        // RFC 6749 section 3.3: only a request that names no scope is answered with a token without any
        if ($userAvailableScopes === [] && $scopes !== []) {
            throw OAuthServerException::invalidScope(implode(' ', array_map(
                static fn(ScopeEntityInterface $scope): string => $scope->getIdentifier(),
                $scopes,
            )));
        }

        return $userAvailableScopes;
    }
}
