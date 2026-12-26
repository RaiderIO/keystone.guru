<?php

namespace Tests\Fixtures\Traits;

use App\Features\BattleNetCharacters;
use App\Features\CreatorProfiles;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Authors with a linked character that timed keys, and routes of theirs. Deleting the author deletes the characters and
 * their runs; delete the routes first.
 */
trait CreatesTimedRoutes
{
    /** A name no page contains by chance. */
    private const string CHARACTER_NAME = 'Zzqcharacter';

    private function currentSeason(): Season
    {
        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($season);
        $this->assertGreaterThanOrEqual(2, $season->dungeons->count());

        return $season;
    }

    private function seasonDungeon(int $index = 0): Dungeon
    {
        /** @var Dungeon $dungeon */
        $dungeon = $this->currentSeason()->dungeons->values()->get($index);

        return $dungeon;
    }

    private function createAuthor(): User
    {
        // The factory's name could by chance be part of a page
        return User::factory()->create(['name' => sprintf('ZzTestAuthor%d', random_int(100000, 999999))]);
    }

    private function createCharacter(User $author, bool $isPublic = false): UserCharacter
    {
        $userBattleNetAccount = UserBattleNetAccount::query()->where('user_id', $author->id)->first()
            ?? UserBattleNetAccount::factory()->create(['user_id' => $author->id]);
        $factory = UserCharacter::factory()->forAccount($userBattleNetAccount);

        return ($isPublic ? $factory->shownPublicly() : $factory)->create(['name' => self::CHARACTER_NAME]);
    }

    /** @param int|null $seasonId The current season's when null */
    private function setScore(UserCharacter $userCharacter, float $score, string $color = '#ff8000', ?int $seasonId = null): void
    {
        $userCharacter->seasonScores()->updateOrCreate(
            ['season_id' => $seasonId ?? $this->currentSeason()->id],
            ['score' => $score, 'color' => $color],
        );
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createTimedRun(UserCharacter $userCharacter, int $keyLevel, array $attributes = []): UserCharacterBestRun
    {
        return UserCharacterBestRun::factory()->create(array_merge([
            'user_character_id' => $userCharacter->id,
            'season_id'         => $this->currentSeason()->id,
            'dungeon_id'        => $this->seasonDungeon()->id,
            'key_level'         => $keyLevel,
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRouteBy(User $author, array $attributes = []): DungeonRoute
    {
        $dungeon        = $this->seasonDungeon();
        $mappingVersion = $dungeon->getCurrentMappingVersionOrDefault(null);
        $this->assertNotNull($mappingVersion);

        return DungeonRoute::factory()->create(array_merge([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'teeming'            => false,
            'team_id'            => null,
            'season_id'          => $this->currentSeason()->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
            'level_min'          => 10,
            'level_max'          => 15,
        ], $attributes));
    }

    private function createViewer(bool $battleNetCharacters = true): User
    {
        $viewer   = User::factory()->create();
        $features = Feature::for($viewer);
        $features->activate(CreatorProfiles::class);
        $battleNetCharacters ? $features->activate(BattleNetCharacters::class) : $features->deactivate(BattleNetCharacters::class);

        return $viewer;
    }

    /**
     * @param iterable<DungeonRoute> $dungeonRoutes
     * @param iterable<User|null>    $users
     */
    private function deleteRoutesAndUsers(iterable $dungeonRoutes, iterable $users): void
    {
        Collection::make($dungeonRoutes)->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());

        foreach ($users as $user) {
            if ($user !== null) {
                Feature::for($user)->forget([BattleNetCharacters::class, CreatorProfiles::class]);
                $user->delete();
            }
        }
    }

    /**
     * Runs the callback, and returns its result and how many of its queries read the best runs or the characters.
     *
     * @template T
     *
     * @param  callable(): T $callback
     * @return array{T, int}
     */
    private function countCharacterQueries(callable $callback): array
    {
        $count = 0;

        // Not the query log, which the datatables endpoint switches off for itself
        DB::listen(static function (QueryExecuted $query) use (&$count): void {
            $count += (int)str_contains($query->sql, 'user_character');
        });

        $result = $callback();

        return [$result, $count];
    }
}
