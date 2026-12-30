<?php

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellSchool;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @var Spell                $spell
 * @var Collection<int, Npc> $npcs
 */

$name    = $spell->getTranslatedName();
$schools = SpellSchool::maskToTranslatedString($spell->schools_mask);
$subject = $schools === '' ? $name : sprintf('%s (%s)', $name, $schools);

// A spell can have casters without being linked to a dungeon itself
$dungeons = $spell->dungeons->isNotEmpty()
    ? $spell->dungeons
    : $npcs->flatMap(static fn(Npc $npc) => $npc->dungeons)->unique('id')->values();

// Two versions of one dungeon, such as Naxxramas, share a name
$uniqueDungeonNames = $dungeons->map(static fn(Dungeon $dungeon) => __($dungeon->name))->unique()->values();
$dungeonNames       = $uniqueDungeonNames->isEmpty() ? null : trans_choice('view_compendium.sections.linkpreview.dungeons', $uniqueDungeonNames->count(), [
    'first'  => $uniqueDungeonNames->first(),
    'second' => $uniqueDungeonNames->last(),
    'others' => $uniqueDungeonNames->count() - 1,
]);

// Players look a spell up by the boss that casts it
$npcNames = $npcs->sortByDesc(static fn(Npc $npc) => $npc->isBoss())->map(static fn(Npc $npc) => __($npc->name))->unique()->values();
$casters  = $npcNames->isEmpty() ? null : trans_choice('view_compendium.spell.sections.linkpreview.casters', $npcNames->count(), [
    'first'  => $npcNames->first(),
    'second' => $npcNames->last(),
    'others' => $npcNames->count() - 1,
]);

$isClassSpell = !in_array($spell->category, [
    null,
    '',
    SpellCategory::Unknown->translationKey(),
    SpellCategory::General->translationKey(),
], true);
$className = $isClassSpell ? __($spell->category) : null;

$introKey = match (true) {
    $casters !== null && $dungeonNames !== null => 'cast_by_in',
    $casters !== null                           => 'cast_by',
    $isClassSpell                               => 'class_spell',
    $dungeonNames !== null                      => 'seen_in',
    default                                     => 'unknown',
};

$intro = __(sprintf('view_compendium.spell.sections.linkpreview.%s', $introKey), [
    'spell'    => $subject,
    'casters'  => $casters,
    'dungeons' => $dungeonNames,
    'class'    => is_string($className) ? $className : null,
]);

// What the spell does says more than what the page lists about it
$details = Str::squish((string)$spell->description) ?: __('view_compendium.spell.sections.linkpreview.details');
?>
@include('common.general.linkpreview', [
    'title' => __('view_compendium.spell.show.title', ['name' => $name]),
    'description' => Str::limit(sprintf('%s %s', $intro, $details), 300, '...', true),
    'descriptionIsComplete' => true,
    'image' => $dungeons->first()?->getLinkPreviewImageUrl(),
])
