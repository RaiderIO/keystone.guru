<?php

namespace App\Service\CombatLog;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which dungeon and which game version a combat log is in, from the PROJECT_ID of its COMBAT_LOG_VERSION or
 * RIO_LOG_VERSION line. Both the per-line extraction and the FactSet's apply step resolve through it.
 */
class CombatLogGameVersionResolver
{
    /**
     * WoW's WOW_PROJECT_ID (the PROJECT_ID of a COMBAT_LOG_VERSION line) to the game versions that client plays,
     * most likely first.
     */
    private const array PROJECT_GAME_VERSIONS = [
        1  => [GameVersion::GAME_VERSION_RETAIL, GameVersion::GAME_VERSION_LEGION_REMIX, GameVersion::GAME_VERSION_BETA],
        2  => [GameVersion::GAME_VERSION_CLASSIC_ERA, GameVersion::GAME_VERSION_SOD],
        5  => [GameVersion::GAME_VERSION_TBC],
        11 => [GameVersion::GAME_VERSION_WRATH],
        14 => [GameVersion::GAME_VERSION_CATA],
        19 => [GameVersion::GAME_VERSION_MOP],
    ];

    /**
     * @return list<int> the projects that have game versions; {@see findDungeon()} treats every other one alike
     */
    public function getKnownProjectIds(): array
    {
        return array_keys(self::PROJECT_GAME_VERSIONS);
    }

    /**
     * The game version of a log of this dungeon: the log's project narrows it to one game version or a few, and the
     * game versions that map the dungeon (every row sharing its map id) pick among those. When more than one still
     * fits nothing in the log tells them apart - Classic Era and Season of Discovery share project 2 and their 1.15
     * builds - so the game version is unknown. The Retail project is the exception: live Retail is its only source at
     * scale, so Retail wins over Beta or Legion Remix. An unknown project gets no game version either.
     */
    public function resolveGameVersionId(Dungeon $dungeon, ?int $projectId): ?int
    {
        $candidateGameVersionIds = $this->getCandidateGameVersionIds($projectId);
        if (empty($candidateGameVersionIds)) {
            return null;
        }

        $mappedGameVersionIds = Dungeon::query()->where('map_id', $dungeon->map_id)->get()
            ->flatMap(static fn(Dungeon $sibling) => $sibling->loadMappingVersions()->mappingVersions->pluck('game_version_id'))
            ->unique();

        $matchingGameVersionIds = array_values(array_filter(
            $candidateGameVersionIds,
            static fn(int $gameVersionId) => $mappedGameVersionIds->contains($gameVersionId),
        ));

        $retailGameVersionId = GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL];

        return match (true) {
            count($matchingGameVersionIds) === 1                                    => $matchingGameVersionIds[0],
            in_array($retailGameVersionId, $matchingGameVersionIds, true)           => $retailGameVersionId,
            empty($matchingGameVersionIds) && count($candidateGameVersionIds) === 1 => $candidateGameVersionIds[0],
            default                                                                 => null,
        };
    }

    /**
     * Several dungeon rows can share a map or challenge mode id (`naxxramas` and `naxxramas_classic`); the one with a
     * mapping version of the log's game version wins. A non-Retail log never falls back to a Retail-only row.
     *
     * @param 'challenge_mode_id'|'map_id' $column
     */
    public function findDungeon(string $column, int $value, ?int $projectId): ?Dungeon
    {
        /** @var Collection<int, Dungeon> $dungeons */
        $dungeons = Dungeon::query()->where($column, $value)->orderBy('id')->get();

        return $this->chooseDungeon($dungeons, $projectId);
    }

    /**
     * {@see findDungeon()} on dungeons already loaded: every row sharing one map or challenge mode id, ordered by id.
     *
     * @param Collection<int, Dungeon> $dungeons
     */
    public function chooseDungeon(Collection $dungeons, ?int $projectId): ?Dungeon
    {
        if ($dungeons->count() <= 1) {
            return $dungeons->first();
        }

        $candidateGameVersionIds = $this->getCandidateGameVersionIds($projectId);
        $retailGameVersionId     = GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL];

        foreach ($candidateGameVersionIds as $gameVersionId) {
            $dungeon = $dungeons->first(static fn(Dungeon $dungeon) => $dungeon->loadMappingVersions()->mappingVersions->contains('game_version_id', $gameVersionId));
            if ($dungeon !== null) {
                return $dungeon;
            }
        }

        if (!empty($candidateGameVersionIds) && !in_array($retailGameVersionId, $candidateGameVersionIds, true)) {
            return $dungeons->first(static fn(Dungeon $dungeon) => $dungeon->loadMappingVersions()->mappingVersions->contains(
                static fn($mappingVersion) => $mappingVersion->game_version_id !== $retailGameVersionId,
            )) ?? $dungeons->first();
        }

        return $dungeons->first();
    }

    /**
     * @return list<int>
     */
    private function getCandidateGameVersionIds(?int $projectId): array
    {
        return array_map(
            static fn(string $key) => GameVersion::ALL[$key],
            self::PROJECT_GAME_VERSIONS[$projectId] ?? [],
        );
    }
}
