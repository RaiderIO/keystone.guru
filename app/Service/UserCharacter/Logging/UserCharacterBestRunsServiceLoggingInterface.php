<?php

namespace App\Service\UserCharacter\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * One of these per pass, with the number of characters by outcome.
 *
 * @method void refreshBestRunsFinished(int|null $userId, bool $onlyPatrons, array<string, int> $counts)
 * @method void refreshBestRunsIncomplete(int|null $userId, bool $onlyPatrons, array<string, int> $counts, bool $stopped, list<int> $unknownChallengeModeIds)
 * @method void refreshBestRunsUnusable(int|null $userId, bool $onlyPatrons, array<string, int> $counts, bool $stopped, list<int> $unknownChallengeModeIds)
 */
#[LogEvent('refreshBestRunsFinished', Level::Info)]
// Raider.IO seems down, or a dungeon of the season is missing on our side
#[LogEvent('refreshBestRunsIncomplete', Level::Warning)]
#[LogEvent('refreshBestRunsUnusable', Level::Error)]
interface UserCharacterBestRunsServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
