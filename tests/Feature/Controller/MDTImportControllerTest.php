<?php

namespace Tests\Feature\Controller;

use App\Http\Requests\MDT\ImportStringFormRequest;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\MDTImport;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use Exception;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\GeneratesDungeonRoutes;
use Tests\Fixtures\MDTPasteFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('MDT')]
#[Group('MDTImportController')]
final class MDTImportControllerTest extends PublicTestCase
{
    use GeneratesDungeonRoutes;

    #[Test]
    public function import_givenImportStringOverSizeLimit_returnsUnprocessableWithFieldError(): void
    {
        // Arrange
        $importString = str_repeat('a', ImportStringFormRequest::IMPORT_STRING_MAX_LENGTH + 1);

        // Act
        $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
            'import_string' => $importString,
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['import_string']);
    }

    #[Test]
    public function import_givenImportStringAtSizeLimit_passesValidation(): void
    {
        // Arrange - a string of the maximum length that is not an MDT string: it must get past
        // validation and be rejected by the import itself instead
        $importString = str_repeat('a', ImportStringFormRequest::IMPORT_STRING_MAX_LENGTH);

        // Act
        $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
            'import_string' => $importString,
        ]);

        // Assert
        $response->assertBadRequest();
        $response->assertJson(['message' => __('controller.mdtimport.error.mdt_string_parsing_failed')]);
    }

    #[Test]
    #[DataProvider('details_givenMangledMdt2String_returnsMessageForThatDefect_Provider')]
    public function details_givenMangledMdt2String_returnsMessageForThatDefect(string $importString, string $expectedMessageKey): void
    {
        // Act
        $response = $this->withHeader('X-Requested-With', 'XMLHttpRequest')->postJson(route('mdt.details'), [
            'import_string' => $importString,
        ]);

        // Assert
        $response->assertBadRequest();
        $response->assertJson(['message' => __($expectedMessageKey)]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function details_givenMangledMdt2String_returnsMessageForThatDefect_Provider(): array
    {
        return [
            'truncated'                => [MDTPasteFixtures::truncatedMdt2String(1000), 'exceptions.mdt.mdt_string_truncated'],
            'pasted into itself'       => [MDTPasteFixtures::mdt2StringPastedIntoItself(), 'exceptions.mdt.mdt_string_pasted_twice'],
            'garbage after the prefix' => [MDTPasteFixtures::mdt2StringWithGarbagePayload(), 'controller.mdtimport.error.mdt_string_parsing_failed'],
        ];
    }

    #[Test]
    #[DataProvider('import_givenMangledMdt2String_returnsMessageForThatDefectAndRecordsTheFailure_Provider')]
    public function import_givenMangledMdt2String_returnsMessageForThatDefectAndRecordsTheFailure(
        string $importString,
        string $expectedMessageKey,
        string $expectedRecordedError,
    ): void {
        try {
            // Act
            $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
                'import_string' => $importString,
            ]);

            // Assert
            $response->assertBadRequest();
            $response->assertJson(['message' => __($expectedMessageKey)]);
            $this->assertSame(
                [__($expectedRecordedError)],
                MDTImport::query()->where('import_string', $importString)->pluck('error')->all(),
            );
        } finally {
            MDTImport::query()->where('import_string', $importString)->delete();
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function import_givenMangledMdt2String_returnsMessageForThatDefectAndRecordsTheFailure_Provider(): array
    {
        return [
            'truncated' => [
                MDTPasteFixtures::truncatedMdt2String(1000),
                'exceptions.mdt.mdt_string_truncated',
                'exceptions.mdt.mdt_string_truncated',
            ],
            'pasted into itself' => [
                MDTPasteFixtures::mdt2StringPastedIntoItself(),
                'exceptions.mdt.mdt_string_pasted_twice',
                'exceptions.mdt.mdt_string_pasted_twice',
            ],
            'garbage after the prefix' => [
                MDTPasteFixtures::mdt2StringWithGarbagePayload(),
                'controller.mdtimport.error.mdt_string_parsing_failed',
                'services.mdt.io.import_string.unable_to_decode_mdt_import_string',
            ],
        ];
    }

    #[Test]
    public function import_givenTheImportThrows_returnsAGenericErrorWithoutTheExceptionMessage(): void
    {
        // Arrange
        config(['app.debug' => false]);
        $exceptionMessage       = 'SQLSTATE[42S22]: Column not found: 1054 Unknown column secret_column';
        $mdtImportStringService = $this->createMock(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $mdtImportStringService->method('getDungeonRoute')->willThrowException(new Exception($exceptionMessage));
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);
        $logSpy = Log::spy();

        // Act
        $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
            'import_string' => 'not-an-mdt-string',
        ]);

        // Assert
        $response->assertBadRequest();
        $response->assertJson(['message' => __('controller.mdtimport.error.invalid_mdt_string')]);
        $this->assertStringNotContainsString('secret_column', $response->content());
        $logSpy->shouldHaveReceived('error', [$exceptionMessage]);
    }

    #[Test]
    public function details_givenUserOnAnotherGameVersion_readsTheStringAgainstThatGameVersion(): void
    {
        // Arrange
        $classicEra             = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $user                   = User::factory()->create(['game_version_id' => $classicEra->id]);
        $mdtImportStringService = $this->createMock(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $passedGameVersion = null;
        $mdtImportStringService->expects($this->once())
            ->method('getDetails')
            ->willReturnCallback(static function (...$arguments) use (&$passedGameVersion): never {
                $passedGameVersion = $arguments[3] ?? null;

                throw new InvalidMDTStringException();
            });
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        try {
            // Act
            $response = $this->actingAs($user)->postJson(route('mdt.details'), [
                'import_string' => 'not-an-mdt-string',
            ], ['X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertBadRequest();
            $this->assertSame($classicEra->id, $passedGameVersion?->id);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function import_givenUserOnAnotherGameVersion_buildsTheRouteAgainstThatGameVersion(): void
    {
        // Arrange
        $classicEra             = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $user                   = User::factory()->create(['game_version_id' => $classicEra->id]);
        $mdtImportStringService = $this->createMock(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $passedGameVersion = null;
        $mdtImportStringService->expects($this->once())
            ->method('getDungeonRoute')
            ->willReturnCallback(static function (...$arguments) use (&$passedGameVersion): never {
                $passedGameVersion = $arguments[8] ?? null;

                throw new InvalidMDTStringException();
            });
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        try {
            // Act
            $response = $this->actingAs($user)->postJson(route('dungeonroute.new.mdtimport'), [
                'import_string'      => 'not-an-mdt-string',
                'mdt_import_sandbox' => true,
            ]);

            // Assert
            $response->assertBadRequest();
            $this->assertSame($classicEra->id, $passedGameVersion?->id);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function import_givenAGuest_importsTheRouteAsASandboxRoute(): void
    {
        // Arrange - a guest asking for a non-sandbox route still gets a sandbox one
        $sourceRoute          = $this->getMDTCompatibleNonFacadeDungeonRoute(['author_id' => 1, 'expires_at' => null]);
        $highestRouteIdBefore = (int)DungeonRoute::query()->max('id');

        try {
            // Act
            $response = $this->post(route('dungeonroute.new.mdtimport'), [
                'import_string'      => $this->exportToString($sourceRoute),
                'mdt_import_sandbox' => 0,
            ]);

            // Assert
            $this->assertSame(1, DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->count());
            $importedRoute = DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->firstOrFail();
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $importedRoute->dungeon,
                'dungeonroute' => $importedRoute,
                'title'        => $importedRoute->getTitleSlug(),
            ]));
            $this->assertTrue($importedRoute->isSandbox());
        } finally {
            DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->get()->each->delete();
            $sourceRoute->delete();
        }
    }

    #[Test]
    public function import_givenAUserAtTheirRouteLimit_showsTheLimitReachedPageAndImportsNothing(): void
    {
        // Arrange
        $sourceRoute = $this->getMDTCompatibleNonFacadeDungeonRoute(['author_id' => 1, 'expires_at' => null]);
        $user        = $this->createUserWithRoutes(1);
        config(['keystoneguru.registered_user_dungeonroute_limit' => 1]);
        $highestRouteIdBefore = (int)DungeonRoute::query()->max('id');

        try {
            // Act
            $response = $this->actingAs($user)->post(route('dungeonroute.new.mdtimport'), [
                'import_string'      => $this->exportToString($sourceRoute),
                'mdt_import_sandbox' => 0,
            ]);

            // Assert
            $response->assertOk();
            $response->assertViewIs('dungeonroute.limitreached');
            $this->assertSame(0, DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->count());
        } finally {
            DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->get()->each->delete();
            DungeonRoute::query()->where('author_id', $user->id)->get()->each->delete();
            $sourceRoute->delete();
            $user->delete();
        }
    }

    #[Test]
    public function import_givenAUserUnderTheirRouteLimit_importsTheRouteForThatUser(): void
    {
        // Arrange
        $sourceRoute = $this->getMDTCompatibleNonFacadeDungeonRoute(['author_id' => 1, 'expires_at' => null]);
        $user        = $this->createUserWithRoutes(1);
        config(['keystoneguru.registered_user_dungeonroute_limit' => 2]);
        $highestRouteIdBefore = (int)DungeonRoute::query()->max('id');

        try {
            // Act
            $response = $this->actingAs($user)->post(route('dungeonroute.new.mdtimport'), [
                'import_string'      => $this->exportToString($sourceRoute),
                'mdt_import_sandbox' => 0,
            ]);

            // Assert
            $this->assertSame(1, DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->count());
            $importedRoute = DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->firstOrFail();
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $importedRoute->dungeon,
                'dungeonroute' => $importedRoute,
                'title'        => $importedRoute->getTitleSlug(),
            ]));
            $this->assertSame($user->id, $importedRoute->author_id);
            $this->assertFalse($importedRoute->isSandbox());
        } finally {
            DungeonRoute::query()->where('id', '>', $highestRouteIdBefore)->get()->each->delete();
            DungeonRoute::query()->where('author_id', $user->id)->get()->each->delete();
            $sourceRoute->delete();
            $user->delete();
        }
    }

    #[Test]
    public function import_givenATeamTheUserIsAPlainMemberOf_returnsUnprocessableWithFieldError(): void
    {
        // Arrange - a plain member may not add routes to the team
        $user = $this->createUserWithRoutes(0);
        $team = $this->createTeamWith($user, TeamUser::ROLE_MEMBER);

        try {
            // Act
            $response = $this->actingAs($user)->postJson(route('dungeonroute.new.mdtimport'), [
                'import_string'      => 'not an mdt string',
                'mdt_import_sandbox' => 0,
                'team_id'            => $team->id,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['team_id']);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function import_givenATeamTheUserIsACollaboratorOf_passesValidation(): void
    {
        // Arrange - not an MDT string, so a request that gets past validation is rejected by the import
        $user = $this->createUserWithRoutes(0);
        $team = $this->createTeamWith($user, TeamUser::ROLE_COLLABORATOR);

        try {
            // Act
            $response = $this->actingAs($user)->postJson(route('dungeonroute.new.mdtimport'), [
                'import_string'      => 'not an mdt string',
                'mdt_import_sandbox' => 0,
                'team_id'            => $team->id,
            ]);

            // Assert
            $response->assertBadRequest();
            $response->assertJson(['message' => __('controller.mdtimport.error.mdt_string_parsing_failed')]);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    private function createTeamWith(User $user, string $role): Team
    {
        $team = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('MDT import test %s', uniqid()),
            'description'  => 'Created by MDTImportControllerTest',
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
            'default_role' => TeamUser::ROLE_MEMBER,
        ]);

        $team->addMember($user, $role);

        return $team;
    }

    private function createUserWithRoutes(int $routeCount): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        DungeonRoute::factory()->count($routeCount)->create(['author_id' => $user->id, 'expires_at' => null]);

        return $user;
    }

    private function exportToString(DungeonRoute $dungeonRoute): string
    {
        return app()->make(MDTExportStringServiceInterface::class)
            ->setDungeonRoute($dungeonRoute)
            ->getEncodedString(collect());
    }
}
