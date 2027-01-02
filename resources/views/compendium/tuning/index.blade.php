<?php

use App\Models\Dungeon;
use App\Models\Spell\SpellTuningBuild;
use App\Models\Spell\SpellTuningChange;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * @var Dungeon|null                                                                                     $contextDungeon      null on the unscoped page
 * @var LengthAwarePaginator<int, SpellTuningBuild>                                                    $builds
 * @var array<string, Collection<int, SpellTuningChange>>                                                $changesByBuild      keyed by to_build
 * @var Collection<int, Dungeon>                                                                         $gameVersionDungeons
 */

$title = $contextDungeon === null
    ? __('view_compendium.tuning.index.title')
    : __('view_compendium.tuning.index.title_dungeon', ['dungeon' => __($contextDungeon->name)]);
?>
@extends('layouts.sitepage', [
    'breadcrumbs'         => $contextDungeon === null ? 'compendium.tuning.index' : 'compendium.tuning',
    'breadcrumbsParams'   => $contextDungeon === null ? [] : [$contextDungeon],
    'title'               => $title,
    'dungeonContextLinks' => $gameVersionDungeons->mapWithKeys(fn (Dungeon $dungeon) => [
        $dungeon->key => route('compendium.tuning', ['dungeon' => $dungeon])
    ]),
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $title,
        'description' => $contextDungeon === null
            ? __('view_compendium.tuning.index.linkpreview_description')
            : __('view_compendium.tuning.index.linkpreview_description_dungeon', ['dungeon' => __($contextDungeon->name)]),
        'descriptionIsComplete' => true,
        'image' => $contextDungeon?->getLinkPreviewImageUrl(),
    ])
@endsection

@section('scripts')
    @parent

    <script type="text/javascript">
        $(function () {
            if (typeof $WowheadPower !== 'undefined') {
                $WowheadPower.refreshLinks();
            }
        });
    </script>
@endsection

@section('header-title')
    @if($contextDungeon === null)
        {{ __('view_compendium.tuning.index.header') }}
    @else
        {{ __('view_compendium.tuning.index.header_dungeon', ['dungeon' => __($contextDungeon->name)]) }}
    @endif
@endsection

@section('content')
    <p class="text-muted">{{ __('view_compendium.tuning.index.intro') }}</p>

    <div class="compendium_toolbar mb-3">
        @if($contextDungeon === null)
            <span class="compendium_chip">
                <i class="fas fa-globe" aria-hidden="true"></i> {{ __('view_compendium.tuning.index.all_dungeons') }}
            </span>
        @else
            <a href="{{ route('compendium.tuning.index') }}" class="btn btn-sm btn-secondary">
                <i class="fas fa-globe" aria-hidden="true"></i> {{ __('view_compendium.tuning.index.show_all_dungeons') }}
            </a>
        @endif
    </div>

    @if($builds->isEmpty())
        <p class="text-muted">{{ __('view_compendium.tuning.index.empty') }}</p>
    @else
        @foreach($builds->items() as $build)
            @php($spellCount = $changesByBuild[$build->to_build]->unique('spell_id')->count())
            <div class="compendium_record_section">
                <div class="compendium_record_label">
                    {{-- h5: one step below the sitepage layout's h4 page title, so builds are jump targets --}}
                    <h5 class="compendium_tuning_build_heading">{{ __('view_compendium.tuning.index.build_title', ['build' => $build->to_build]) }}</h5>
                    @if($build->to_build_released_at !== null)
                        <div class="compendium_record_label_sub">
                            @include('compendium.sections.tuning_build_released_at', ['releasedAt' => $build->to_build_released_at])
                        </div>
                    @endif
                    <div class="compendium_record_label_sub">
                        {{ __('view_compendium.tuning.index.build_subtitle', ['from' => $build->from_build]) }}
                        &middot;
                        {{ trans_choice('view_compendium.tuning.index.changed_spells', $spellCount, ['count' => $spellCount]) }}
                    </div>
                </div>
                <div>
                    @include('compendium.sections.tuning_change_list', [
                        'changes'          => $changesByBuild[$build->to_build],
                        'emptyKey'         => $contextDungeon === null ? 'view_compendium.tuning.index.build_no_changes' : 'view_compendium.tuning.index.build_no_changes_dungeon',
                        'showSpellSubject' => true,
                        'showDungeons'     => $contextDungeon === null,
                    ])
                </div>
            </div>
        @endforeach

        {{ $builds->links() }}
    @endif
@endsection
