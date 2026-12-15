<?php

namespace Tests\Fixtures\Traits;

use App\Models\GameVersion\GameVersion;
use Illuminate\Support\Facades\URL;

/**
 * Compendium routes carry a {gameVersion}; the page middleware defaults it for URLs generated during a request, this
 * does the same for the URLs a test generates itself.
 */
trait GeneratesRetailCompendiumUrls
{
    /**
     * Laravel's TestCase calls setUp<TraitName>() after booting the application.
     */
    protected function setUpGeneratesRetailCompendiumUrls(): void
    {
        URL::defaults(['gameVersion' => GameVersion::GAME_VERSION_RETAIL]);
    }
}
