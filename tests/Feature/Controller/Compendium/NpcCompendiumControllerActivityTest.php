<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\SpellProperty;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Compendium')]
#[Group(Tier::FULL)]
final class NpcCompendiumControllerActivityTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    use CreatesDungeon;

    private const int TEST_SPELL_ID = 9995098;

    private Dungeon $dungeon;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::findOrFail(1));

        // Clean up sentinel rows a previously aborted run may have left behind
        CombatLogSpellEvent::query()->where('spell_id', self::TEST_SPELL_ID)->delete();
        NpcSpell::query()->where('spell_id', self::TEST_SPELL_ID)->delete();
        Spell::query()->where('id', self::TEST_SPELL_ID)->delete();

        // Must be a dungeon of the CURRENT season - that is what the controller scopes to, and it
        // redirects away from anything else. Taking the highest season id instead breaks as soon as an
        // upcoming season is seeded ahead of its start date, which is exactly what happens every time a
        // new season's mapping is prepared in advance.
        $currentSeason = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($currentSeason);
        $this->dungeon = $currentSeason->dungeons()->firstOrFail();
    }

    #[Test]
    public function activityIndex_givenAdmin_redirectsToDungeon(): void
    {
        // Arrange - a context dungeon of the current season, so it is the one the index must bounce to
        $user              = User::findOrFail(1);
        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $this->dungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('compendium.activity.index'));

            // Assert
            $response->assertRedirect(route('compendium.activity', ['dungeon' => $this->dungeon]));
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function activity_givenDungeonOutsideCurrentSeason_redirectsToContextDungeon(): void
    {
        // Arrange - an active dungeon of no season at all, and a context dungeon of the current one
        $dungeonOutsideSeason = $this->createDungeon(['active' => true]);
        $user                 = User::findOrFail(1);
        $originalDungeonId    = $user->dungeon_id;
        $user->dungeon_id     = $this->dungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('compendium.activity', $dungeonOutsideSeason));

            // Assert
            $response->assertRedirect(route('compendium.activity', ['dungeon' => $this->dungeon]));
            $this->assertSame($this->dungeon->id, User::findOrFail(1)->dungeon_id);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function activity_givenAdmin_returnsOk(): void
    {
        // Act
        $response = $this->get(route('compendium.activity', $this->dungeon));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function activity_givenDungeonInUrl_makesItTheContextDungeon(): void
    {
        // Arrange - a context dungeon other than the one in the URL, so the URL is provably what wins
        $otherDungeon      = Dungeon::active()->where('id', '!=', $this->dungeon->id)->orderBy('id')->firstOrFail();
        $user              = User::findOrFail(1);
        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $otherDungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('compendium.activity', $this->dungeon));

            // Assert
            $response->assertOk();
            $this->assertSame($this->dungeon->id, User::findOrFail(1)->dungeon_id);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function activityDay_givenDungeonInUrl_leavesTheContextDungeonAlone(): void
    {
        // Arrange - unlike activity(), the day page does not validate its dungeon against the current
        // season, so it must not push one into the site-wide context either
        $otherDungeon      = Dungeon::active()->where('id', '!=', $this->dungeon->id)->orderBy('id')->firstOrFail();
        $user              = User::findOrFail(1);
        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $otherDungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('compendium.activity.day', [
                'dungeon' => $this->dungeon,
                'date'    => '2025-01-15',
            ]));

            // Assert
            $response->assertOk();
            $this->assertSame($otherDungeon->id, User::findOrFail(1)->dungeon_id);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function activity_givenNoAuth_returnsOk(): void
    {
        // Arrange
        $this->actingAsGuest();

        // Act
        $response = $this->get(route('compendium.activity', $this->dungeon));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function activityDay_givenValidDate_returnsOk(): void
    {
        // Act
        $response = $this->get(route('compendium.activity.day', ['dungeon' => $this->dungeon, 'date' => '2025-01-15']));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function activity_givenMoreEventsThanTheDayLimit_rendersCollapsedMoreLink(): void
    {
        // Arrange - 17 events on one day; the activity index caps each day at 15 rows. The index
        // paginates dates newest-first, so the date must sort ahead of any other data (local dev
        // DBs can hold demo events on recent dates) or the day under test never renders on page 1.
        $uniqueDate       = '2027-01-01';
        $npcId            = DB::table('npc_dungeons')->where('dungeon_id', $this->dungeon->id)->value('npc_id');
        $characteristicId = Characteristic::query()->orderBy('id')->value('id');

        // A previously aborted run's leftovers on this date would skew the overflow count
        CombatLogNpcEvent::query()->where('npc_id', $npcId)->whereDate('created_at', $uniqueDate)->delete();

        $eventIds = [];
        for ($i = 0; $i < 17; $i++) {
            // insert(), not create(): created_at is not fillable so create() silently drops it
            $eventIds[] = CombatLogNpcEvent::query()->insertGetId([
                'npc_id'      => $npcId,
                'event_type'  => CombatLogNpcEventType::CharacteristicAdded->value,
                'model_class' => Characteristic::class,
                'model_id'    => $characteristicId,
                'created_at'  => $uniqueDate . ' 12:00:00',
            ]);
        }

        try {
            // Act
            $response = $this->get(route('compendium.activity', $this->dungeon));

            // Assert - the two overflow rows collapse into a link to the day page
            $response->assertOk();
            $response->assertSee(__('view_compendium.event.more', ['count' => 2]));
            $response->assertSee(route('compendium.activity.day', ['dungeon' => $this->dungeon, 'date' => $uniqueDate]));
        } finally {
            CombatLogNpcEvent::query()->whereIn('id', $eventIds)->delete();
        }
    }

    #[Test]
    public function activity_givenEventsOnSeveralDays_queriesEachEventTableOnce(): void
    {
        // Arrange - an NPC and a spell event on each of three days that sort ahead of any other data,
        // so all three render on page 1
        $uniqueDates      = ['2027-02-03', '2027-02-02', '2027-02-01'];
        $npcId            = DB::table('npc_dungeons')->where('dungeon_id', $this->dungeon->id)->value('npc_id');
        $characteristicId = Characteristic::query()->orderBy('id')->value('id');

        /** @var array<string, array{npc: int, spell: int}> $eventIdsByDate */
        $eventIdsByDate = [];

        try {
            $this->createTestSpellOnNpc($npcId);

            foreach ($uniqueDates as $uniqueDate) {
                // insert(), not create(): created_at is not fillable so create() silently drops it
                $eventIdsByDate[$uniqueDate] = [
                    'npc' => CombatLogNpcEvent::query()->insertGetId([
                        'npc_id'      => $npcId,
                        'event_type'  => CombatLogNpcEventType::CharacteristicAdded->value,
                        'model_class' => Characteristic::class,
                        'model_id'    => $characteristicId,
                        'created_at'  => $uniqueDate . ' 12:00:00',
                    ]),
                    'spell' => CombatLogSpellEvent::query()->insertGetId([
                        'spell_id'   => self::TEST_SPELL_ID,
                        'event_type' => CombatLogSpellEventType::PropertyChanged->value,
                        'property'   => SpellProperty::Aura->value,
                        'created_at' => $uniqueDate . ' 12:01:00',
                    ]),
                ];
            }

            /** @var array<string, int> $eventQueryCounts */
            $eventQueryCounts = ['combat_log_npc_events' => 0, 'combat_log_spell_events' => 0];
            DB::listen(static function (QueryExecuted $query) use (&$eventQueryCounts): void {
                // The distinct-dates queries that build the paginator run once each by design
                if (str_contains($query->sql, 'event_date')) {
                    return;
                }

                foreach (array_keys($eventQueryCounts) as $table) {
                    if (str_contains($query->sql, sprintf('from `%s`', $table))) {
                        $eventQueryCounts[$table]++;
                    }
                }
            });

            // Act
            $response = $this->get(route('compendium.activity', $this->dungeon));

            // Assert
            $response->assertOk();
            $this->assertSame(1, $eventQueryCounts['combat_log_npc_events'], 'NPC events must be fetched in one query for all days on the page');
            $this->assertSame(1, $eventQueryCounts['combat_log_spell_events'], 'Spell events must be fetched in one query for all days on the page');

            /** @var array<string, Collection<int, CombatLogNpcEvent|CombatLogSpellEvent>> $eventsByDay */
            $eventsByDay = $response->viewData('eventsByDay');
            foreach ($eventIdsByDate as $uniqueDate => $eventIds) {
                $this->assertSame(
                    [$eventIds['spell'], $eventIds['npc']],
                    $eventsByDay[$uniqueDate]->map(static fn(CombatLogNpcEvent|CombatLogSpellEvent $event): int => $event->id)->all(),
                    sprintf('Day %s must list exactly its own events, newest first', $uniqueDate),
                );
            }
        } finally {
            CombatLogNpcEvent::query()->whereIn('id', array_column($eventIdsByDate, 'npc'))->delete();
            CombatLogSpellEvent::query()->whereIn('id', array_column($eventIdsByDate, 'spell'))->delete();
            NpcSpell::query()->where('spell_id', self::TEST_SPELL_ID)->delete();
            Spell::query()->where('id', self::TEST_SPELL_ID)->delete();
        }
    }

    #[Test]
    public function activityDay_givenSpellEventWithSubjectShown_rendersSpellLinkAndNoSubjectDescription(): void
    {
        // Arrange - a classic-era spell assigned to a dungeon NPC, with a counter event on a unique day
        $uniqueDate = '2025-06-16';
        $npcId      = DB::table('npc_dungeons')->where('dungeon_id', $this->dungeon->id)->value('npc_id');

        $spell = $this->createTestSpellOnNpc($npcId);

        // insert(), not create(): created_at is not fillable so create() silently drops it
        $eventId = CombatLogSpellEvent::query()->insertGetId([
            'spell_id'   => self::TEST_SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyChanged->value,
            'property'   => SpellProperty::CounterVanish->value,
            'created_at' => $uniqueDate . ' 12:00:00',
        ]);

        try {
            // Act
            $response = $this->get(route('compendium.activity.day', ['dungeon' => $this->dungeon, 'date' => $uniqueDate]));

            // Assert - the spell renders as the subject link (with game-version-aware Wowhead tooltip
            // data) and the description switches to the subject-less wording
            $response->assertOk();
            $response->assertSee(route('spell.compendium.show', $spell));
            $response->assertSee('data-wowhead="spell=' . self::TEST_SPELL_ID . '&amp;domain=classic"', false);
            $response->assertSee(__('view_compendium.event.counter_added_no_subject', [
                'spell'    => 'TestActivityDaySpell',
                'property' => __('spellcounters.vanish'),
            ]));
            $response->assertDontSee(__('view_compendium.event.counter_added', [
                'spell'    => 'TestActivityDaySpell',
                'property' => __('spellcounters.vanish'),
            ]));
        } finally {
            CombatLogSpellEvent::query()->where('id', $eventId)->delete();
            NpcSpell::query()->where('spell_id', self::TEST_SPELL_ID)->delete();
            Spell::query()->where('id', self::TEST_SPELL_ID)->delete();
        }
    }

    #[Test]
    public function activityDay_givenAddedNpcAndSpellEvents_rendersSameGlyph(): void
    {
        // Arrange - a "something started applying" event from each of the NPC and spell tables,
        // on the same unique day, must render with the same icon/color regardless of which table
        // the event came from. The spell is cast by an NPC of the dungeon, or its event is not in the feed at all
        $uniqueDate       = '2025-07-21';
        $npcId            = DB::table('npc_dungeons')->where('dungeon_id', $this->dungeon->id)->value('npc_id');
        $characteristicId = Characteristic::query()->orderBy('id')->value('id');
        $this->createTestSpellOnNpc($npcId);

        $npcEventId = CombatLogNpcEvent::query()->insertGetId([
            'npc_id'      => $npcId,
            'event_type'  => CombatLogNpcEventType::CharacteristicAdded->value,
            'model_class' => Characteristic::class,
            'model_id'    => $characteristicId,
            'created_at'  => $uniqueDate . ' 12:00:00',
        ]);
        $spellEventId = CombatLogSpellEvent::query()->insertGetId([
            'spell_id'   => self::TEST_SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyChanged->value,
            'property'   => SpellProperty::Aura->value,
            'created_at' => $uniqueDate . ' 12:01:00',
        ]);

        try {
            // Act
            $response = $this->get(route('compendium.activity.day', ['dungeon' => $this->dungeon, 'date' => $uniqueDate]));

            // Assert - both rows use the "added" glyph (fa-plus, text-success) and none of them use
            // the old spell-only fa-arrow-up/text-warning glyph
            $response->assertOk();
            $response->assertSeeInOrder([
                '<span class="compendium_log_icon text-success">',
                '<i class="fas fa-plus"></i>',
            ], false);
            $response->assertDontSee('fa-arrow-up');

            $content = (string)$response->getContent();
            foreach ([sprintf('npc-event-%d', $npcEventId), sprintf('spell-event-%d', $spellEventId)] as $anchorId) {
                $this->assertStringContainsString(
                    '<span class="compendium_log_icon text-success">',
                    $this->getEventRowHtml($content, $anchorId),
                    sprintf('Row %s does not carry the "added" glyph', $anchorId),
                );
            }
        } finally {
            CombatLogNpcEvent::query()->where('id', $npcEventId)->delete();
            CombatLogSpellEvent::query()->where('id', $spellEventId)->delete();
            NpcSpell::query()->where('spell_id', self::TEST_SPELL_ID)->delete();
            Spell::query()->where('id', self::TEST_SPELL_ID)->delete();
        }
    }

    #[Test]
    public function activityDay_givenRemovedNpcAndSpellEvents_rendersSameGlyph(): void
    {
        // Arrange - a "something stopped applying" event from each of the NPC and spell tables, on
        // the same unique day, must render with the same icon/color regardless of which table the
        // event came from. The spell is cast by an NPC of the dungeon, or its event is not in the feed at all
        $uniqueDate       = '2025-07-22';
        $npcId            = DB::table('npc_dungeons')->where('dungeon_id', $this->dungeon->id)->value('npc_id');
        $characteristicId = Characteristic::query()->orderBy('id')->value('id');
        $this->createTestSpellOnNpc($npcId);

        $npcEventId = CombatLogNpcEvent::query()->insertGetId([
            'npc_id'      => $npcId,
            'event_type'  => CombatLogNpcEventType::CharacteristicRemoved->value,
            'model_class' => Characteristic::class,
            'model_id'    => $characteristicId,
            'created_at'  => $uniqueDate . ' 12:00:00',
        ]);
        $spellEventId = CombatLogSpellEvent::query()->insertGetId([
            'spell_id'   => self::TEST_SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::Aura->value,
            'created_at' => $uniqueDate . ' 12:01:00',
        ]);

        try {
            // Act
            $response = $this->get(route('compendium.activity.day', ['dungeon' => $this->dungeon, 'date' => $uniqueDate]));

            // Assert - both rows use the same "removed" glyph (fa-minus, text-danger)
            $response->assertOk();
            $response->assertSeeInOrder([
                '<span class="compendium_log_icon text-danger">',
                '<i class="fas fa-minus"></i>',
            ], false);
            $response->assertDontSee('fa-times');

            $content = (string)$response->getContent();
            foreach ([sprintf('npc-event-%d', $npcEventId), sprintf('spell-event-%d', $spellEventId)] as $anchorId) {
                $this->assertStringContainsString(
                    '<span class="compendium_log_icon text-danger">',
                    $this->getEventRowHtml($content, $anchorId),
                    sprintf('Row %s does not carry the "removed" glyph', $anchorId),
                );
            }
        } finally {
            CombatLogNpcEvent::query()->where('id', $npcEventId)->delete();
            CombatLogSpellEvent::query()->where('id', $spellEventId)->delete();
            NpcSpell::query()->where('spell_id', self::TEST_SPELL_ID)->delete();
            Spell::query()->where('id', self::TEST_SPELL_ID)->delete();
        }
    }

    #[Test]
    public function activityDay_givenInvalidDateFormat_returnsNotFound(): void
    {
        // Act
        $response = $this->get(sprintf('/compendium/retail/dungeon/%s/activity/not-a-date', $this->dungeon->slug));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function activityDay_givenNonExistentCalendarDate_returnsNotFound(): void
    {
        // Act - well-formed, but Carbon would roll it over into March 2nd
        $response = $this->get(route('compendium.activity.day', ['dungeon' => $this->dungeon, 'date' => '2025-02-30']));

        // Assert
        $response->assertNotFound();
    }

    /**
     * A spell cast by the given NPC, which is what puts the spell's events in that NPC's dungeon feed.
     */
    private function createTestSpellOnNpc(int $npcId): Spell
    {
        $spell = Spell::create([
            'id'              => self::TEST_SPELL_ID,
            'game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA],
            'dispel_type'     => '',
            'mechanic'        => '',
            'icon_name'       => '',
            'name'            => 'TestActivityDaySpell',
            'schools_mask'    => 1,
            'miss_types_mask' => 0,
            'aura'            => false,
            'debuff'          => false,
            'cast_time'       => 0,
            'duration'        => 0,
            'selectable'      => false,
            'hidden_on_map'   => false,
            'fetched_data_at' => now(),
        ]);
        NpcSpell::create(['npc_id' => $npcId, 'spell_id' => self::TEST_SPELL_ID]);

        return $spell;
    }

    /**
     * The markup of one event row, from its anchor up to the next row.
     */
    private function getEventRowHtml(string $content, string $anchorId): string
    {
        $start = strpos($content, sprintf('id="%s"', $anchorId));
        $this->assertNotFalse($start, sprintf('No row rendered for event %s', $anchorId));

        $rowClass = 'class="compendium_log_row"';
        $end      = strpos($content, $rowClass, (int)strpos($content, $rowClass, $start) + strlen($rowClass));

        return $end === false ? substr($content, $start) : substr($content, $start, $end - $start);
    }
}
