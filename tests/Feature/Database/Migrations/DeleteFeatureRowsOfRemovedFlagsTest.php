<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\Feature\Feature;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Feature')]
#[Group('DeleteFeatureRowsOfRemovedFlagsMigration')]
#[Group(Tier::FULL)]
final class DeleteFeatureRowsOfRemovedFlagsTest extends PublicTestCase
{
    #[Test]
    public function up_givenRowsOfRemovedAndExistingFlags_deletesOnlyTheRowsOfTheRemovedFlags(): void
    {
        // Arrange
        $scope = sprintf('test|%s', uniqid());
        $names = [
            'App\Features\ApiTokens',
            'App\Features\Mcp',
            'App\Features\WalkGraphLayer',
            'App\Features\WalkGraphAggroReachability',
            'App\Features\WalkGraphKillZonePaths',
        ];

        try {
            DB::table('features')->insert(array_map(static fn(string $name) => [
                'name'  => $name,
                'scope' => $scope,
                'value' => 'true',
            ], $names));

            // Act
            (require base_path('database/migrations/2026_12_23_200000_delete_feature_rows_of_removed_flags.php'))->up();

            // Assert
            $this->assertSame(
                ['App\Features\WalkGraphKillZonePaths'],
                Feature::query()->where('scope', $scope)->pluck('name')->all(),
            );
        } finally {
            Feature::query()->where('scope', $scope)->delete();
        }
    }
}
