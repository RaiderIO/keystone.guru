<?php

namespace App\Service\Patreon\Logging;

use App\Logging\EventStructuredLogging;
use App\Service\Patreon\Dtos\PatreonPagedResponse;

class PatreonApiServiceLogging extends EventStructuredLogging implements PatreonApiServiceLoggingInterface
{
    public function getCampaignTiersAndBenefitsEnd(?PatreonPagedResponse $result): void
    {
        $this->end(__METHOD__, self::describePagedResponse($result));
    }

    public function getCampaignMembersEnd(?PatreonPagedResponse $result): void
    {
        $this->end(__METHOD__, self::describePagedResponse($result));
    }

    /**
     * The full response is far too large to log, so log its shape rather than its contents.
     *
     * @return array<string, mixed>
     */
    private static function describePagedResponse(?PatreonPagedResponse $result): array
    {
        return [
            'pageCount' => $result?->pageCount,
            'rowCount'  => $result?->rowCount,
            'truncated' => $result?->truncated,
            'hasErrors' => $result?->hasErrors(),
        ];
    }
}
