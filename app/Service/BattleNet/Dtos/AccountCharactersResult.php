<?php

namespace App\Service\BattleNet\Dtos;

use Illuminate\Support\Collection;

/** The characters of a Battle.net account over several regions, and what could not be read. */
readonly class AccountCharactersResult
{
    /**
     * @param Collection<int, AccountCharacter>            $characters
     * @param Collection<string, AccountCharactersFailure> $failures          Keyed by region; a region without characters is not a failure
     * @param Collection<int, SkippedCharacter>            $skippedCharacters In regions that did not fail
     */
    public function __construct(
        public Collection $characters,
        public Collection $failures,
        public Collection $skippedCharacters,
    ) {
    }

    public function hasFailures(): bool
    {
        return $this->failures->isNotEmpty();
    }
}
