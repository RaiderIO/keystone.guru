<?php

namespace App\Console\Commands\Localization\Spell;

use App\Console\Commands\Localization\BaseSyncCommand;
use App\Console\Commands\Localization\Traits\ExportsTranslations;
use App\Models\GameVersion\GameVersion;
use App\Service\Wowhead\WowheadTranslationServiceInterface;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;

class SyncSpellNames extends BaseSyncCommand
{
    use ExportsTranslations;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'localization:syncspellnames {gameVersion}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetches the names of all spells from Wowhead and updates the localizations.';

    /**
     * Execute the console command.
     *
     *
     * @throws Exception
     */
    public function handle(WowheadTranslationServiceInterface $wowheadTranslationService): void
    {
        $gameVersionKey = $this->argument('gameVersion');
        $gameVersion    = GameVersion::where('key', $gameVersionKey)->firstOrFail();

        $spellNamesByLocale = $wowheadTranslationService->getSpellNames($gameVersion);

        foreach ($spellNamesByLocale as $locale => $spellNames) {
            /** @var Collection<int, string> $spellNames */
            // Get the existing spell names from the localization file and merge with the fetched names
            // Without $fallback = false the translator fills this locale's missing names from its AI locale
            $existingSpellNames = Lang::get('spells', [], $locale, false);
            if (!is_array($existingSpellNames) || empty($existingSpellNames)) {
                $existingSpellNames = [];
            }

            // Get the keys that are present in the existing array
            // And then merge the new names with the existing ones, updating them
            $newSpellNames = array_replace(
                $existingSpellNames,
                array_intersect_key($spellNames->toArray(), $existingSpellNames),
            );

            ksort($newSpellNames);
            $this->exportTranslations($locale, 'spells.php', $newSpellNames);

            if ($this->hasAILanguage($locale)) {
                $this->exportTranslations(sprintf('%s_ai', $locale), 'spells.php', $newSpellNames);
            }
        }
    }
}
