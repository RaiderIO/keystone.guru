<?php

namespace Tests\Fixtures\Tier;

use App\Models\Npc\Npc;
use Illuminate\Database\Connectors\MySqlConnector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\NeedsFullApplication;
use Tests\TestCase;
use Tests\Tier\Tier;

/**
 * Not in a test suite: OverTierCheckTest runs scripts/ci/check-over-tier.sh on it.
 */
final class OverTierFixture extends TestCase
{
    #[Test]
    #[Group(Tier::FULL)]
    public function needsNothing(): void
    {
        $this->assertSame('testing', config('app.env'));
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[RunInSeparateProcess]
    public function needsNothingInItsOwnProcess(): void
    {
        $this->assertSame('testing', config('app.env'));
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('queryProvider')]
    public function queriesInOneDataSet(bool $queries): void
    {
        $this->assertTrue(!$queries || Npc::query()->exists());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function queryProvider(): array
    {
        return ['no query' => [false], 'query' => [true]];
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function connectsPastTheContainer(): void
    {
        $this->assertNotFalse(new MySqlConnector()->connect(config('database.connections.phpunit'))->query('select 1'));
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[NeedsFullApplication('It stands for a test that passes only because something is absent')]
    public function statesItsReason(): void
    {
        $this->assertFalse($this->app->bound('router'));
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[NeedsFullApplication(' ')]
    public function statesAnEmptyReason(): void
    {
        $this->assertSame('testing', config('app.env'));
    }

    #[Test]
    public function declaresNothing(): void
    {
        $this->assertSame('testing', config('app.env'));
    }
}
