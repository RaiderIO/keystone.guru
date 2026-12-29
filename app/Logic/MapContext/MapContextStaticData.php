<?php

namespace App\Logic\MapContext;

use App\Logic\Datatables\ColumnHandler\Spell\NameColumnHandler as SpellNameColumnHandler;
use App\Logic\MDT\Data\MDTMapTextSpells;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Faction;
use App\Models\GameVersion\GameVersion;
use App\Models\MapIconType;
use App\Models\PublishedState;
use App\Models\RaidMarker;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDispelType;
use App\Models\Spell\SpellMissType;
use App\Models\Spell\SpellSchool;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cache\Traits\RemembersToFile;
use App\Service\WagoTools\GameLocale;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Psr\SimpleCache\InvalidArgumentException;

/**
 * @implements Arrayable<string, mixed>
 */
class MapContextStaticData implements Arrayable
{
    use RemembersToFile;

    public function __construct(
        protected CacheServiceInterface $cacheService,
        protected string                $locale,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function toArray(): array
    {
        // Raise the number when the payload gets another shape: an entry of an earlier release lives on for a day
        $staticKey = sprintf('static_data_3_%s', $this->locale);

        $static = $this->rememberLocal($staticKey, 86400, function () use (
            $staticKey,
        ) {
            $gameLocale = GameLocale::forAppLocale($this->locale);

            $selectableSpells = SpellNameColumnHandler::joinNameTranslations(Spell::query(), $this->locale, config('app.fallback_locale'))
                ->where('selectable', true)
                ->when($gameLocale !== GameLocale::English, static fn(Builder $query) => $query->with([
                    'descriptionTranslations' => static fn(Relation $relation) => $relation->where('locale', $gameLocale->value),
                ]))
                ->selectRaw(sprintf('spells.*, %s as name', SpellNameColumnHandler::NAME_EXPRESSION))
                ->get()
                ->makeHidden([
                    'debuff',
                    'selectable',
                    'fetched_data_at',
                    'tooltip_data',
                ])
                // The `tooltip_data` accessor resolves through the application locale; this payload is
                // built for `$this->locale`, which `make:mapcontextstatic` varies within one process
                ->map(fn(Spell $spell): array => array_merge($spell->toArray(), [
                    'tooltip_data' => $spell->getTooltipData($this->locale),
                ]))
                ->all();

            $mapTextSpells    = $this->getMapTextSpells();
            $characterClasses = CharacterClass::all();
            $specializations  = CharacterClassSpecialization::query()->with('class')->get()->append('icon_url')->makeHidden('class');
            $mapIconTypes     = MapIconType::all()->keyBy('id');

            return $this->cacheService->remember($staticKey, static fn() => [
                'mapIconTypes'                      => $mapIconTypes->values(),
                'unknownMapIconType'                => $mapIconTypes->get(MapIconType::ALL[MapIconType::MAP_ICON_TYPE_UNKNOWN]),
                'awakenedObeliskGatewayMapIconType' => $mapIconTypes->get(MapIconType::ALL[MapIconType::MAP_ICON_TYPE_GATEWAY]),
                'classColors'                       => $characterClasses->pluck('color'),
                'characterClasses'                  => $characterClasses,
                'characterClassSpecializations'     => $specializations,
                'raidMarkers'                       => RaidMarker::all(),
                'factions'                          => Faction::where('key', '<>', Faction::FACTION_UNSPECIFIED)->get(),
                'publishStates'                     => PublishedState::all(),
                'gameVersions'                      => GameVersion::all(),
                'selectableSpells'                  => $selectableSpells,
                'mapTextSpells'                     => $mapTextSpells,
                'spellSchools'                      => SpellSchool::slugsByBit(),
                'spellMissTypes'                    => SpellMissType::slugsByBit(),
                'spellDispelTypes'                  => SpellDispelType::values(),
                'bloodlustySpellIds'                => KnownSpell::BLOODLUSTY_SPELLS,
            ], config('keystoneguru.cache.static_data.ttl'));
        });

        return [
            'static' => $static,
        ];
    }

    /**
     * The spells an author can put in a text on the map. Not all of them are in our database, and those that are would be
     * too much to load whole: a map only needs their icon.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getMapTextSpells(): array
    {
        $names = SpellNameColumnHandler::joinNameTranslations(Spell::query(), $this->locale, config('app.fallback_locale'))
            ->whereIn('spells.id', array_merge(...array_map(array_keys(...), array_values(MDTMapTextSpells::ALL))))
            ->selectRaw(sprintf('spells.id, %s as name', SpellNameColumnHandler::NAME_EXPRESSION))
            ->toBase()
            ->pluck('name', 'id');

        $mapTextSpells = [];
        foreach (MDTMapTextSpells::ALL as $category => $spells) {
            foreach ($spells as $spellId => [$englishName, $class, $iconName]) {
                $name = $names->get($spellId) ?: $englishName;

                $mapTextSpells[] = [
                    'id'   => $spellId,
                    'name' => $name,
                    ...($name === $englishName ? [] : ['english_name' => $englishName]),
                    'category' => $category,
                    'class'    => $class,
                    'icon_url' => ksgAssetImage(sprintf('spells/%s.jpg', $iconName)),
                ];
            }
        }

        return $mapTextSpells;
    }
}
