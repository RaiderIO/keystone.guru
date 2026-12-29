<?php

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Faction;
use App\Models\UserCharacter;
use Illuminate\Support\Collection;

/**
 * @var DungeonRoute                                  $model
 * @var Collection<int, CharacterClass>               $classes
 * @var Collection<int, CharacterClassSpecialization> $specializations
 * @var Collection<int, CharacterRace>                $racesClasses
 * @var Collection<int, Faction>                      $allFactions
 * @var Collection<int, UserCharacter>                $userCharacters
 * @var string                                        $idPrefix         See common.forms.createroute.
 * @var DungeonRoute|null                             $dungeonroute
 * @var string|null                                   $collapseSelector The collapse this form is in; its defaults load once it opens.
 */

$idPrefix ??= '';
$factions ??= $allFactions;
// A page can hold two route forms (route settings and the lazily loaded create route modal)
$compositionRootId = sprintf('%scomposition', $idPrefix);

$characters = $userCharacters->map(static fn(UserCharacter $userCharacter): array => [
    'id'                 => $userCharacter->id,
    'name'               => $userCharacter->name,
    'level'              => $userCharacter->level,
    'realm'              => $userCharacter->realm_name,
    'region'             => $userCharacter->gameServerRegion->name,
    'character_class_id' => $userCharacter->character_class_id,
    'character_race_id'  => $userCharacter->character_race_id,
])->values();

// The party of the route, or what was submitted when the form did not validate
$defaults = null;
if (isset($dungeonroute)) {
    $partySlots = $dungeonroute->getPartySlots();
    $defaults   = [
        'faction'         => (string)$dungeonroute->faction_id,
        'classes'         => $partySlots->map(static fn(array $slot): array => ['id' => $slot['class']->id ?? 0]),
        'specializations' => $partySlots->map(static fn(array $slot): array => ['id' => $slot['specialization']->id ?? 0]),
        'races'           => $partySlots->map(static fn(array $slot): array => ['id' => $slot['race']->id ?? 0]),
    ];
} elseif (old('faction_id') !== null) {
    $toDefaults = static fn(string $key): array => array_map(static fn(mixed $id): array => ['id' => $id], array_values((array)old($key, [])));
    $defaults   = [
        'faction'         => old('faction_id'),
        'classes'         => $toDefaults('class'),
        'specializations' => $toDefaults('specialization'),
        'races'           => $toDefaults('race'),
    ];
}
?>
@include('common.general.inline', ['path' => 'common/group/composition', 'options' => [
    'rootSelector'         => sprintf('#%s', $compositionRootId),
    'factionSelector'      => sprintf('#%sfaction_id', $idPrefix),
    'undoSelector'         => sprintf('#%sreload_button', $idPrefix),
    'unspecifiedFactionId' => $factions->firstWhere('key', Faction::FACTION_UNSPECIFIED)->id,
    'factions'             => $factions,
    'classDetails'         => $classes,
    'specializations'      => $specializations,
    'races'                => $racesClasses,
    'characters'           => $characters,
    'defaults'             => $defaults,
    'collapseSelector'     => $collapseSelector ?? null,
]])

@section('head')
    @parent

    <style>
        @foreach($factions as $faction)
        .{{ strtolower($faction->key) }}                  {
            color: {{ $faction->color }};
            font-weight: bold;
        }
        @endforeach
    </style>
@endsection

<div id="{{ $compositionRootId }}">
    <div class="row">
        <div class="col-md-4 offset-md-4">
            <div class="mb-3">
                {{ html()->label(__('view_common.group.composition.faction'), sprintf('%sfaction_id', $idPrefix)) }}
                {{--array_combine because we want keys to be equal to values https://stackoverflow.com/questions/6175548/array-copy-values-to-keys-in-php--}}
                {{ html()->select('faction_id', $factions->pluck('name', 'id')->mapWithKeys(static fn(
                    string $name,
                    int    $id,
                ) => [$id => __($name)]), old('faction_id'))->id(sprintf('%sfaction_id', $idPrefix))->class('form-control selectpicker') }}
            </div>
        </div>
        @isset($dungeonroute)
            <div class="col-md-1">
                <div class="mb-3">
                    <button id="{{ $idPrefix }}reload_button" class="btn btn-warning">
                        <i class="fas fa-undo"></i> {{ __('view_common.group.composition.undo') }}
                    </button>
                </div>
            </div>
        @endisset
    </div>
    @if($characters->isNotEmpty())
        <p class="small mb-3">
            {{ __('view_common.group.composition.character_help') }}
            {{ __('view_common.group.composition.character_list_help') }}
        </p>
    @endif
    <div class="row">
        <?php for ($i = 1;
                   $i <= config('keystoneguru.party_size');
                   ++$i){ ?>
        <div class="col-md ps-1 pe-1">

            <div class="mb-3">
                {{ html()->label(sprintf(__('view_common.group.composition.party_member_nr'), $i), sprintf('%sclass_%d', $idPrefix, $i)) }}
                @if($characters->isNotEmpty())
                    @php($characterSelectId = sprintf('%s_character_%d', $compositionRootId, $i))
                    <label for="{{ $characterSelectId }}" class="visually-hidden">
                        {{ sprintf(__('view_common.group.composition.character_label'), $i) }}
                    </label>
                    <div class="mb-3">
                        {{-- Without a name, so it is not submitted. Tom Select gives the aria-label to its search field --}}
                        <select id="{{ $characterSelectId }}" data-live-search="true"
                                aria-label="{{ sprintf(__('view_common.group.composition.character_label'), $i) }}"
                                class="form-control selectpicker characterselect" data-id="{{ $i }}">

                        </select>
                    </div>
                @endif
                <select name="class[]" id="{{ $idPrefix }}class_{{ $i }}" class="form-control selectpicker classselect" data-id="{{$i}}">

                </select>
            </div>

            <div class="mb-3">
                <select data-live-search="true" name="specialization[]"
                        class="form-control selectpicker specializationselect" data-id="{{$i}}">

                </select>
            </div>

            <div class="mb-3">
                <select name="race[]" id="{{ $idPrefix }}race_{{ $i }}" class="form-control selectpicker raceselect" data-id="{{$i}}">

                </select>
            </div>
            @if($characters->isNotEmpty())
                <div class="characterselect_hint small mb-3" data-id="{{ $i }}" role="status"></div>
            @endif
        </div>
        <?php }
        ?>
    </div>
</div>
