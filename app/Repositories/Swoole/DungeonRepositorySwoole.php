<?php

namespace App\Repositories\Swoole;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DungeonRepository;
use App\Repositories\Swoole\Interfaces\DungeonRepositorySwooleInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Override;

class DungeonRepositorySwoole extends DungeonRepository implements DungeonRepositorySwooleInterface
{
    /**
     * @var Collection<int, Dungeon>
     */
    private Collection $dungeonsByChallengeModeId;

    /**
     * @var Collection<int, Collection<int, MappingVersion>>
     */
    private readonly Collection $dungeonMappingVersions;

    public function __construct()
    {
        parent::__construct();

        $this->dungeonsByChallengeModeId = collect();
        $this->dungeonMappingVersions    = collect();
    }

    #[Override]
    public function getByChallengeModeIdOrFail(int $challengeModeId): Dungeon
    {
        if ($this->dungeonsByChallengeModeId->isEmpty()) {
            $this->dungeonsByChallengeModeId = Dungeon::get()->keyBy('challenge_mode_id');

            foreach ($this->dungeonsByChallengeModeId as $dungeon) {
                // Build the cache
                $dungeon->getCurrentMappingVersionOrDefault(null);
            }
        }

        $dungeon = clone ($this->dungeonsByChallengeModeId->get($challengeModeId)
            ?? throw (new ModelNotFoundException())->setModel(Dungeon::class, [$challengeModeId]));

        return $dungeon;
    }

    #[Override]
    public function getMappingVersionByVersion(Dungeon $dungeon, GameVersion $gameVersion, int $version): ?MappingVersion
    {
        if (!$this->dungeonMappingVersions->has($dungeon->id)) {
            $this->dungeonMappingVersions->put($dungeon->id, $dungeon->mappingVersions()->get());
        }

        /** @var Collection<int, MappingVersion> $mappingVersions */
        $mappingVersions = $this->dungeonMappingVersions->get($dungeon->id);
        // `version` is only unique per game_version_id (see #3720/#3754) - scoped explicitly by
        // $gameVersion rather than left ambiguous.
        /** @var MappingVersion|null $mappingVersion */
        $mappingVersion = $mappingVersions
            ->where('game_version_id', $gameVersion->id)
            ->firstWhere('version', $version);

        return $mappingVersion;
    }
}
