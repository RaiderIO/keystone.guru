<?php

namespace App\Service\Spell\Description\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void checkForPatchStart(string $product, string $gameVersionKey, int $gameVersionId)
 * @method void checkForPatchUnknownBuild(string $product)
 * @method void checkForPatchUpToDate(string $build)
 * @method void checkForPatchBotTokenMissing(string $build, string $connection)
 * @method void checkForPatchCommittedStateUpToDate(string $build, ?string $lastImportedBuild)
 * @method void checkForPatchCommittedStateUnreadable(string $error)
 * @method void checkForPatchIssueAlreadyOpen(string $build, int $issueNumber)
 * @method void checkForPatchIssueFiled(string $build, ?string $previousBuild, int $issueNumber)
 * @method void checkForPatchGithubRequestFailed(string $error)
 * @method void checkForPatchEnd()
 */
#[LogEvent('checkForPatchStart')]
#[LogEvent('checkForPatchUnknownBuild', Level::Warning)]
#[LogEvent('checkForPatchUpToDate', Level::Info)]
#[LogEvent('checkForPatchBotTokenMissing', Level::Error)]
#[LogEvent('checkForPatchCommittedStateUpToDate', Level::Info)]
#[LogEvent('checkForPatchCommittedStateUnreadable', Level::Warning)]
#[LogEvent('checkForPatchIssueAlreadyOpen', Level::Info)]
#[LogEvent('checkForPatchIssueFiled', Level::Info)]
#[LogEvent('checkForPatchGithubRequestFailed', Level::Error)]
#[LogEvent('checkForPatchEnd')]
interface SpellDescriptionPatchCheckServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
