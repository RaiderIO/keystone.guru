<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Models\User;
use App\Service\Patreon\Dtos\Diagnostics\PatreonUserDiagnostics;
use App\Service\Patreon\PatreonDiagnosticsServiceInterface;
use App\Service\Patreon\PatreonServiceInterface;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Patreon')]
#[Group('PatreonDiagnosticsService')]
#[Group(Tier::FULL)]
final class PatreonDiagnosticsServiceCampaignNotLoadedTest extends PublicTestCase
{
    /**
     * @param Closure(PatreonDiagnosticsServiceInterface, User): mixed $diagnose
     * @param array<int, string>                                       $expectedLoads
     */
    #[Test]
    #[DataProvider('failedLoadProvider')]
    public function diagnose_givenALoadThatFails_loadsNothingAfterIt(Closure $diagnose, string $failingLoad, array $expectedLoads): void
    {
        // Arrange
        $loads          = [];
        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        foreach (['loadCampaignBenefits', 'loadCampaignTiers', 'loadCampaignMembers'] as $load) {
            $patreonService->method($load)->willReturnCallback(static function () use ($load, $failingLoad, &$loads): ?array {
                $loads[] = $load;

                return $load === $failingLoad ? null : [];
            });
        }
        $this->app->instance(PatreonServiceInterface::class, $patreonService);
        $user = User::factory()->create();

        try {
            // Act
            $result = $diagnose($this->app->make(PatreonDiagnosticsServiceInterface::class), $user);

            // Assert
            $this->assertSame($expectedLoads, $loads);
            $this->assertNull($result instanceof PatreonUserDiagnostics ? $result->member : $result);
        } finally {
            $user->delete();
        }
    }

    /**
     * @return array<string, array{Closure(PatreonDiagnosticsServiceInterface, User): mixed, string, array<int, string>}>
     */
    public static function failedLoadProvider(): array
    {
        $diagnoses = [
            'campaign'       => static fn(PatreonDiagnosticsServiceInterface $service) => $service->getCampaignDiagnostics(),
            'dry run'        => static fn(PatreonDiagnosticsServiceInterface $service) => $service->getSyncDryRun(),
            'user'           => static fn(PatreonDiagnosticsServiceInterface $service, User $user) => $service->getUserDiagnostics($user),
            'reconciliation' => static fn(PatreonDiagnosticsServiceInterface $service) => $service->getBenefitReconciliation(),
        ];

        $cases = [];
        foreach ($diagnoses as $name => $diagnose) {
            $cases[sprintf('%s without the benefits', $name)] = [$diagnose, 'loadCampaignBenefits', ['loadCampaignBenefits']];
            $cases[sprintf('%s without the tiers', $name)]    = [$diagnose, 'loadCampaignTiers', ['loadCampaignBenefits', 'loadCampaignTiers']];
        }

        return $cases;
    }
}
