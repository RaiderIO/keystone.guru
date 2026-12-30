<?php

namespace App\Repositories\Database\Mapping;

use App\Models\Mapping\MappingChangeLog;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Mapping\MappingChangeLogRepositoryInterface;
use Illuminate\Support\Collection;

class MappingChangeLogRepository extends DatabaseRepository implements MappingChangeLogRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MappingChangeLog::class);
    }

    public function getFromId(int $id): Collection
    {
        return MappingChangeLog::where('id', '>=', $id)->get();
    }
}
