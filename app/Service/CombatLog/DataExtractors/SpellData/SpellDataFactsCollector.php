<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

use App\Models\CombatLog\SpellProperty;
use App\Models\Spell\SpellMissType;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFactsCollector;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Spell;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraBase;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraBroken;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraBrokenSpell;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Interrupt;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Missed\MissedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Summon;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\Guid\Guid;
use Wotuu\WowCombatLog\Guid\Player;

/**
 * The SpellData facts of one combat log file, line by line, from plain data alone: the spells real (not summoned,
 * not pet) NPCs cast on players or buff other NPCs with, and the NPC spells players interrupt.
 */
final class SpellDataFactsCollector
{
    /** @var array<int, true> */
    private readonly array $blockedSpellIds;

    /** @var array<int, true> NPC ids a SUMMON named in this file so far */
    private array $summonedNpcIds = [];

    /** @var array<int, array{name: string, schools_mask: int, spell_id: int}> */
    private array $spells = [];

    /** @var array<int, array{schools_mask: int, spell_id: int}> */
    private array $schoolsMaskRepairs = [];

    /** @var array<string, array{dungeon_id: int, spell_id: int}> */
    private array $spellDungeonCandidates = [];

    /** @var array<string, array{dungeon_id: int, npc_id: int, spell_id: int}> */
    private array $npcSpellCandidates = [];

    /** @var array<string, array{property: string, spell_id: int}> */
    private array $spellProperties = [];

    /**
     * @param list<int> $blockedSpellIds spells whose casts are left out
     */
    public function __construct(array $blockedSpellIds)
    {
        $this->blockedSpellIds = array_fill_keys($blockedSpellIds, true);
    }

    public function extract(int $dungeonId, BaseEvent $parsedEvent): void
    {
        if (!($parsedEvent instanceof CombatLogEvent)) {
            return;
        }

        $prefix = $parsedEvent->getPrefix();
        if (!($prefix instanceof Spell)) {
            return;
        }

        $suffix      = $parsedEvent->getSuffix();
        $genericData = $parsedEvent->getGenericData();

        if ($suffix instanceof Summon) {
            $summonedGuid = $genericData->getDestGuid();
            if ($summonedGuid instanceof Creature) {
                $this->summonedNpcIds[$summonedGuid->getId()] = true;
            }

            return;
        }

        if (isset($this->blockedSpellIds[$prefix->getSpellId()])) {
            return;
        }

        // Most Spell-prefixed lines are player-sourced, and only a creature GUID string can make the source an NPC
        $sourceGuid  = null;
        $sourceIsNpc = false;
        if (Guid::isCreatureGuidString($genericData->getSourceGuidRaw())) {
            $sourceGuid  = $genericData->getSourceGuid();
            $sourceIsNpc = $sourceGuid instanceof Creature &&
                $sourceGuid->getUnitType() === Creature::CREATURE_UNIT_TYPE_CREATURE;
        }

        $destGuid  = null;
        $destIsNpc = false;
        if ($sourceIsNpc || $suffix instanceof Interrupt) {
            $destGuid  = $genericData->getDestGuid();
            $destIsNpc = $destGuid instanceof Creature &&
                $destGuid->getUnitType() === Creature::CREATURE_UNIT_TYPE_CREATURE;
        }

        // A buff an NPC casts on another NPC is its own spell; a debuff on an NPC is not (a player's Blinding Sleet
        // makes the NPC cast it on its allies). An aura the NPC broke is not one it cast.
        if ($sourceGuid instanceof Creature &&
            $sourceIsNpc &&
            !isset($this->summonedNpcIds[$sourceGuid->getId()]) &&
            (($destIsNpc && $suffix instanceof AuraAppliedInterface && $suffix->getAuraType() === AuraBase::AURA_TYPE_BUFF) ||
                $destGuid instanceof Player) &&
            !($suffix instanceof AuraBrokenSpell) &&
            !($suffix instanceof AuraBroken)) {
            $spellId = $prefix->getSpellId();
            $this->sightSpell($spellId, $prefix->getSpellName(), $prefix->getSpellSchoolMask());

            if ($suffix instanceof AuraAppliedInterface) {
                if ($suffix->getAuraType() === AuraBase::AURA_TYPE_BUFF && $destIsNpc) {
                    $this->observeProperty($spellId, SpellProperty::Aura);
                } elseif ($suffix->getAuraType() === AuraBase::AURA_TYPE_DEBUFF && $destGuid instanceof Player) {
                    $this->observeProperty($spellId, SpellProperty::Debuff);
                }
            }

            if ($suffix instanceof MissedInterface) {
                $missType = SpellMissType::tryFromGuid($suffix->getMissType());
                if ($missType !== null) {
                    $this->observeProperty($spellId, SpellProperty::fromMissTypeBit($missType->value));
                }
            }

            $this->spellDungeonCandidates[sprintf('%d-%d', $dungeonId, $spellId)] ??= [
                'dungeon_id' => $dungeonId,
                'spell_id'   => $spellId,
            ];

            $this->npcSpellCandidates[sprintf('%d-%d', $sourceGuid->getId(), $spellId)] ??= [
                'dungeon_id' => $dungeonId,
                'npc_id'     => $sourceGuid->getId(),
                'spell_id'   => $spellId,
            ];
        }

        if ($suffix instanceof Interrupt &&
            ($sourceGuid ??= $genericData->getSourceGuid()) instanceof Player &&
            $destIsNpc &&
            !isset($this->summonedNpcIds[$destGuid->getId()]) &&
            !isset($this->blockedSpellIds[$suffix->getExtraSpellId()])) {
            $this->sightSpell($suffix->getExtraSpellId(), $suffix->getExtraSpellName(), $suffix->getExtraSchool());
            $this->observeProperty($suffix->getExtraSpellId(), SpellProperty::MissInterrupt);
        }
    }

    /**
     * The facts so far; the collector starts over for the next file.
     */
    public function finish(): SpellDataFacts
    {
        $facts = new SpellDataFacts(
            array_values($this->spells),
            array_values($this->schoolsMaskRepairs),
            array_values($this->spellDungeonCandidates),
            array_values($this->npcSpellCandidates),
            array_values($this->spellProperties),
        );

        $this->summonedNpcIds         = [];
        $this->spells                 = [];
        $this->schoolsMaskRepairs     = [];
        $this->spellDungeonCandidates = [];
        $this->npcSpellCandidates     = [];
        $this->spellProperties        = [];

        return $facts;
    }

    private function sightSpell(int $spellId, string $name, int $schoolsMask): void
    {
        $this->spells[$spellId] ??= [
            'name'         => CreateMissingNpcFactsCollector::toValidUtf8($name),
            'schools_mask' => $schoolsMask,
            'spell_id'     => $spellId,
        ];

        // Spells that legitimately have no school log 0x0; any other school repairs one the database lacks
        if ($schoolsMask !== 0) {
            $this->schoolsMaskRepairs[$spellId] ??= [
                'schools_mask' => $schoolsMask,
                'spell_id'     => $spellId,
            ];
        }
    }

    private function observeProperty(int $spellId, SpellProperty $property): void
    {
        $this->spellProperties[sprintf('%d-%s', $spellId, $property->value)] ??= [
            'property' => $property->value,
            'spell_id' => $spellId,
        ];
    }
}
