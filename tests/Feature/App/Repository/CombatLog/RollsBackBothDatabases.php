<?php

namespace Tests\Feature\App\Repository\CombatLog;

use Illuminate\Support\Facades\DB;
use Override;

/**
 * Runs each test in a transaction on both connections. The tables hold seeded and combat-log-derived rows, so a delete
 * that matches too much must not be able to reach them.
 */
trait RollsBackBothDatabases
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();
    }

    #[Override]
    protected function tearDown(): void
    {
        try {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        } finally {
            parent::tearDown();
        }
    }
}
