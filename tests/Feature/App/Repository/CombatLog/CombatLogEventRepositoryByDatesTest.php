<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\SpellProperty;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellEventRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Compendium')]
#[Group(Tier::FULL)]
final class CombatLogEventRepositoryByDatesTest extends PublicTestCase
{
    private const array TEST_NPC_IDS   = [9995096, 9995097];
    private const array TEST_SPELL_IDS = [9995096, 9995097];

    /** The first and last second of 10 January, two subjects at the same moment, both neighbours, and 12 January. */
    private const array CREATED_AT = [
        '2000-01-09 23:59:59',
        '2000-01-10 00:00:00',
        '2000-01-10 23:59:59',
        '2000-01-10 23:59:59',
        '2000-01-11 00:00:00',
        '2000-01-12 08:00:00',
    ];

    #[Test]
    public function getByDates_givenNpcEventsAroundTheEdgesOfTheDays_returnsOnlyThoseDaysNewestFirst(): void
    {
        // Arrange
        $eventIds = [];

        try {
            foreach (self::CREATED_AT as $index => $createdAt) {
                $eventIds[] = CombatLogNpcEvent::query()->insertGetId([
                    'npc_id'      => self::TEST_NPC_IDS[$index % 2],
                    'event_type'  => CombatLogNpcEventType::CharacteristicAdded->value,
                    'model_class' => Characteristic::class,
                    'model_id'    => 1,
                    'created_at'  => $createdAt,
                ]);
            }

            // Act
            $events = app(CombatLogNpcEventRepositoryInterface::class)
                ->getByDates(collect(['2000-01-10', '2000-01-12']), collect(), collect(self::TEST_NPC_IDS));

            // Assert
            $this->assertSame([$eventIds[5], $eventIds[3], $eventIds[2], $eventIds[1]], $events->pluck('id')->all());
        } finally {
            CombatLogNpcEvent::query()->whereIn('id', $eventIds)->delete();
        }
    }

    #[Test]
    public function getByDates_givenSpellEventsAroundTheEdgesOfTheDays_returnsOnlyThoseDaysNewestFirst(): void
    {
        // Arrange
        $eventIds = [];

        try {
            foreach (self::CREATED_AT as $index => $createdAt) {
                $eventIds[] = CombatLogSpellEvent::query()->insertGetId([
                    'spell_id'   => self::TEST_SPELL_IDS[$index % 2],
                    'event_type' => CombatLogSpellEventType::PropertyChanged->value,
                    'property'   => SpellProperty::Aura->value,
                    'created_at' => $createdAt,
                ]);
            }

            // Act
            $events = app(CombatLogSpellEventRepositoryInterface::class)
                ->getByDates(collect(['2000-01-10', '2000-01-12']), collect(), collect(self::TEST_SPELL_IDS));

            // Assert
            $this->assertSame([$eventIds[5], $eventIds[3], $eventIds[2], $eventIds[1]], $events->pluck('id')->all());
        } finally {
            CombatLogSpellEvent::query()->whereIn('id', $eventIds)->delete();
        }
    }
}
