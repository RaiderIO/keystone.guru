<?php

namespace Tests\Feature\Http\Requests;

use App\Http\Requests\AdminToolsCombatLogRouteEnemyFailuresRequest;
use App\Http\Requests\AdminToolsCombatLogRouteEnemyResolutionsRequest;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Redirector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AdminTools')]
#[Group('FormRequest')]
#[Group(Tier::FULL)]
final class ResolvesCombatLogRouteMappingVersionTest extends PublicTestCase
{
    private const int ADMIN_USER_ID = 1;

    /**
     * @param class-string<FormRequest> $requestClass
     */
    #[Test]
    #[DataProvider('requestClassProvider')]
    public function validateResolved_givenDungeonWithoutCurrentMappingVersion_throwsNotFound(string $requestClass): void
    {
        // Arrange
        $request = $this->createRequest($requestClass, null);

        // Assert
        $this->expectException(NotFoundHttpException::class);

        // Act
        $request->validateResolved();
    }

    /**
     * @param class-string<FormRequest> $requestClass
     */
    #[Test]
    #[DataProvider('requestClassProvider')]
    public function validateResolved_givenDungeonWithCurrentMappingVersion_returnsThatMappingVersion(string $requestClass): void
    {
        // Arrange
        $mappingVersion = MappingVersion::query()->firstOrFail();
        $request        = $this->createRequest($requestClass, $mappingVersion);

        // Act
        $request->validateResolved();

        // Assert
        /** @var AdminToolsCombatLogRouteEnemyFailuresRequest|AdminToolsCombatLogRouteEnemyResolutionsRequest $request */
        $this->assertSame($mappingVersion->id, $request->getMappingVersion()->id);
    }

    /**
     * @return array<string, array{class-string<FormRequest>}>
     */
    public static function requestClassProvider(): array
    {
        return [
            'enemy failures'    => [AdminToolsCombatLogRouteEnemyFailuresRequest::class],
            'enemy resolutions' => [AdminToolsCombatLogRouteEnemyResolutionsRequest::class],
        ];
    }

    /**
     * @param class-string<FormRequest> $requestClass
     */
    private function createRequest(string $requestClass, ?MappingVersion $currentMappingVersion): FormRequest
    {
        $admin = User::findOrFail(self::ADMIN_USER_ID);
        $this->be($admin);

        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['getCurrentMappingVersion']);
        $dungeon->setAttribute('id', $currentMappingVersion->dungeon_id ?? Dungeon::query()->firstOrFail()->id);
        $dungeon->method('getCurrentMappingVersion')->willReturn($currentMappingVersion);

        $requestViewContext = $this->createStub(RequestViewContextInterface::class);
        $requestViewContext->method('getCurrentDungeonContext')->willReturn($dungeon);
        $requestViewContext->method('getCurrentUserGameVersion')->willReturn(GameVersion::getDefaultGameVersion());
        $this->app->instance(RequestViewContextInterface::class, $requestViewContext);

        $request = $requestClass::create('/', 'GET');
        $request->setContainer($this->app)
            ->setRedirector($this->app->make(Redirector::class))
            ->setUserResolver(static fn() => $admin);

        return $request;
    }
}
