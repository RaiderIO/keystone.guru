<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Features\CreatorProfiles;
use App\Features\XalatathTheme;
use App\Models\Feature\Feature;
use App\Models\Feature\FeatureAudience;
use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature as PennantFeature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[Group(Tier::FULL)]
final class AdminToolsFeaturesControllerTest extends PublicTestCase
{
    private const string NULL_SCOPE = '__laravel_null';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The suite runs Pennant on its array store (see phpunit.xml), but what's under test here is precisely
        // the rows in the features table - so these tests need the database store the application really runs on
        config(['pennant.default' => 'database']);
        PennantFeature::forgetDrivers();
    }

    #[\Override]
    protected function tearDown(): void
    {
        PennantFeature::forgetDrivers();

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('audienceProvider')]
    public function updateFeatureAudience_givenStaleStoredValues_givesTheFeatureToExactlyThatAudience(
        FeatureAudience $audience,
        bool            $adminHasIt,
        bool            $internalTeamHasIt,
        bool            $ordinaryUserHasIt,
        bool            $guestHasIt,
    ): void {
        // Arrange - every scope already stores the opposite of what it should get, from browsing the site before
        $admin        = User::findOrFail(Feature::ADMIN_USER_ID);
        $internalTeam = null;
        $ordinaryUser = null;
        $backup       = $this->backUpStoredFeatures([$this->serializeScopeOf($admin), self::NULL_SCOPE]);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');

        try {
            $internalTeam = User::factory()->create();
            $internalTeam->addRole(Role::ROLE_INTERNAL_TEAM);
            $ordinaryUser = User::factory()->create();
            PennantFeature::for($admin)->activate(CreatorProfiles::class, !$adminHasIt);
            PennantFeature::for($internalTeam)->activate(CreatorProfiles::class, !$internalTeamHasIt);
            PennantFeature::for($ordinaryUser)->activate(CreatorProfiles::class, !$ordinaryUserHasIt);
            PennantFeature::for(null)->activate(CreatorProfiles::class, !$guestHasIt);

            // Act
            $this->be($admin);
            $response = $this->post(route('admin.tools.features.audience.update'), [
                'feature'  => CreatorProfiles::class,
                'audience' => $audience->value,
            ]);

            // Assert
            $response->assertRedirect(route('admin.tools.features.list'));
            $response->assertSessionHasNoErrors();
            $this->assertSame($audience, Feature::getAudience(CreatorProfiles::class));
            $this->assertSame($adminHasIt, PennantFeature::for($admin)->active(CreatorProfiles::class), 'The admin');
            $this->assertSame($internalTeamHasIt, PennantFeature::for($internalTeam)->active(CreatorProfiles::class), 'The internal team');
            $this->assertSame($ordinaryUserHasIt, PennantFeature::for($ordinaryUser)->active(CreatorProfiles::class), 'An ordinary user');
            $this->assertSame($guestHasIt, PennantFeature::for(null)->active(CreatorProfiles::class), 'A guest');
        } finally {
            foreach (array_filter([$internalTeam, $ordinaryUser]) as $user) {
                $this->deleteStoredFeaturesOf($user);
                $user->delete();
            }
            $this->restoreStoredFeatures($backup);
        }
    }

    /**
     * @return array<string, array{0: FeatureAudience, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function audienceProvider(): array
    {
        return [
            'off'          => [FeatureAudience::Off, false, false, false, false],
            'early access' => [FeatureAudience::EarlyAccess, true, true, false, false],
            'everyone'     => [FeatureAudience::Everyone, true, true, true, true],
        ];
    }

    /**
     * @param array<string, string> $payload
     */
    #[Test]
    #[DataProvider('invalidPayloadProvider')]
    public function updateFeatureAudience_givenInvalidPayload_returnsAValidationErrorAndStoresNothing(array $payload, string $invalidField): void
    {
        // Arrange
        $this->be(User::findOrFail(Feature::ADMIN_USER_ID));
        $countStoredEveryone = static fn(): int => Feature::query()->where('value', '"everyone"')->count();
        $storedBefore        = $countStoredEveryone();

        // Act
        $response = $this->post(route('admin.tools.features.audience.update'), $payload);

        // Assert
        $response->assertSessionHasErrors([$invalidField]);
        $this->assertSame($storedBefore, $countStoredEveryone());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'unknown feature'  => [['feature' => 'App\Features\DoesNotExist', 'audience' => 'everyone'], 'feature'],
            'unknown audience' => [['feature' => CreatorProfiles::class, 'audience' => 'somebody'], 'audience'],
        ];
    }

    #[Test]
    public function listFeatures_givenAnAudiencePerFeature_selectsTheCurrentOne(): void
    {
        // Arrange
        $admin        = User::findOrFail(Feature::ADMIN_USER_ID);
        $maxFeatureId = (int)Feature::query()->max('id');
        $backup       = $this->backUpStoredFeatures([$this->serializeScopeOf($admin)]);

        try {
            Feature::setAudience(CreatorProfiles::class, FeatureAudience::Everyone);
            $this->be($admin);

            // Act
            $response = $this->get(route('admin.tools.features.list'));

            // Assert
            $response->assertOk();
            $response->assertViewHas('featureAudiences', static fn(Collection $featureAudiences): bool => $featureAudiences->get(CreatorProfiles::class) === FeatureAudience::Everyone
                && $featureAudiences->has(XalatathTheme::class));
            $response->assertSee('<option value="everyone" selected>', false);
        } finally {
            // Rendering the header stores a value for each feature it checks that was not stored yet
            Feature::query()->where('id', '>', $maxFeatureId)->delete();
            $this->restoreStoredFeatures($backup);
        }
    }

    #[Test]
    public function forgetFeature_givenStoredValues_forgetsTheCurrentAndNullScopeButKeepsOtherUsers(): void
    {
        // Arrange
        $admin        = User::findOrFail(Feature::ADMIN_USER_ID);
        $ordinaryUser = User::factory()->create();
        $backup       = $this->backUpStoredFeatures([$this->serializeScopeOf($admin), self::NULL_SCOPE]);

        try {
            PennantFeature::for($admin)->activate(CreatorProfiles::class);
            PennantFeature::for(null)->activate(CreatorProfiles::class);
            PennantFeature::for($ordinaryUser)->activate(CreatorProfiles::class);

            // Act
            $this->be($admin);
            $response = $this->post(route('admin.tools.features.forget'), ['feature' => CreatorProfiles::class]);

            // Assert
            $response->assertRedirect(route('admin.tools.features.list'));
            $response->assertSessionHas('status', __('controller.admintools.flash.feature_forgotten', ['feature' => CreatorProfiles::class]));
            $this->assertFalse(
                Feature::query()->where('scope', $this->serializeScopeOf($admin))->where('name', CreatorProfiles::class)->exists(),
                'Expected the acting admin\'s stored value to be forgotten.',
            );
            $this->assertFalse(
                Feature::query()->where('scope', self::NULL_SCOPE)->where('name', CreatorProfiles::class)->exists(),
                'Expected the null scope\'s stored value to be forgotten.',
            );
            $this->assertSame(1, $this->countStoredFeaturesOf($ordinaryUser), 'Forgetting must not purge other users\' values.');
        } finally {
            $this->deleteStoredFeaturesOf($ordinaryUser);
            $ordinaryUser->delete();

            $this->restoreStoredFeatures($backup);
        }
    }

    /**
     * @param list<string> $scopes
     *
     * @return array<string, array<string, mixed>|null> The stored row per scope, null where there was none
     */
    private function backUpStoredFeatures(array $scopes): array
    {
        $backup = [];
        foreach ($scopes as $scope) {
            $backup[$scope] = Feature::query()
                ->where('scope', $scope)
                ->where('name', CreatorProfiles::class)
                ->first()
                ?->getAttributes();
        }

        return $backup;
    }

    /**
     * @param array<string, array<string, mixed>|null> $backup
     */
    private function restoreStoredFeatures(array $backup): void
    {
        foreach ($backup as $scope => $row) {
            Feature::query()->where('scope', $scope)->where('name', CreatorProfiles::class)->delete();
            if ($row !== null) {
                Feature::query()->insert($row);
            }
        }
    }

    private function countStoredFeaturesOf(User $user): int
    {
        return Feature::query()->where('scope', $this->serializeScopeOf($user))->count();
    }

    private function deleteStoredFeaturesOf(User $user): void
    {
        Feature::query()->where('scope', $this->serializeScopeOf($user))->delete();
    }

    private function serializeScopeOf(User $user): string
    {
        return sprintf('%s|%d', User::class, $user->id);
    }
}
