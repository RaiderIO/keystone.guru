<?php

namespace App\Repositories\Swoole;

use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Repositories\Database\Npc\NpcRepository;
use App\Repositories\Swoole\Interfaces\NpcRepositorySwooleInterface;
use App\Repositories\Swoole\Traits\ClonesCollections;
use Illuminate\Support\Collection;
use Override;

class NpcRepositorySwoole extends NpcRepository implements NpcRepositorySwooleInterface
{
    use ClonesCollections;

    /** @var Collection<int, Collection<int, Npc>> */
    private Collection $inUseNpcsByMappingVersionId;

    /** @var Collection<int, Collection<int, int>> */
    private Collection $inUseNpcIdsByMappingVersionId;

    public function __construct()
    {
        parent::__construct();

        $this->inUseNpcsByMappingVersionId   = collect();
        $this->inUseNpcIdsByMappingVersionId = collect();
    }

    /**
     * @inheritDoc
     * @return Collection<int, Npc>
     */
    #[Override]
    public function getInUseNpcs(MappingVersion $mappingVersion): Collection
    {
        $inUseNpcs = $this->inUseNpcsByMappingVersionId->get($mappingVersion->id);
        if ($inUseNpcs === null) {
            $inUseNpcs = parent::getInUseNpcs($mappingVersion);

            $this->inUseNpcsByMappingVersionId->put($mappingVersion->id, $inUseNpcs);
        }

        return $this->cloneCollection($inUseNpcs);
    }

    /**
     * @inheritDoc
     * @param  Collection<int, Npc>|null $inUseNpcs
     * @return Collection<int, int>
     */
    #[Override]
    public function getInUseNpcIds(MappingVersion $mappingVersion, ?Collection $inUseNpcs = null): Collection
    {
        $inUseNpcIds = $this->inUseNpcIdsByMappingVersionId->get($mappingVersion->id);
        if ($inUseNpcIds === null) {
            $inUseNpcIds = parent::getInUseNpcIds($mappingVersion, $inUseNpcs);

            $this->inUseNpcIdsByMappingVersionId->put($mappingVersion->id, $inUseNpcIds);
        }

        return $this->copyCollection($inUseNpcIds);
    }
}
