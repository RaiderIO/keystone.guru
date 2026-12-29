<?php

use App\Models\GameVersion\GameVersion;
use App\Models\Spell\Spell;
use Illuminate\Support\Facades\URL;

/**
 * @var Spell $spell
 * @var int   $size
 */
$size ??= 20;
$tooltipData = $spell->tooltip_data;
// Outside a Compendium page no game version is set for its links; Retail is the version whose Compendium they open
$compendiumGameVersionKey = URL::getDefaultParameters()['gameVersion'] ?? GameVersion::GAME_VERSION_RETAIL;
?>
{{-- Our own tooltip when we rendered a description for this spell, Wowhead's when we could not (#3951).
     The format and its values go across rather than the finished sentence, so the numbers can be
     rescaled in the browser once a key level selector exists. --}}
<a href="{{ route('spell.compendium.show', ['gameVersion' => $compendiumGameVersionKey, 'spell' => $spell]) }}"
   @if($tooltipData !== null) data-spell-tooltip="{{ json_encode($tooltipData) }}"
   @else data-wowhead="{{ $spell->wowhead_tooltip_data }}" data-wh-iconize-link="false" @endif><img src="{{ $spell->icon_url }}"
         width="{{ $size }}" height="{{ $size }}"
         class="me-1" loading="lazy" alt=""/>{{ $spell->getTranslatedName() }}</a>
