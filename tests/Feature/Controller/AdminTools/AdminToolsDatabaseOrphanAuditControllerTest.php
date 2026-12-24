<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Models\Laratrust\Role;
use App\Models\User;
use App\Service\Database\Dtos\OrphanAuditResult;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[Group(Tier::FULL)]
final class AdminToolsDatabaseOrphanAuditControllerTest extends PublicTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->be(User::findOrFail(1));
    }

    #[Test]
    public function index_givenAdmin_returnsOkWithDiscoveredRelations(): void
    {
        // Arrange

        // Act
        $response = $this->get(route('admin.tools.database.orphanaudit'));

        // Assert
        $response->assertOk();
        $response->assertViewHas('relations', static fn(Collection $relations): bool => $relations->contains(
            static fn(array $relation): bool => $relation['child_table'] === 'kill_zones' && $relation['child_key'] === 'dungeon_route_id',
        ));
    }

    #[Test]
    public function batch_givenDiscoveredRelation_returnsItsAuditResult(): void
    {
        // Arrange
        $relationKey = $this->getKillZoneRelationKey();

        // Act
        $response = $this->postJson(route('admin.tools.database.orphanaudit.batch'), [
            'relation' => $relationKey,
        ]);

        // Assert
        $response->assertOk();
        $response->assertJsonPath('relation.key', $relationKey);
        $response->assertJsonPath('status', OrphanAuditResult::STATUS_OK);
        $this->assertIsInt($response->json('orphan_count'));
    }

    #[Test]
    public function batch_givenUnknownRelation_returnsValidationError(): void
    {
        // Arrange

        // Act
        $response = $this->postJson(route('admin.tools.database.orphanaudit.batch'), [
            'relation' => 'phpunit:users.password>phpunit:users.id',
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['relation']);
    }

    #[Test]
    public function batch_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $relationKey = $this->getKillZoneRelationKey();
        $user        = User::factory()->create();

        try {
            $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
            $this->be($user);

            // Act
            $response = $this->postJson(route('admin.tools.database.orphanaudit.batch'), [
                'relation' => $relationKey,
            ]);

            // Assert
            $response->assertForbidden();
        } finally {
            $user->delete();
        }
    }

    private function getKillZoneRelationKey(): string
    {
        $relations = $this->get(route('admin.tools.database.orphanaudit'))->viewData('relations');

        return $relations->first(
            static fn(array $relation): bool => $relation['child_table'] === 'kill_zones' && $relation['child_key'] === 'dungeon_route_id',
        )['key'];
    }
}
