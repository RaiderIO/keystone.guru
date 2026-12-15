<?php

namespace App\Service\Spell\Description\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void importDescriptionsStart(string $product, string $build, int $gameVersionId)
 * @method void importDescriptionsEnd()
 * @method void importDescriptionsUnknownBuild(string $product)
 * @method void importDescriptionsNoDescriptionsFound(string $product, string $build)
 * @method void persistPvpTalentFlagsTableUnavailable(string $build, string $message)
 * @method void persistPvpTalentFlagsNoRows(string $build)
 * @method void persistPvpTalentFlagsDone(string $build, int $pvpTalentSpellCount, int $flaggedCount, int $unflaggedCount)
 * @method void importTranslationsLocaleEmpty(string $locale)
 */
#[LogEvent('importDescriptionsStart')]
#[LogEvent('importDescriptionsEnd')]
#[LogEvent('importDescriptionsUnknownBuild', Level::Error)]
#[LogEvent('importDescriptionsNoDescriptionsFound', Level::Error)]
#[LogEvent('persistPvpTalentFlagsTableUnavailable', Level::Warning)]
#[LogEvent('persistPvpTalentFlagsNoRows', Level::Warning)]
#[LogEvent('persistPvpTalentFlagsDone', Level::Info)]
#[LogEvent('importTranslationsLocaleEmpty', Level::Error)]
interface SpellDescriptionImportServiceLoggingInterface extends EventStructuredLoggingInterface
{
    public function importTranslationsLocaleStart(string $locale): void;
}
