<?php

namespace App\Service\Spell\Cooldown\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void importCooldownsStart(string $product, string $build, int $gameVersionId)
 * @method void importCooldownsEnd()
 * @method void importCooldownsUnknownBuild(string $product)
 * @method void importCooldownsNoSpellsFound(string $product, string $build)
 * @method void importSpecializationsTableUnavailable(string $build, string $message)
 * @method void fillGapsFromWowheadNoCooldown(int $spellId)
 * @method void fillGapsFromWowheadFilled(int $spellId, int $cooldownMs, ?int $charges)
 */
#[LogEvent('importCooldownsStart')]
#[LogEvent('importCooldownsEnd')]
#[LogEvent('importCooldownsUnknownBuild', Level::Error)]
#[LogEvent('importCooldownsNoSpellsFound', Level::Error)]
#[LogEvent('importSpecializationsTableUnavailable', Level::Warning)]
#[LogEvent('fillGapsFromWowheadNoCooldown', Level::Debug)]
#[LogEvent('fillGapsFromWowheadFilled', Level::Info)]
interface SpellCooldownImportServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
