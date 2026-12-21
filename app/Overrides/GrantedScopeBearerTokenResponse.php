<?php

namespace App\Overrides;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use Override;
use SensitiveParameter;

/**
 * States the granted scopes in the token response: RFC 6749 section 5.1 requires it when they differ from the
 * requested ones.
 */
class GrantedScopeBearerTokenResponse extends BearerTokenResponse
{
    /**
     * @return array<string, string>
     */
    #[Override]
    protected function getExtraParams(
        #[SensitiveParameter]
        AccessTokenEntityInterface $accessToken,
    ): array {
        $scopes = array_map(
            static fn(ScopeEntityInterface $scope): string => $scope->getIdentifier(),
            $accessToken->getScopes(),
        );

        // The RFC's `scope` holds at least one scope, so a token without any leaves it out
        return $scopes === [] ? [] : ['scope' => implode(' ', $scopes)];
    }
}
