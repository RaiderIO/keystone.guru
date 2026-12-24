<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Mapping\MappingVersion;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ActsAsNonAdmin;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('MappingVersion')]
#[Group(Tier::FULL)]
final class AjaxMappingVersionControllerTest extends AjaxPublicTestCase
{
    use CreatesDungeon;
    use ActsAsNonAdmin;

    #[Test]
    public function store_givenATimer_updatesIt(): void
    {
        // Arrange
        $mappingVersion = $this->createMappingVersion();

        // Act
        $response = $this->patchJson(sprintf('/ajax/admin/mappingVersion/%d', $mappingVersion->id), [
            'timer_max_seconds' => 1800,
            'facade_enabled'    => 1,
        ]);

        // Assert
        $response->assertOk();
        $mappingVersion->refresh();
        $this->assertSame(1800, $mappingVersion->timer_max_seconds);
        $this->assertTrue((bool)$mappingVersion->facade_enabled);
    }

    /**
     * @param array<string, string> $payload
     */
    #[Test]
    #[DataProvider('emptyRequiredFieldProvider')]
    public function store_givenAnEmptyRequiredField_returnsValidationErrorAndKeepsTheMappingVersion(array $payload, string $expectedErrorKey): void
    {
        // Arrange - clearing both the minutes and the seconds input submits an empty timer
        $mappingVersion = $this->createMappingVersion();

        // Act
        $response = $this->patchJson(sprintf('/ajax/admin/mappingVersion/%d', $mappingVersion->id), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $mappingVersion->refresh();
        $this->assertSame(1200, $mappingVersion->timer_max_seconds);
        $this->assertFalse((bool)$mappingVersion->facade_enabled);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function emptyRequiredFieldProvider(): array
    {
        return [
            'timer'          => [['timer_max_minutes' => '', 'timer_max_seconds' => ''], 'timer_max_seconds'],
            'facade enabled' => [['facade_enabled' => ''], 'facade_enabled'],
        ];
    }

    #[Test]
    public function store_givenNonAdminUser_returnsForbiddenAndKeepsTheMappingVersion(): void
    {
        // Arrange
        $mappingVersion = $this->createMappingVersion();
        $this->actingAs($this->findNonAdminUser());

        // Act
        $response = $this->patchJson(sprintf('/ajax/admin/mappingVersion/%d', $mappingVersion->id), [
            'timer_max_seconds' => 1800,
            'facade_enabled'    => 1,
        ]);

        // Assert
        $this->assertRefusedByRoleMiddleware($response);
        $mappingVersion->refresh();
        $this->assertSame(1200, $mappingVersion->timer_max_seconds);
        $this->assertFalse((bool)$mappingVersion->facade_enabled);
    }

    #[Test]
    public function store_givenTheUpdateIsVetoed_returnsServerErrorAndKeepsTheMappingVersion(): void
    {
        // Arrange - a listener returning false is the only way Eloquent reports an update as not done
        $mappingVersion = $this->createMappingVersion();
        MappingVersion::updating(static fn(): bool => false);

        try {
            // Act
            $response = $this->patchJson(sprintf('/ajax/admin/mappingVersion/%d', $mappingVersion->id), [
                'timer_max_seconds' => 1800,
                'facade_enabled'    => 1,
            ]);

            // Assert
            $response->assertInternalServerError();
            $this->assertSame(__('controller.generic.error.unexpected'), $response->getContent());
            $mappingVersion->refresh();
            $this->assertSame(1200, $mappingVersion->timer_max_seconds);
        } finally {
            // Remove only the listener registered above - flushEventListeners() would also wipe MappingVersion::boot()'s own
            Event::forget(sprintf('eloquent.updating: %s', MappingVersion::class));
        }
    }

    private function createMappingVersion(): MappingVersion
    {
        $dungeon = $this->createDungeon(mappingVersionAttributes: [
            'timer_max_seconds' => 1200,
            'facade_enabled'    => false,
        ]);

        /** @var MappingVersion $mappingVersion */
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();

        return $mappingVersion;
    }
}
