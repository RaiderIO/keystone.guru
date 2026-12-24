<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\MDT\MDTExportStringServiceInterface;
use Error;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Teapot\StatusCode;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;
use Throwable;

/**
 * How mdtExport() maps a failing MDT string build onto its response.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('MDT')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerMdtExportErrorTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;

    private User $owner;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->owner->addRole(Role::ROLE_USER);

        [$dungeon, $mappingVersion] = $this->findDungeon(
            resolve: static fn(Dungeon $dungeon) => $dungeon->mdt_supported ? true : null,
        );
        $this->dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $this->owner->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);

        $this->actingAs($this->owner);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dungeonRoute->delete();
        $this->owner->delete();

        parent::tearDown();
    }

    #[Test]
    public function mdtExport_givenTheExportThrowsAnException_returnsBadRequestAndLogsAnError(): void
    {
        // Arrange
        $this->mockExportThrowing(new RuntimeException('export failed'));
        $logSpy = Log::spy();

        // Act
        $response = $this->getJson($this->signedMdtExportUrl());

        // Assert
        $response->assertStatus(StatusCode::BAD_REQUEST);
        $this->assertSame(__('controller.apidungeonroute.mdt_generate_failed'), $response->json('message'));
        $logSpy->shouldHaveReceived('error')->once()->withArgs(static fn(string $message) => $message === 'MDT export error: export failed');
    }

    #[Test]
    public function mdtExport_givenTheLuaExtensionIsMissing_returnsInternalServerErrorWithTheConfigurationMessage(): void
    {
        // Arrange
        $this->mockExportThrowing(new Error("Class 'Lua' not found"));

        // Act
        $response = $this->getJson($this->signedMdtExportUrl());

        // Assert
        $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
        $this->assertSame(__('controller.apidungeonroute.mdt_generate_no_lua'), $response->json('message'));
    }

    #[Test]
    public function mdtExport_givenAnyOtherError_rethrowsIt(): void
    {
        // Arrange
        $this->withoutExceptionHandling();
        $error = new Error('something else broke');
        $this->mockExportThrowing($error);

        // Act
        $thrown = null;

        try {
            $this->getJson($this->signedMdtExportUrl());
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }

        // Assert
        $this->assertSame($error, $thrown);
    }

    private function mockExportThrowing(Throwable $throwable): void
    {
        $exportService = Mockery::mock(MDTExportStringServiceInterface::class);
        $exportService->shouldReceive('setDungeonRoute')->andReturnSelf();
        $exportService->shouldReceive('getEncodedString')->once()->andThrow($throwable);
        $this->app->instance(MDTExportStringServiceInterface::class, $exportService);
    }

    private function signedMdtExportUrl(): string
    {
        return URL::temporarySignedRoute(
            'api.dungeonroute.mdtexport',
            now()->addHours(config('keystoneguru.mdt.export_url_expiry_hours')),
            [
                'dungeonRoute' => $this->dungeonRoute,
                'useCache'     => 1,
            ],
            absolute: false,
        );
    }
}
