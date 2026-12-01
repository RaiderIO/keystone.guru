<?php

namespace App\Http\Controllers\Mcp;

use App\Service\User\ApiTokenScope;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;

/**
 * Dynamic client registration (RFC 7591) as laravel/mcp implements it, logging every registration it refuses for a
 * redirect URI outside config('mcp.redirect_domains'): that log is how a new AI client that wants to connect shows up.
 *
 * laravel/mcp answers with its own `mcp:use` scope, which this application does not register; the response carries
 * the MCP scopes the client can obtain instead.
 */
class McpOAuthRegisterController extends OAuthRegisterController
{
    /**
     * @throws BindingResolutionException
     */
    #[\Override]
    public function __invoke(Request $request): JsonResponse
    {
        $response = parent::__invoke($request);

        if ($response->getStatusCode() === 400 && $response->getData(true)['error'] === 'invalid_redirect_uri') {
            Log::warning('MCP client registration refused: redirect URI outside the allowed domains', [
                'client_name'   => $request->input('client_name') ?? $request->input('name'),
                'redirect_uris' => $request->input('redirect_uris'),
            ]);
        }

        if ($response->getStatusCode() === 201) {
            $response->setData([
                ...$response->getData(true),
                'scope' => $this->registeredScope($request->input('scope')),
            ]);
        }

        return $response;
    }

    /**
     * RFC 7591 §2 lets the server default or narrow the requested `scope`: the supported MCP scopes the client asked
     * for, or all of them when it asked for none of them.
     */
    private function registeredScope(mixed $requestedScope): string
    {
        $supportedScopes = ApiTokenScope::mcpScopes();
        $requestedScopes = is_string($requestedScope) ? (preg_split('/\s+/', $requestedScope, -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
        $grantedScopes   = array_values(array_intersect($supportedScopes, $requestedScopes));

        return implode(' ', $grantedScopes === [] ? $supportedScopes : $grantedScopes);
    }
}
