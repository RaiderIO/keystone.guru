<?php

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Spell\Spell;

/**
 * @var Npc $npc
 */

$name     = __($npc->name);
$dungeons = $npc->dungeons;

// Two versions of one dungeon, such as Naxxramas, share a name
$dungeonNames = $dungeons->map(static fn(Dungeon $dungeon) => __($dungeon->name))->unique()->values();

$intro = $dungeons->isEmpty()
    ? __('view_compendium.npc.sections.linkpreview.no_dungeon', ['name' => $name])
    : __(sprintf(
        'view_compendium.npc.sections.linkpreview.classification.%s',
        $npc->classification->key ?? NpcClassification::NPC_CLASSIFICATION_NORMAL,
    ), [
        'name'     => $name,
        'dungeons' => trans_choice('view_compendium.sections.linkpreview.dungeons', $dungeonNames->count(), [
            'first'  => $dungeonNames->first(),
            'second' => $dungeonNames->last(),
            'others' => $dungeonNames->count() - 1,
        ]),
    ]);

$spellNames = $npc->spells->map(static fn(Spell $spell) => $spell->getTranslatedName())->filter()->unique()->values();

$details = match (true) {
    $spellNames->isNotEmpty() => trans_choice('view_compendium.npc.sections.linkpreview.spells', $spellNames->count(), [
        'first'  => $spellNames->get(0),
        'second' => $spellNames->get(1),
    ]),
    $npc->characteristics->isNotEmpty() => __('view_compendium.npc.sections.linkpreview.no_spells'),
    default                             => __('view_compendium.npc.sections.linkpreview.no_spells_no_characteristics'),
};
?>
@include('common.general.linkpreview', [
    'title' => __('view_compendium.npc.show.title', ['name' => $name]),
    'description' => sprintf('%s %s', $intro, $details),
    'descriptionIsComplete' => true,
    'image' => $dungeons->first()?->getLinkPreviewImageUrl(),
])
