<?php

namespace App\Service\AffixGroup;

use App\Service\AffixGroup\Exceptions\InvalidResponseException;
use App\Service\Traits\SendsHttpRequests;

class ArchonApiService implements ArchonApiServiceInterface
{
    use SendsHttpRequests;

    /**
     * {@inheritDoc}
     */
    public function getDungeonEaseTierListOverall(): array
    {
        $responseStr = $this->httpGet('https://www.archon.gg/wow/tier-list/dps-rankings/mythic-plus/10/all-dungeons/this-week/data.json');

        $response = json_decode($responseStr, true);

        if (!is_array($response)) {
            throw new InvalidResponseException($responseStr);
        }

        return $response;
    }
}
