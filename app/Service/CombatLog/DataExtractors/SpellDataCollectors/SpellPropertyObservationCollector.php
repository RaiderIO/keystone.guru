<?php

namespace App\Service\CombatLog\DataExtractors\SpellDataCollectors;

use App;
use App\Models\CombatLog\SpellProperty;
use App\Models\Spell\Spell as SpellModel;
use App\Models\Spell\SpellMissType;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Spell;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraBase;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Missed\MissedInterface;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\Guid\Player;

class SpellPropertyObservationCollector implements SpellDataCollectorInterface
{
    /**
     * All (spell_id, property) pairs observed this session — batch-upserted in afterCollect.
     *
     * @var Collection<string, array{spell_id: int, property: SpellProperty}>
     */
    private Collection $pendingPropertyObservations;

    private ?string $currentCombatLogFilePath = null;

    /** Shared with the other writers of the observation table when injected - whoever injected it flushes it. */
    private readonly SpellPropertyObservationBuffer $observationBuffer;

    private readonly bool $flushesObservationBuffer;

    private readonly CombatLogActivityEventServiceInterface $activityEventService;

    /**
     * @param Collection<int, SpellModel> $allSpells
     */
    public function __construct(
        private readonly Collection     $allSpells,
        ?SpellPropertyObservationBuffer $sharedObservationBuffer = null,
    ) {
        $this->pendingPropertyObservations = collect();
        $this->observationBuffer           = $sharedObservationBuffer ?? new SpellPropertyObservationBuffer();
        $this->flushesObservationBuffer    = $sharedObservationBuffer === null;
        $this->activityEventService        = App::make(CombatLogActivityEventServiceInterface::class);
    }

    public function beforeCollect(string $combatLogFilePath): void
    {
        $this->currentCombatLogFilePath = $combatLogFilePath;
    }

    public function collectFromEvent(CombatLogEvent $parsedEvent, Spell $prefix): void
    {
        $spellId  = $prefix->getSpellId();
        $suffix   = $parsedEvent->getSuffix();
        $destGuid = $parsedEvent->getGenericData()->getDestGuid();

        $properties = [];

        if ($suffix instanceof AuraAppliedInterface) {
            if ($suffix->getAuraType() === AuraBase::AURA_TYPE_BUFF &&
                $destGuid instanceof Creature &&
                $destGuid->getUnitType() === Creature::CREATURE_UNIT_TYPE_CREATURE) {
                $properties[] = SpellProperty::Aura;
            } elseif ($suffix->getAuraType() === AuraBase::AURA_TYPE_DEBUFF && $destGuid instanceof Player) {
                $properties[] = SpellProperty::Debuff;
            }
        }

        if ($suffix instanceof MissedInterface) {
            $missType = SpellMissType::tryFromGuid($suffix->getMissType());
            if ($missType !== null) {
                $properties[] = SpellProperty::fromMissTypeBit($missType->value);
            }
        }

        foreach ($properties as $property) {
            $this->queueObservation($spellId, $property);
        }
    }

    public function collectInterrupt(int $spellId): void
    {
        $this->queueObservation($spellId, SpellProperty::MissInterrupt);
    }

    public function afterCollect(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        if ($this->pendingPropertyObservations->isNotEmpty()) {
            foreach ($this->pendingPropertyObservations as $observation) {
                $this->observationBuffer->queue($observation['spell_id'], $observation['property'], $this->currentCombatLogFilePath ?? '');
            }

            $observations  = $this->pendingPropertyObservations;
            $combatLogPath = $this->currentCombatLogFilePath;
            $this->observationBuffer->afterFlush(fn(Carbon $observedOn) => $this->applyPropertyObservations($result, $observations, $combatLogPath, $observedOn));

            if ($this->flushesObservationBuffer) {
                $this->observationBuffer->flush();
            }
        }

        $this->pendingPropertyObservations = collect();
        $this->currentCombatLogFilePath    = null;
    }

    /**
     * Runs once the observations are written, so the staleness sweep never sees a property without its observation.
     *
     * @param Collection<string, array{spell_id: int, property: SpellProperty}> $observations
     */
    private function applyPropertyObservations(ExtractedDataResult $result, Collection $observations, ?string $combatLogPath, Carbon $observedOn): void
    {
        foreach ($this->withoutAlreadyRecordedProperties($observations) as $observation) {
            /** @var SpellModel|null $spell */
            $spell = $this->allSpells->get($observation['spell_id']);
            // The write itself decides whether this is a new fact - see Spell::recordCombatLogProperty(). A
            // check against the in-memory catalog cannot: it may predate another worker's write by up to the
            // catalog TTL, which had every job in that window emit the same PropertyChanged again
            if ($spell === null || !$spell->recordCombatLogProperty($observation['property'])) {
                continue;
            }

            $result->updatedSpell();

            $this->activityEventService->recordSpellPropertyAdded($observation['spell_id'], $observation['property'], $combatLogPath, $result->getGameVersionId(), $observedOn);
        }
    }

    /**
     * Drops the observations whose property the database already holds, read fresh in one query, so only the
     * candidates for a new fact reach the conditional write in Spell::recordCombatLogProperty(). The write keeps
     * deciding for those, so a property another worker records in between still emits no second event.
     *
     * @param  Collection<string, array{spell_id: int, property: SpellProperty}> $observations
     * @return Collection<string, array{spell_id: int, property: SpellProperty}>
     */
    private function withoutAlreadyRecordedProperties(Collection $observations): Collection
    {
        $columns = $observations
            ->map(static fn(array $observation) => $observation['property']->column())
            ->unique()
            ->values()
            ->all();

        $currentRowsBySpellId = SpellModel::query()
            ->toBase()
            ->whereIn('id', $observations->pluck('spell_id')->unique()->values())
            ->get(['id', ...$columns])
            ->keyBy('id');

        return $observations->filter(static function (array $observation) use ($currentRowsBySpellId): bool {
            $currentRow = $currentRowsBySpellId->get($observation['spell_id']);
            if ($currentRow === null) {
                return false;
            }

            $currentValue = $currentRow->{$observation['property']->column()};
            $bit          = $observation['property']->maskBit();

            return $bit === null
                ? !(bool)$currentValue
                : ((int)$currentValue & $bit) === 0;
        });
    }

    private function queueObservation(int $spellId, SpellProperty $property): void
    {
        $dedupKey = sprintf('%d-%s', $spellId, $property->value);
        if (!$this->pendingPropertyObservations->has($dedupKey)) {
            $this->pendingPropertyObservations->put($dedupKey, [
                'spell_id' => $spellId,
                'property' => $property,
            ]);
        }
    }
}
