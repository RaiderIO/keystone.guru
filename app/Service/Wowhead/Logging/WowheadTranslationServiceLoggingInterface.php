<?php

namespace App\Service\Wowhead\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getDungeonNamesStart()
 * @method void getDungeonNamesLocaleStart(string $locale)
 * @method void getDungeonNamesWowheadUrl(string $url)
 * @method void getDungeonNamesSetDungeonName(string $dungeon, string $localizedName)
 * @method void getDungeonNamesInvalidJson()
 * @method void getDungeonNamesMalformedHtml()
 * @method void getDungeonNamesElementNotFound()
 * @method void getDungeonNamesLocaleEnd()
 * @method void getDungeonNamesEnd()
 */
#[LogEvent('getDungeonNamesStart')]
#[LogEvent('getDungeonNamesLocaleStart')]
#[LogEvent('getDungeonNamesWowheadUrl', Level::Info)]
#[LogEvent('getDungeonNamesSetDungeonName', Level::Debug)]
#[LogEvent('getDungeonNamesInvalidJson', Level::Error)]
#[LogEvent('getDungeonNamesMalformedHtml', Level::Error)]
#[LogEvent('getDungeonNamesElementNotFound', Level::Error)]
#[LogEvent('getDungeonNamesLocaleEnd')]
#[LogEvent('getDungeonNamesEnd')]
interface WowheadTranslationServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
