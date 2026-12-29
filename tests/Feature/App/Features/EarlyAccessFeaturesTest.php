<?php

namespace Tests\Feature\App\Features;

use App\Features\BattleNetCharacters;
use App\Features\CreatorProfiles;
use App\Features\SimulationCraftBossMechanics;
use App\Features\WalkGraphKillZonePaths;
use App\Features\XalatathTheme;
use App\Models\Feature\Feature;
use App\Models\Laratrust\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Feature')]
#[Group('BetaTesterRole')]
#[Group(Tier::FULL)]
final class EarlyAccessFeaturesTest extends PublicTestCase
{
    /**
     * @param class-string<BattleNetCharacters|CreatorProfiles|SimulationCraftBossMechanics|WalkGraphKillZonePaths|XalatathTheme> $featureClass
     */
    #[Test]
    #[DataProvider('featureAudienceProvider')]
    public function resolve_givenStoredAudience_resolvesPerRole(string $featureClass, string $storedValue, ?string $role, bool $expected): void
    {
        // Arrange
        $originalValue = $this->findAdminRow($featureClass)?->value;
        $user          = User::factory()->create();

        try {
            $this->setAdminValue($featureClass, $storedValue);
            if ($role !== null) {
                $user->addRole($role);
            }

            // Act
            $result = (new $featureClass())->resolve($user);

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $user->delete();
            if ($originalValue !== null) {
                $this->setAdminValue($featureClass, $originalValue);
            } else {
                $this->findAdminRow($featureClass)?->delete();
            }
        }
    }

    /**
     * @return array<string, array{0: class-string, 1: string, 2: string|null, 3: bool}>
     */
    public static function featureAudienceProvider(): array
    {
        $result = [];
        foreach ([BattleNetCharacters::class, CreatorProfiles::class, SimulationCraftBossMechanics::class, WalkGraphKillZonePaths::class, XalatathTheme::class] as $featureClass) {
            $shortName                                                      = class_basename($featureClass);
            $result[sprintf('%s, off, beta tester', $shortName)]            = [$featureClass, 'false', Role::ROLE_BETA_TESTER, false];
            $result[sprintf('%s, early access, beta tester', $shortName)]   = [$featureClass, 'true', Role::ROLE_BETA_TESTER, true];
            $result[sprintf('%s, early access, internal team', $shortName)] = [$featureClass, 'true', Role::ROLE_INTERNAL_TEAM, true];
            $result[sprintf('%s, early access, no role', $shortName)]       = [$featureClass, 'true', null, false];
            $result[sprintf('%s, everyone, no role', $shortName)]           = [$featureClass, '"everyone"', null, true];
        }

        return $result;
    }

    private function findAdminRow(string $featureClass): ?Feature
    {
        return Feature::query()
            ->where('name', $featureClass)
            ->where('scope', sprintf('%s|%d', User::class, Feature::ADMIN_USER_ID))
            ->first();
    }

    private function setAdminValue(string $featureClass, string $value): void
    {
        $adminRow        = $this->findAdminRow($featureClass) ?? new Feature();
        $adminRow->name  = $featureClass;
        $adminRow->scope = sprintf('%s|%d', User::class, Feature::ADMIN_USER_ID);
        $adminRow->value = $value;
        $adminRow->save();
    }
}
