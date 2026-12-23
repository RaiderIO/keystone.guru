<?php

namespace App\Service\BattleNet\Dtos;

use Illuminate\Support\Collection;

/** The characters of a Battle.net account over several regions, and the regions that could not be read. */
readonly class AccountCharactersResult
{
    /**
     * @param Collection<int, AccountCharacter>            $characters
     * @param Collection<string, AccountCharactersFailure> $failures   Keyed by region; a region without characters is not a failure
     */
    public function __construct(
        public Collection $characters,
        public Collection $failures,
    ) {
    }

    public function hasFailures(): bool
    {
        return $this->failures->isNotEmpty();
    }
}
