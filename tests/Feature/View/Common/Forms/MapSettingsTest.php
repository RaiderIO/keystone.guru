<?php

namespace Tests\Feature\View\Common\Forms;

use App\Features\WalkGraphKillZonePaths;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\User;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('View')]
#[Group('MapSettings')]
final class MapSettingsTest extends PublicTestCase
{
    #[Test]
    public function render_givenNoCookies_leavesDangerousBorderBoxUnchecked(): void
    {
        // Arrange
        unset($_COOKIE['map_enemy_dangerous_border']);

        // Act
        $html = view('common.forms.mapsettings', ['edit' => false])->render();

        // Assert
        $this->assertFalse($this->isInputChecked($html, 'map_settings_enemy_dangerous_border'));
    }

    #[Test]
    public function render_givenDangerousBorderCookieEnabled_checksDangerousBorderBox(): void
    {
        // Arrange
        $_COOKIE['map_enemy_dangerous_border'] = '1';

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertTrue($this->isInputChecked($html, 'map_settings_enemy_dangerous_border'));
        } finally {
            unset($_COOKIE['map_enemy_dangerous_border']);
        }
    }

    #[Test]
    public function render_givenNoCookies_leavesAggressivenessBorderBoxUnchecked(): void
    {
        // Arrange
        unset($_COOKIE['map_enemy_aggressiveness_border']);

        // Act
        $html = view('common.forms.mapsettings', ['edit' => false])->render();

        // Assert
        $this->assertFalse($this->isInputChecked($html, 'map_settings_enemy_aggressiveness_border'));
    }

    #[Test]
    public function render_givenAggressivenessBorderCookieEnabled_checksAggressivenessBorderBox(): void
    {
        // Arrange
        $_COOKIE['map_enemy_aggressiveness_border'] = '1';

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertTrue($this->isInputChecked($html, 'map_settings_enemy_aggressiveness_border'));
        } finally {
            unset($_COOKIE['map_enemy_aggressiveness_border']);
        }
    }

    #[Test]
    public function render_givenNoCookies_leavesPercentageNumberStyleUnchecked(): void
    {
        // Arrange
        unset($_COOKIE['map_number_style']);

        // Act
        $html = view('common.forms.mapsettings', ['edit' => false])->render();

        // Assert
        $this->assertFalse($this->isInputChecked($html, 'killzones_pulls_settings_map_number_style'));
    }

    #[Test]
    public function render_givenEnemyForcesNumberStyleCookie_leavesPercentageNumberStyleUnchecked(): void
    {
        // Arrange
        $_COOKIE['map_number_style'] = 'enemy_forces';

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertFalse($this->isInputChecked($html, 'killzones_pulls_settings_map_number_style'));
        } finally {
            unset($_COOKIE['map_number_style']);
        }
    }

    #[Test]
    public function render_givenPercentageNumberStyleCookie_checksPercentageNumberStyle(): void
    {
        // Arrange
        $_COOKIE['map_number_style'] = 'percentage';

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertTrue($this->isInputChecked($html, 'killzones_pulls_settings_map_number_style'));
        } finally {
            unset($_COOKIE['map_number_style']);
        }
    }

    #[Test]
    public function render_givenDungeonRouteAndFeatureActive_checksKillZonePathWalkedBox(): void
    {
        // Arrange
        unset($_COOKIE['kill_zone_path_walked']);
        Feature::activate(WalkGraphKillZonePaths::class);

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false, 'dungeonroute' => new DungeonRoute()])->render();

            // Assert
            $this->assertTrue($this->isInputChecked($html, 'map_settings_kill_zone_path_walked'));
        } finally {
            Feature::forget(WalkGraphKillZonePaths::class);
        }
    }

    #[Test]
    public function render_givenStraightCookie_leavesKillZonePathWalkedBoxUnchecked(): void
    {
        // Arrange
        $_COOKIE['kill_zone_path_walked'] = '0';
        Feature::activate(WalkGraphKillZonePaths::class);

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false, 'dungeonroute' => new DungeonRoute()])->render();

            // Assert
            $this->assertFalse($this->isInputChecked($html, 'map_settings_kill_zone_path_walked'));
        } finally {
            unset($_COOKIE['kill_zone_path_walked']);
            Feature::forget(WalkGraphKillZonePaths::class);
        }
    }

    #[Test]
    public function render_givenFeatureInactive_omitsKillZonePathWalkedBox(): void
    {
        // Arrange
        Feature::deactivate(WalkGraphKillZonePaths::class);

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false, 'dungeonroute' => new DungeonRoute()])->render();

            // Assert
            $this->assertStringContainsString('id="map_settings_kill_zone_path_weight"', $html);
            $this->assertStringNotContainsString('id="map_settings_kill_zone_path_walked"', $html);
        } finally {
            Feature::forget(WalkGraphKillZonePaths::class);
        }
    }

    #[Test]
    public function render_givenNoDungeonRoute_omitsKillZonePathWalkedBox(): void
    {
        // Arrange
        Feature::activate(WalkGraphKillZonePaths::class);

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertStringContainsString('id="map_settings_kill_zone_path_weight"', $html);
            $this->assertStringNotContainsString('id="map_settings_kill_zone_path_walked"', $html);
        } finally {
            Feature::forget(WalkGraphKillZonePaths::class);
        }
    }

    #[Test]
    public function render_givenUserWithKillZonePathWeight_returnsTheUsersWeightOverTheCookie(): void
    {
        // Arrange
        $user                             = User::factory()->create(['kill_zone_path_weight' => 4]);
        $_COOKIE['kill_zone_path_weight'] = '2';
        $this->actingAs($user);

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertSame(4, $this->killZonePathWeightValue($html));
        } finally {
            unset($_COOKIE['kill_zone_path_weight']);
            $user->delete();
        }
    }

    #[Test]
    public function render_givenGuestWithKillZonePathWeightCookie_returnsTheCookieWeight(): void
    {
        // Arrange
        $_COOKIE['kill_zone_path_weight'] = '2';

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => false])->render();

            // Assert
            $this->assertSame(2, $this->killZonePathWeightValue($html));
        } finally {
            unset($_COOKIE['kill_zone_path_weight']);
        }
    }

    #[Test]
    #[DataProvider('render_givenLineWeightCookie_dataProvider')]
    public function render_givenLineWeightCookie_selectsThatWeight(?string $cookie, string $expectedWeight): void
    {
        // Arrange
        if ($cookie === null) {
            unset($_COOKIE['polyline_default_weight']);
        } else {
            $_COOKIE['polyline_default_weight'] = $cookie;
        }

        try {
            // Act
            $html = view('common.forms.mapsettings', ['edit' => true])->render();

            // Assert
            if (preg_match('/<select[^>]*id="edit_route_freedraw_options_weight".*?<\/select>/s', $html, $select) !== 1) {
                $this->fail('Line weight select not found');
            }
            preg_match_all('/<option value="(\d+)"[^>]*>(\d+)</', $select[0], $options);
            $this->assertSame(['1', '2', '3', '4', '5'], $options[1]);
            $this->assertSame($options[1], $options[2]);
            preg_match_all('/<option value="(\d+)" selected/', $select[0], $selected);
            $this->assertSame([$expectedWeight], $selected[1]);
        } finally {
            unset($_COOKIE['polyline_default_weight']);
        }
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function render_givenLineWeightCookie_dataProvider(): array
    {
        return [
            'no cookie' => [null, '3'],
            'thinnest'  => ['1', '1'],
            'widest'    => ['5', '5'],
        ];
    }

    private function killZonePathWeightValue(string $html): int
    {
        if (preg_match('/<input[^>]*id="map_settings_kill_zone_path_weight"[^>]*value="(\d+)"/s', $html, $matches) !== 1) {
            $this->fail('Kill zone path weight input not found');
        }

        return (int)$matches[1];
    }

    private function isInputChecked(string $html, string $id): bool
    {
        $this->assertSame(1, preg_match(sprintf('/<input[^>]*id="%s"[^>]*>/', preg_quote($id, '/')), $html, $matches), sprintf('Input #%s not found', $id));

        return (bool)preg_match('/\schecked(=|\s|>)/', $matches[0]);
    }
}
