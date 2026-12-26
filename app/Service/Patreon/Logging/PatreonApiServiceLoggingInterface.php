<?php

namespace App\Service\Patreon\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use App\Service\Patreon\Dtos\PatreonPagedResponse;
use Monolog\Level;

/**
 * @method void getIdentityStart()
 * @method void getIdentityIncludedNotFound()
 * @method void getIdentityUpdatedEmailAddress(string $memberId)
 * @method void getIdentityEnd(bool $hasErrors, int $includedCount)
 * @method void getCampaignTiersAndBenefitsStart()
 * @method void getCampaignMembersStart()
 * @method void sendNoAnswer(string $exceptionClass, ?int $errorNumber, ?string $errorText)
 * @method void getAllPagesPageNr(int $count)
 * @method void getAllPagesUnknownResponse(string $responseType, int $responseLength)
 * @method void getAllPagesError(array<int, mixed> $errors)
 */
#[LogEvent('getIdentityStart')]
#[LogEvent('getIdentityIncludedNotFound', Level::Info)]
#[LogEvent('getIdentityUpdatedEmailAddress', Level::Debug)]
#[LogEvent('getIdentityEnd')]
#[LogEvent('getCampaignTiersAndBenefitsStart')]
#[LogEvent('getCampaignMembersStart')]
// Below error: whatever sent the request logs the failure itself at error.
#[LogEvent('sendNoAnswer', Level::Warning)]
#[LogEvent('getAllPagesPageNr', Level::Debug)]
#[LogEvent('getAllPagesUnknownResponse', Level::Error)]
#[LogEvent('getAllPagesError', Level::Error)]
interface PatreonApiServiceLoggingInterface extends EventStructuredLoggingInterface
{
    public function getCampaignTiersAndBenefitsEnd(?PatreonPagedResponse $result): void;

    public function getCampaignMembersEnd(?PatreonPagedResponse $result): void;
}
