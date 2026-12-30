<?php

namespace Tests\Feature\Console\Commands\CombatLogEvent;

use App\Console\Commands\CombatLogEvent\SaveToOpensearch;
use App\Logging\StructuredLogging;
use App\Repositories\Interfaces\CombatLog\CombatLogEventRepositoryInterface;
use App\Service\ChallengeModeRunData\ChallengeModeRunDataServiceInterface;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('CombatLog')]
#[Group(Tier::FULL)]
final class SaveToOpensearchTest extends PublicTestCase
{
    #[Test]
    public function handle_givenCombatLogEvents_showsProgressTowardsTheirNumber(): void
    {
        // Arrange
        $combatLogEventRepository = $this->createMockPublic(CombatLogEventRepositoryInterface::class);
        $combatLogEventRepository->method('countAll')->willReturn(1234);
        app()->instance(CombatLogEventRepositoryInterface::class, $combatLogEventRepository);

        $challengeModeRunDataService = $this->createMockPublic(ChallengeModeRunDataServiceInterface::class);
        $challengeModeRunDataService->method('insertAllToOpensearch')->willReturn(true);
        app()->instance(ChallengeModeRunDataServiceInterface::class, $challengeModeRunDataService);

        try {
            // Act
            $exitCode = Artisan::call(SaveToOpensearch::class);

            // Assert
            $this->assertStringContainsString('1234/1234', Artisan::output());
            $this->assertSame(SaveToOpensearch::SUCCESS, $exitCode);
        } finally {
            StructuredLogging::enable();
        }
    }
}
