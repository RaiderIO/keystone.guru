<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Dungeon;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\Enums\DiscoverCategory;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * Which discover query htmlsearchcategory() runs per category, and its empty result.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerHtmlSearchCategoryTest extends AjaxPublicTestCase
{
    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->addRole(Role::ROLE_USER);
        $this->actingAs($this->user);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->user->delete();

        parent::tearDown();
    }

    #[Test]
    public function htmlsearchcategory_givenNewCategoryAndAnActiveDungeon_returnsNoContentForTheEmptyNewRoutesOfThatDungeon(): void
    {
        // Arrange
        /** @var Dungeon $dungeon */
        $dungeon         = Dungeon::active()->orderBy('id')->firstOrFail();
        $discoverService = $this->mockDiscoverService();
        $discoverService->shouldReceive('newByDungeon')->once()->withArgs(static fn(Dungeon $given) => $given->id === $dungeon->id)->andReturn(collect());
        $discoverService->shouldNotReceive('category');

        // Act
        $response = $this->get(sprintf('/ajax/search/new?dungeon=%d', $dungeon->id));

        // Assert
        $response->assertNoContent();
    }

    #[Test]
    public function htmlsearchcategory_givenNewCategoryWithoutDungeon_returnsNoContentForTheEmptyNewRoutes(): void
    {
        // Arrange
        $discoverService = $this->mockDiscoverService();
        $discoverService->shouldReceive('category')->once()->with(DiscoverCategory::New, null)->andReturn(collect());
        $discoverService->shouldNotReceive('newByDungeon');

        // Act
        $response = $this->get('/ajax/search/new');

        // Assert
        $response->assertNoContent();
    }

    #[Test]
    public function htmlsearchcategory_givenAnUnknownCategory_returnsNoContentWithoutQuerying(): void
    {
        // Arrange
        $discoverService = $this->mockDiscoverService();
        $discoverService->shouldNotReceive('category', 'newByDungeon', 'popularByDungeon');

        // Act
        $response = $this->get('/ajax/search/not-a-category');

        // Assert
        $response->assertNoContent();
    }

    /**
     * @return MockInterface&DiscoverServiceInterface
     */
    private function mockDiscoverService(): MockInterface
    {
        /** @var MockInterface&DiscoverServiceInterface $discoverService */
        $discoverService = Mockery::mock(DiscoverServiceInterface::class);
        $discoverService->shouldReceive('excludeTeam', 'withBuilder', 'withExpansion', 'withGameVersion')->andReturnSelf();
        $this->app->instance(DiscoverServiceInterface::class, $discoverService);

        return $discoverService;
    }
}
