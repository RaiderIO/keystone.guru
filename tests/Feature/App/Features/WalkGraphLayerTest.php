<?php

namespace Tests\Feature\App\Features;

use App\Features\WalkGraphLayer;
use App\Models\User;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('WalkGraph')]
final class WalkGraphLayerTest extends PublicTestCase
{
    #[Test]
    public function getStyleForMap_givenUserWithTheFeatureActive_returnsThePageStyle(): void
    {
        // Arrange
        $user = User::factory()->create();
        Feature::for($user)->activate(WalkGraphLayer::class);

        try {
            // Act
            $style = WalkGraphLayer::getStyleForMap(WalkGraphLayer::STYLE_AREA, $user);

            // Assert
            $this->assertSame(WalkGraphLayer::STYLE_AREA, $style);
        } finally {
            Feature::for($user)->forget(WalkGraphLayer::class);
            $user->delete();
        }
    }

    #[Test]
    public function getStyleForMap_givenNoUserWhileTheActingUserHasTheFeatureActive_returnsNull(): void
    {
        // Arrange
        $user = User::factory()->create();
        Feature::for($user)->activate(WalkGraphLayer::class);
        Feature::for(null)->deactivate(WalkGraphLayer::class);
        $this->actingAs($user);

        try {
            // Act
            $style = WalkGraphLayer::getStyleForMap(WalkGraphLayer::STYLE_AREA, null);

            // Assert
            $this->assertNull($style);
        } finally {
            Feature::for($user)->forget(WalkGraphLayer::class);
            Feature::for(null)->forget(WalkGraphLayer::class);
            $user->delete();
        }
    }
}
