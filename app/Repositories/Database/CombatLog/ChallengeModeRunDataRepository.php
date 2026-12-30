<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\ChallengeModeRunData;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\ChallengeModeRunDataRepositoryInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;

class ChallengeModeRunDataRepository extends DatabaseRepository implements ChallengeModeRunDataRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(ChallengeModeRunData::class);
    }

    public function countForConversion(bool $includeProcessed): int
    {
        return $this->forConversionQuery($includeProcessed)->count();
    }

    public function chunkForConversion(bool $includeProcessed, int $chunkSize, Closure $callback): void
    {
        $this->forConversionQuery($includeProcessed)->chunkById($chunkSize, $callback);
    }

    /**
     * @return Builder<ChallengeModeRunData>
     */
    private function forConversionQuery(bool $includeProcessed): Builder
    {
        return ChallengeModeRunData::query()->when(
            !$includeProcessed,
            static fn(Builder $builder) => $builder->where('processed', false),
        );
    }
}
