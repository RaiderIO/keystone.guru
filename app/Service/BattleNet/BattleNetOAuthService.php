<?php

namespace App\Service\BattleNet;

use App\Service\BattleNet\Dtos\BattleNetGrant;
use App\Service\BattleNet\Logging\BattleNetOAuthServiceLoggingInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Laravel\Socialite\Facades\Socialite;
use SensitiveParameter;
use SocialiteProviders\Battlenet\Provider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;
use UnexpectedValueException;

class BattleNetOAuthService implements BattleNetOAuthServiceInterface
{
    /**
     * Per request, and a link makes two of them before BattleNetProfileService's 10 seconds: together they have to stay
     * under the 30 seconds after which Octane stops the request.
     */
    private const int TIMEOUT_SECONDS = 5;

    public function __construct(
        private readonly BattleNetOAuthServiceLoggingInterface $log,
    ) {
    }

    public function redirectToConsent(string $region, string $state): RedirectResponse
    {
        return $this->getProvider($region)
            ->setScopes([self::SCOPE_WOW_PROFILE])
            ->with(['state' => $state])
            ->redirect();
    }

    public function getGrant(string $region, #[SensitiveParameter] string $code): ?BattleNetGrant
    {
        try {
            $provider = $this->getProvider($region);
            $response = $provider->getAccessTokenResponse($code);
            $user     = $provider->userFromToken($response['access_token']);

            $grant = new BattleNetGrant(
                $response['access_token'],
                $this->parseAccountId($user->getId()),
                $user->getNickname() ?? throw new UnexpectedValueException('The account has no BattleTag'),
                $this->parseScopes($response['scope'] ?? null),
            );
        } catch (Throwable $throwable) {
            // Only the class and status: the message can hold Battle.net's answer, and the trace the token
            $this->log->getGrantFailed(
                region: $region,
                exceptionClass: $throwable::class,
                status: $throwable instanceof RequestException ? $throwable->getResponse()?->getStatusCode() : null,
            );

            return null;
        }

        $this->log->getGrantReceived(region: $region, hasRefreshToken: !empty($response['refresh_token']));

        return $grant;
    }

    private function getProvider(string $region): Provider
    {
        // The provider's region is a static, which Octane keeps between requests
        Provider::setRegion($region);

        /** @var Provider $provider */
        $provider = Socialite::driver('battlenet');

        // Stateless: Socialite's own state shares one session key with logging in
        return $provider
            ->stateless()
            ->redirectUrl(config('services.battlenet.link_redirect'))
            ->setHttpClient(new Client([
                ...(config('services.battlenet.guzzle') ?? []),
                'timeout' => self::TIMEOUT_SECONDS,
            ]));
    }

    /**
     * @throws UnexpectedValueException
     */
    private function parseAccountId(mixed $accountId): int
    {
        $parsedAccountId = is_int($accountId) || is_string($accountId) ? (int)filter_var($accountId, FILTER_VALIDATE_INT) : 0;

        return $parsedAccountId > 0 ? $parsedAccountId : throw new UnexpectedValueException('The account has no usable id');
    }

    /**
     * Battle.net separates the scopes with a space, the provider asks for them with a plus sign.
     *
     * @return list<string>
     */
    private function parseScopes(mixed $scope): array
    {
        return is_string($scope) ? (preg_split('/[\s+,]+/', $scope, -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
    }
}
