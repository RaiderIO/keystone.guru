<?php

namespace App\Service\Patreon;

use App\Service\Patreon\Dtos\PatreonPagedResponse;

interface PatreonApiServiceInterface
{
    /**
     * @return array<string, mixed>|null
     */
    public function getIdentity(string $accessToken): ?array;

    public function getCampaignTiersAndBenefits(string $accessToken): PatreonPagedResponse;

    public function getCampaignMembers(string $accessToken): PatreonPagedResponse;

    /**
     * @param int|null $timeoutSeconds How long to wait for the answer, the configured timeout when null.
     *
     * @return array<string, mixed>
     */
    public function getAccessTokenFromRefreshToken(string $refreshToken, ?int $timeoutSeconds = null): array;

    /** @return array<string, mixed> */
    public function getAccessTokenFromCode(string $code, string $redirectUrl): array;
}
