<?php

namespace App\Service\Patreon;

use App\Service\Patreon\Dtos\PatreonPagedResponse;
use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use Patreon\API;
use Patreon\OAuth;

class PatreonApiService implements PatreonApiServiceInterface
{
    /** Stands in for the errors of an answer with an error status that names none. */
    private const array UNNAMED_ERRORS = [['detail' => 'Patreon answered with an error status or not at all']];

    public function __construct(private readonly PatreonApiServiceLoggingInterface $log)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getIdentity(string $accessToken): ?array
    {
        $this->log->getIdentityStart();
        $identityResponse = null;

        try {
            $identityResponse = $this->decodeResponse($this->request(
                $this->getApiClient($accessToken),
                sprintf(
                    'identity?include=memberships,memberships.campaign,memberships.currently_entitled_tiers' .
                    '&%s=email,first_name,full_name,image_url,last_name,thumb_url,url,vanity,is_email_verified' .
                    '&%s=email,currently_entitled_amount_cents,lifetime_support_cents,last_charge_status,patron_status,last_charge_date,pledge_relationship_start',
                    urlencode('fields[user]'),
                    urlencode('fields[member]'),
                ),
            ));

            if (!isset($identityResponse['errors'])) {
                if (!isset($identityResponse['included'])) {
                    $this->log->getIdentityIncludedNotFound();
                } else {
                    // Bit ugly but otherwise I'd need the broad 'campaigns.members[email]' permission which I don't need/want.
                    // The identity.memberships scope returns the user's memberships of every creator they support,
                    // so every one of them gets the email - the caller picks the one for our campaign
                    foreach ($identityResponse['included'] as &$included) {
                        if ($included['type'] === 'member') {
                            $included['attributes']['email'] = $identityResponse['data']['attributes']['email'] ?? null;
                            $this->log->getIdentityUpdatedEmailAddress(memberId: $included['id']);
                        }
                    }
                    unset($included);
                }
            }
        } finally {
            $this->log->getIdentityEnd(hasErrors: isset($identityResponse['errors']), includedCount: count($identityResponse['included'] ?? []));
        }

        return $identityResponse;
    }

    /**
     * @example {"data":{"attributes":{},"id":"2102279","relationships":{"tiers":{"data":[{"id":"2971575","type":"tier"},{"id":"9068557","type":"tier"}]}},"type":"campaign"},"included":[{"attributes":{"title":"Supporter of Keystone.guru"},"id":"2971575","relationships":{"benefits":{"data":[{"id":"367345","type":"benefit"},{"id":"3348264","type":"benefit"},{"id":"367914","type":"benefit"}]}},"type":"tier"},{"attributes":{"title":"Advanced Simulation Features"},"id":"9068557","relationships":{"benefits":{"data":[{"id":"367345","type":"benefit"},{"id":"3348264","type":"benefit"},{"id":"367914","type":"benefit"},{"id":"11542092","type":"benefit"}]}},"type":"tier"},{"attributes":{"title":"ad-free"},"id":"367345","type":"benefit"},{"attributes":{"title":"animated-polylines"},"id":"3348264","type":"benefit"},{"attributes":{"title":"unlisted-routes"},"id":"367914","type":"benefit"},{"attributes":{"title":"advanced-simulation"},"id":"11542092","type":"benefit"}],"links":{"self":"https://www.patreon.com/api/oauth2/v2/campaigns/2102279"}}
     */
    public function getCampaignTiersAndBenefits(string $accessToken): PatreonPagedResponse
    {
        $result = null;

        try {
            $this->log->getCampaignTiersAndBenefitsStart();

            $result = $this->getAllPages(
                $this->getApiClient($accessToken),
                sprintf(
                    'campaigns/%d?include=tiers,tiers.benefits&%s=title',
                    config('keystoneguru.patreon.campaign_id'),
                    urlencode('fields[benefit]'),
                ),
            );
        } finally {
            $this->log->getCampaignTiersAndBenefitsEnd($result);
        }

        return $result;
    }

    /**
     * Always returns a response - an authentication failure comes back as one carrying `errors`, not as
     * null, so a caller cannot mistake a failed fetch for an empty campaign.
     */
    public function getCampaignMembers(string $accessToken): PatreonPagedResponse
    {
        $result = null;

        try {
            $this->log->getCampaignMembersStart();
            $result = $this->getAllPages(
                $this->getApiClient($accessToken),
                sprintf(
                    // patron_status / last_charge_status are unused by the sync, but a pledge that has not
                    // settled yet reports no entitled tiers - which is indistinguishable from "unsubscribed"
                    // without them
                    'campaigns/%d/members?include=currently_entitled_tiers&%s=email,patron_status,last_charge_status,last_charge_date',
                    config('keystoneguru.patreon.campaign_id'),
                    urlencode('fields[member]'),
                ),
            );
        } finally {
            $this->log->getCampaignMembersEnd($result);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAccessTokenFromRefreshToken(string $refreshToken): array
    {
        return $this->decodeResponse($this->getOAuthClient()->refresh_token($refreshToken, ''));
    }

    /**
     * @return array<string, mixed>
     */
    public function getAccessTokenFromCode(string $code, string $redirectUrl): array
    {
        return $this->decodeResponse($this->getOAuthClient()->get_tokens($code, $redirectUrl));
    }

    protected function getOAuthClient(): OAuth
    {
        $client_id     = config('keystoneguru.patreon.oauth.client_id');
        $client_secret = config('keystoneguru.patreon.oauth.secret');

        return new OAuth($client_id, $client_secret);
    }

    protected function getApiClient(string $accessToken): API
    {
        return new API($accessToken);
    }

    /**
     * Walks every page of a paginated endpoint and merges the pages into one response.
     *
     * A page that fails - an undecodable body, or one carrying `errors` - stops the walk; the result is
     * then marked truncated and given an `errors` key.
     */
    private function getAllPages(API $apiClient, string $suffix): PatreonPagedResponse
    {
        $resultData     = [];
        $resultIncluded = [];
        $truncated      = false;
        $requestFailed  = false;
        /** @var array<string, mixed>|null $requestResult */
        $requestResult = null;
        /** @var array<int, mixed> $errors */
        $errors = [];

        $next  = $suffix;
        $count = 0;
        do {
            $this->log->getAllPagesPageNr(count: $count);
            $pageResult       = $this->request($apiClient, $next);
            $originalResponse = $pageResult;
            // Insane workaround if you get a 4xx error it won't do json_decode
            if (is_string($pageResult)) {
                $requestFailed = true;
                $pageResult    = json_decode($pageResult, true);
                if (is_array($pageResult)) {
                    $pageResult['errors'] ??= self::UNNAMED_ERRORS;
                }
            }

            $count++;

            if (!is_array($pageResult)) {
                $next      = null;
                $truncated = true;
                $errors[]  = ['detail' => sprintf('Page %d of "%s" could not be decoded', $count, $suffix)];
                $this->log->getAllPagesUnknownResponse(responseType: get_debug_type($originalResponse), responseLength: is_string($originalResponse) ? strlen($originalResponse) : 0);
            } elseif (!isset($pageResult['errors'])) {
                $requestResult = $pageResult;

                // `data` is a list for collection endpoints and a single object for a resource endpoint
                // (campaigns/{id}) - array_merge handles both, string keys of the latter simply overwrite
                $resultData = array_merge($resultData, $pageResult['data'] ?? []);
                // A campaign's tiers and benefits live in `included`, so keeping only the last page's would
                // drop tiers and make entitled tier ids unresolvable
                $resultIncluded = array_merge($resultIncluded, $pageResult['included'] ?? []);

                $cursor = $pageResult['meta']['pagination']['cursors']['next'] ?? null;

                if (!isset($pageResult['links']['next'])) {
                    $next = null;
                } elseif ($cursor === null) {
                    // A next page without a cursor leaves us as short of the campaign as a failed request
                    $next      = null;
                    $truncated = true;
                    $errors[]  = ['detail' => sprintf('Page %d of "%s" advertised a next page without a cursor', $count, $suffix)];
                } else {
                    // Build the URL ourselves because obviously somehow using the 'links'.'next' does not work since it contains the full API url
                    $next = sprintf('%s&%s%s', $suffix, 'page%5Bcursor%5D=', urlencode((string)$cursor));
                }
            } else {
                // Found an error - just stop it now
                $next          = null;
                $truncated     = true;
                $requestFailed = true;
                /** @var array<int, mixed> $pageErrors */
                $pageErrors = is_array($pageResult['errors']) ? $pageResult['errors'] : [$pageResult['errors']];
                $errors     = array_merge($errors, $pageErrors);
                $this->log->getAllPagesError(errors: $pageErrors);
            }
        } while ($next !== null);

        // Assign every page's rows back onto the last response
        $response = $requestResult ?? [];
        if ($resultData !== []) {
            $response['data'] = $resultData;
        }
        if ($resultIncluded !== []) {
            $response['included'] = $resultIncluded;
        }
        if ($errors !== []) {
            $response['errors'] = $errors;
        }

        return new PatreonPagedResponse(
            response: $response,
            pageCount: $count,
            rowCount: count($resultData),
            truncated: $truncated,
            requestFailed: $requestFailed,
        );
    }

    /**
     * Sends the request to Patreon every time; the library on its own repeats an answer it already has.
     */
    private function request(API $apiClient, string $suffix): mixed
    {
        API::$request_cache = [];

        try {
            return $apiClient->get_data($suffix);
        } finally {
            API::$request_cache = [];
        }
    }

    /**
     * Patreon's answer as an array that carries `errors` when the request failed. For an error status the library
     * hands over the raw body, and for a request that got no answer null or false.
     *
     * @return array<string, mixed>
     */
    private function decodeResponse(mixed $response): array
    {
        if (is_array($response)) {
            return $response;
        }

        $decoded = is_string($response) ? json_decode($response, true) : null;
        $result  = is_array($decoded) ? $decoded : [];
        $result['errors'] ??= self::UNNAMED_ERRORS;

        return $result;
    }
}
