<?php

namespace App\Service\BattleNet\Dtos;

/** The next batch of a pass, and when it may start. */
readonly class BestRunsContinuation
{
    public function __construct(
        public BestRunsPass $pass,
        public int          $delaySeconds = 0,
    ) {
    }
}
