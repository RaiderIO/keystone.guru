<?php

namespace App\Http\Controllers\OAuth;

use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Arr;
use Laravel\Passport\Bridge\ScopeRepository;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Http\Controllers\AuthorizationController as PassportAuthorizationController;
use Laravel\Passport\Scope;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException as LeagueException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Override;

/**
 * Passport's consent page, asking the user to approve exactly the scopes the resulting token will carry.
 */
class AuthorizationController extends PassportAuthorizationController
{
    public function __construct(
        AuthorizationServer              $server,
        StatefulGuard                    $guard,
        ClientRepository                 $clients,
        private readonly ScopeRepository $scopeRepository,
    ) {
        parent::__construct($server, $guard, $clients);
    }

    /**
     * Passport calls this once the user is known and before it compares the scopes with those already granted. The
     * finalized scopes go back on the request, because that is what the authorization code is made from.
     *
     * @return array<int, Scope>
     */
    #[Override]
    protected function parseScopes(AuthorizationRequestInterface $authRequest): array
    {
        $authRequest->setScopes($this->withErrorHandling(
            fn(): array => $this->finalizeScopes($authRequest),
            $authRequest->getGrantTypeId() === 'implicit',
        ));

        return parent::parseScopes($authRequest);
    }

    /**
     * RFC 6749 section 4.1.2.1: the client learns about an error, with its own state, on its redirect URI.
     *
     * @return array<int, ScopeEntityInterface>
     *
     * @throws LeagueException
     */
    private function finalizeScopes(AuthorizationRequestInterface $authRequest): array
    {
        try {
            return $this->scopeRepository->finalizeScopes(
                $authRequest->getScopes(),
                $authRequest->getGrantTypeId(),
                $authRequest->getClient(),
                $authRequest->getUser()?->getIdentifier(),
            );
        } catch (LeagueException $exception) {
            $redirectException = new LeagueException(
                $exception->getMessage(),
                $exception->getCode(),
                $exception->getErrorType(),
                $exception->getHttpStatusCode(),
                $exception->getHint(),
                $authRequest->getRedirectUri() ?? Arr::wrap($authRequest->getClient()->getRedirectUri())[0],
            );
            $state = $authRequest->getState();
            if ($state !== null) {
                $redirectException->setPayload(['state' => $state, ...$redirectException->getPayload()]);
            }

            throw $redirectException;
        }
    }
}
