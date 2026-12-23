<?php

namespace App\Service\BattleNet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void linkStart(int $userId, string $region)
 * @method void linkScopeMissing()
 * @method void linkRegionsFailed(array<string, string> $failures)
 * @method void linkCharactersUnreadable(int $skippedCount)
 * @method void linkReplacedAccount(int $previousUserId)
 * @method void linkCharactersStored(int $characterCount, int $deletedCount)
 * @method void linkEnd()
 * @method void unlinkAccount(int $userId)
 */
#[LogEvent('linkStart', Level::Info)]
#[LogEvent('linkScopeMissing', Level::Notice)]
#[LogEvent('linkRegionsFailed', Level::Warning)]
#[LogEvent('linkCharactersUnreadable', Level::Warning)]
#[LogEvent('linkReplacedAccount', Level::Info)]
#[LogEvent('linkCharactersStored', Level::Info)]
#[LogEvent('linkEnd', Level::Info)]
#[LogEvent('unlinkAccount', Level::Info)]
interface BattleNetAccountLinkServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
