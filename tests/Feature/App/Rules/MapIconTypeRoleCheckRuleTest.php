<?php

namespace Tests\Feature\App\Rules;

use App\Models\Laratrust\Role;
use App\Models\MapIconType;
use App\Models\User;
use App\Rules\MapIconTypeRoleCheckRule;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Rules')]
#[Group(Tier::FULL)]
final class MapIconTypeRoleCheckRuleTest extends PublicTestCase
{
    #[Test]
    public function validate_givenAdminOnlyTypeAndAdmin_returnsWithoutFailing(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must have the admin role (seed the database).');
        $rule = new MapIconTypeRoleCheckRule($admin);

        // Act
        $failed = $this->validate($rule, $this->adminOnlyMapIconType()->id);

        // Assert
        $this->assertFalse($failed);
    }

    #[Test]
    public function validate_givenAdminOnlyTypeAndNonAdmin_returnsFailure(): void
    {
        // Arrange
        $user = User::factory()->create();
        $rule = new MapIconTypeRoleCheckRule($user);

        try {
            // Act
            $failed = $this->validate($rule, $this->adminOnlyMapIconType()->id);

            // Assert
            $this->assertTrue($failed);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function validate_givenAdminOnlyTypeAndNoUser_returnsFailure(): void
    {
        // Arrange
        $rule = new MapIconTypeRoleCheckRule(null);

        // Act
        $failed = $this->validate($rule, $this->adminOnlyMapIconType()->id);

        // Assert
        $this->assertTrue($failed);
    }

    private function validate(MapIconTypeRoleCheckRule $rule, int $mapIconTypeId): bool
    {
        $failed = false;
        $rule->validate('map_icon_type_id', $mapIconTypeId, static function () use (&$failed): void {
            $failed = true;
        });

        return $failed;
    }

    private function adminOnlyMapIconType(): MapIconType
    {
        return MapIconType::query()->where('admin_only', true)->firstOrFail();
    }
}
