<?php

namespace App\Service\AffixGroup\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Exception;
use Monolog\Level;

/**
 * @method void parseTierListUnknownAffixGroup(?string $affixGroupString)
 * @method void parseTierListInvalidLastUpdated(Exception $exception, string $lastUpdated)
 * @method void parseTierListParseTierStart(string $affixGroupString, string $tier, int $count)
 * @method void parseTierListUnknownDungeon(string $dungeonName)
 * @method void parseTierListSavedDungeonTier(string $dungeonName, string $tier)
 * @method void parseTierListParseTierEnd()
 * @method void parseTierListSave(bool $result)
 * @method void parseTierListDataNotUpdatedYet()
 * @method void getAffixGroupByStringUnknownAffixes(string $unknownAffixes)
 * @method void getAffixGroupByStringNoAffixes(string $affixString)
 * @method void getAffixGroupByStringNoMatchingAffixGroup(string $affixString)
 * @method void getAffixGroupByStringAmbiguousAffixes(string $affixString, string $matchingAffixes)
 */
#[LogEvent('parseTierListUnknownAffixGroup', Level::Error)]
#[LogEvent('parseTierListInvalidLastUpdated', Level::Error)]
#[LogEvent('parseTierListParseTierStart')]
#[LogEvent('parseTierListUnknownDungeon', Level::Error)]
#[LogEvent('parseTierListSavedDungeonTier', Level::Debug)]
#[LogEvent('parseTierListParseTierEnd')]
#[LogEvent('parseTierListSave', Level::Debug)]
#[LogEvent('parseTierListDataNotUpdatedYet', Level::Info)]
#[LogEvent('getAffixGroupByStringUnknownAffixes', Level::Error)]
#[LogEvent('getAffixGroupByStringNoAffixes', Level::Error)]
#[LogEvent('getAffixGroupByStringNoMatchingAffixGroup', Level::Error)]
#[LogEvent('getAffixGroupByStringAmbiguousAffixes', Level::Error)]
interface AffixGroupEaseTierServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
