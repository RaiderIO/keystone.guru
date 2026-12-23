<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteSaveService;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;

#[Group('DungeonRouteSaveService')]
#[Group('DungeonRouteSaveServiceChildRelations')]
final class DungeonRouteSaveServiceChildRelationsTest extends DungeonRouteSaveServiceTestCase
{
    #[Test]
    public function save_givenANewRouteWithRaces_issuesNoDeleteOnTheChildTables(): void
    {
        // Arrange - a delete on a route id that has no rows yet only takes gap locks, which
        // deadlock against concurrent route creations
        $user    = $this->createUser();
        $raceIds = $this->getRaceIds(2);
        $route   = new DungeonRoute();

        $deletes = [];
        DB::listen(static function (QueryExecuted $query) use (&$deletes): void {
            if (str_starts_with(strtolower($query->sql), 'delete from `dungeon_route_')) {
                $deletes[] = $query->sql;
            }
        });

        try {
            // Act
            $result = $this->buildNewRouteService()->save($route, $this->newRouteRequest(['race' => $raceIds]), $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([], $deletes);
            $this->assertEqualsCanonicalizing($raceIds, $this->storedRaceIds($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    #[Test]
    public function save_givenANewRouteWithOnlyUnsetRaceSelects_storesNoRaceRows(): void
    {
        // Arrange - every empty race select in the group composition submits the "0" sentinel
        $user  = $this->createUser();
        $route = new DungeonRoute();

        try {
            // Act
            $result = $this->buildNewRouteService()->save($route, $this->newRouteRequest(['race' => ['0', '0', '0', '0', '0']]), $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([], $this->storedRaceIds($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    #[Test]
    public function save_givenRacesMixedWithUnsetAndUnknownIds_storesOnlyTheKnownRacesPerSlot(): void
    {
        // Arrange - two slots sharing a race are two rows, the group composition reads one per slot
        $user    = $this->createUser();
        $raceIds = $this->getRaceIds(2);
        $unknown = (int)CharacterRace::query()->max('id') + 1000;
        $route   = new DungeonRoute();

        try {
            // Act
            $result = $this->buildNewRouteService()->save($route, $this->newRouteRequest([
                'race' => ['0', (string)$raceIds[0], (string)$unknown, (string)$raceIds[1], (string)$raceIds[0]],
            ]), $user);

            // Assert
            $this->assertTrue($result);
            $this->assertEqualsCanonicalizing([$raceIds[0], $raceIds[1], $raceIds[0]], $this->storedRaceIds($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    #[Test]
    public function save_givenAnExistingRouteWithRaces_replacesItsPreviousRaces(): void
    {
        // Arrange
        $user                    = $this->createUser();
        [$oldRaceId, $newRaceId] = $this->getRaceIds(2);
        $route                   = $this->createExistingRoute($user);
        DungeonRoutePlayerRace::insert(['dungeon_route_id' => $route->id, 'character_race_id' => $oldRaceId]);

        try {
            // Act
            $result = $this->buildService(seasonService: $this->noSeasonService())
                ->save($route, ['race' => [(string)$newRaceId]], $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([$newRaceId], $this->storedRaceIds($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    /**
     * @param list<string> $slots
     * @param list<string> $expectedSlots
     */
    #[Test]
    #[DataProvider('save_givenAParty_keepsEverySlotTogether_dataProvider')]
    public function save_givenAParty_keepsEverySlotTogether(array $slots, array $expectedSlots): void
    {
        // Arrange - a party is on the route already, so a save that stores nothing cannot pass
        $user  = $this->createUser();
        $route = $this->createExistingRoute($user);
        $this->insertParty($route, ['shaman restoration troll']);

        try {
            // Act
            $result = $this->buildService(seasonService: $this->noSeasonService())->save($route, $this->partyRequest($slots), $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame($expectedSlots, $this->partyAsRead($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    /**
     * Every slot is "class specialization race", with "-" for a select that is not set.
     *
     * @return array<string, array{list<string>, list<string>}>
     */
    public static function save_givenAParty_keepsEverySlotTogether_dataProvider(): array
    {
        return [
            'duplicate classes, specializations and races, not in id order' => [
                ['warrior fury orc', 'priest holy undead', 'mage frost troll', 'warrior arms tauren', 'warrior fury orc'],
                ['warrior fury orc', 'priest holy undead', 'mage frost troll', 'warrior arms tauren', 'warrior fury orc'],
            ],
            'empty slots at the start, in the middle and at the end' => [
                ['- - -', 'warrior fury orc', '- - -', 'mage frost troll', '- - -'],
                ['- - -', 'warrior fury orc', '- - -', 'mage frost troll'],
            ],
            'a member without a race before one without a specialization' => [
                ['warrior fury -', 'mage - troll'],
                ['warrior fury -', 'mage - troll'],
            ],
            'a member without a specialization before a complete one' => [
                ['warrior - -', 'priest holy undead'],
                ['warrior - -', 'priest holy undead'],
            ],
            'a member with only a race before a complete one' => [
                ['- - orc', 'priest holy undead'],
                ['- - orc', 'priest holy undead'],
            ],
            'a specialization without its class' => [
                ['mage - -', '- fury orc'],
                ['mage - -', 'warrior fury orc'],
            ],
        ];
    }

    #[Test]
    public function save_givenOnlyUnsetSlots_clearsTheParty(): void
    {
        // Arrange
        $user  = $this->createUser();
        $route = $this->createExistingRoute($user);
        $this->insertParty($route, ['warrior fury orc', 'mage frost troll']);

        try {
            // Act
            $result = $this->buildService(seasonService: $this->noSeasonService())
                ->save($route, $this->partyRequest(array_fill(0, 5, '- - -')), $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([], $this->partyAsRead($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    #[Test]
    public function save_givenOnlyTheRaces_leavesTheClassesAndSpecializationsAlone(): void
    {
        // Arrange
        $user  = $this->createUser();
        $route = $this->createExistingRoute($user);
        $this->insertParty($route, ['warrior fury orc', 'mage frost troll']);

        try {
            // Act
            $result = $this->buildService(seasonService: $this->noSeasonService())
                ->save($route, ['race' => $this->partyRequest(['- - tauren', '- - undead'])['race']], $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame(['warrior fury tauren', 'mage frost undead'], $this->partyAsRead($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    #[Test]
    public function save_givenNoParty_leavesTheStoredPartyAlone(): void
    {
        // Arrange - an incomplete party: three specializations beside one class
        $user  = $this->createUser();
        $route = $this->createExistingRoute($user);
        $this->insertParty($route, ['warrior fury orc', '- arms orc', '- protection tauren']);
        $partyBefore = $this->partyAsRead($route);

        try {
            // Act
            $result = $this->buildService(seasonService: $this->noSeasonService())
                ->save($route, ['dungeon_route_title' => 'Another title'], $user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame('Another title', $route->fresh()?->title);
            $this->assertCount(3, $partyBefore);
            $this->assertSame($partyBefore, $this->partyAsRead($route));
        } finally {
            $this->cleanUp($route, $user);
        }
    }

    private function buildNewRouteService(): DungeonRouteSaveService
    {
        return $this->buildService(
            seasonService: $this->noSeasonService(),
            thumbnailService: $this->thumbnailServiceAllowingRefresh(),
        );
    }

    /**
     * @param  array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function newRouteRequest(array $extra): array
    {
        return [
            'dungeon_id'          => $this->getRetailDungeon()->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Child relations test route',
        ] + $extra;
    }

    /**
     * @return array<int, int>
     */
    private function getRaceIds(int $count): array
    {
        return CharacterRace::query()->orderBy('id')->limit($count)->pluck('id')->map(static fn($id): int => (int)$id)->all();
    }

    /**
     * @return array<int, int>
     */
    private function storedRaceIds(DungeonRoute $route): array
    {
        return DungeonRoutePlayerRace::query()
            ->where('dungeon_route_id', $route->id)
            ->pluck('character_race_id')
            ->map(static fn($id): int => (int)$id)
            ->all();
    }

    private function createExistingRoute(User $user): DungeonRoute
    {
        $dungeon = $this->getRetailDungeon();

        return DungeonRoute::factory()->create([
            'author_id'          => $user->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);
    }

    /**
     * @param  list<string>                                                                 $slots
     * @return array{class: list<string>, specialization: list<string>, race: list<string>}
     */
    private function partyRequest(array $slots): array
    {
        $party = ['class' => [], 'specialization' => [], 'race' => []];
        foreach ($slots as $slot) {
            [$classKey, $specializationKey, $raceKey] = explode(' ', $slot);

            // The class a specialization belongs to is needed to tell e.g. the two "holy" ones apart
            $specialization = $specializationKey === '-' ? null : CharacterClassSpecialization::query()
                ->where('key', $specializationKey)
                ->when($classKey !== '-', static fn($query) => $query->whereRelation('class', 'key', $classKey))
                ->firstOrFail();

            $party['class'][]          = $classKey === '-' ? '0' : (string)CharacterClass::query()->where('key', $classKey)->firstOrFail()->id;
            $party['specialization'][] = (string)($specialization->id ?? 0);
            $party['race'][]           = $raceKey === '-' ? '0' : (string)CharacterRace::query()->where('key', $raceKey)->firstOrFail()->id;
        }

        return $party;
    }

    /**
     * Stores a party without slots.
     *
     * @param list<string> $slots
     */
    private function insertParty(DungeonRoute $route, array $slots): void
    {
        $party = $this->partyRequest($slots);
        foreach ([
            [DungeonRoutePlayerClass::class, 'character_class_id', $party['class']],
            [DungeonRoutePlayerSpecialization::class, 'character_class_specialization_id', $party['specialization']],
            [DungeonRoutePlayerRace::class, 'character_race_id', $party['race']],
        ] as [$model, $foreignKey, $ids]) {
            foreach (array_filter($ids) as $id) {
                $model::insert(['dungeon_route_id' => $route->id, $foreignKey => (int)$id]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function partyAsRead(DungeonRoute $route): array
    {
        $route = DungeonRoute::query()->findOrFail($route->id);

        return array_values($route->getPartySlots()->map(static fn(array $slot): string => sprintf(
            '%s %s %s',
            $slot['class']->key ?? '-',
            $slot['specialization']->key ?? '-',
            $slot['race']->key ?? '-',
        ))->all());
    }

    /**
     * @return Stub&SeasonServiceInterface
     */
    private function noSeasonService(): Stub
    {
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getUpcomingSeasonForDungeon')->willReturn(null);
        $seasonService->method('getMostRecentSeasonForDungeon')->willReturn(null);

        return $seasonService;
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    private function cleanUp(DungeonRoute $route, User $user): void
    {
        if ($route->exists) {
            $this->cleanupRoute($route);
        }

        $user->delete();
    }
}
