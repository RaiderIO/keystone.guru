<?php

namespace Tests\Feature\Controller;

use App\Http\Requests\MDT\ImportStringFormRequest;
use App\Logic\MDT\Exception\CliWeakaurasParserNotFoundException;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringParseException;
use App\Logic\MDT\Exception\MDTStringTruncatedException;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\MDTImport;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use Exception;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\GeneratesDungeonRoutes;
use Tests\Fixtures\MDTPasteFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MDT')]
#[Group('MDTImportController')]
#[Group(Tier::FULL)]
final class MDTImportControllerTest extends PublicTestCase
{
    use GeneratesDungeonRoutes;

    private const string EXCEPTION_MESSAGE = 'Thrown by the mocked import';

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
    public function import_givenAStringThatIsNotValidUtf8_returnsToTheFormWithAFieldErrorAndRecordsNothing(): void
    {
        // Arrange - posted as a form: JSON cannot carry these bytes
        $lastMdtImportId = (int)MDTImport::query()->max('id');

        // Act
        $response = $this->from(route('home'))->post(route('dungeonroute.new.mdtimport'), [
            'import_string' => "\xC0\xA7\xC0\xA2",
        ]);

        // Assert
        $response->assertRedirect(route('home'));
        $response->assertSessionHasErrors(['import_string' => __('rules.valid_utf8_rule.invalid')]);
        $this->assertSame(0, MDTImport::query()->where('id', '>', $lastMdtImportId)->count());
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
        $mdtImportStringService = $this->createStub(MDTImportStringServiceInterface::class);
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

    /**
     * @param class-string<Exception> $exceptionClass
     */
    #[Test]
    #[DataProvider('details_givenTheServiceThrows_returnsTheResponseForThatException_Provider')]
    public function details_givenTheServiceThrows_returnsTheResponseForThatException(
        string  $exceptionClass,
        bool    $debug,
        string  $expectedMessageKey,
        ?string $expectedMessageArgument,
    ): void {
        // Arrange
        config(['app.debug' => $debug]);
        $mdtImportStringService = $this->createStub(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $mdtImportStringService->method('getDetails')->willThrowException(new $exceptionClass(self::EXCEPTION_MESSAGE));
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        // Act
        $response = $this->withHeader('X-Requested-With', 'XMLHttpRequest')->postJson(route('mdt.details'), [
            'import_string' => 'not-an-mdt-string',
        ]);

        // Assert
        $response->assertBadRequest();
        $response->assertJson(['message' => $this->expectedMessage($expectedMessageKey, $expectedMessageArgument)]);
    }

    /**
     * @return array<string, array{class-string<Exception>, bool, string, string|null}>
     */
    public static function details_givenTheServiceThrows_returnsTheResponseForThatException_Provider(): array
    {
        return [
            'paste defect'                      => [MDTStringTruncatedException::class, false, 'exceptions.mdt.mdt_string_truncated', null],
            'parse failure'                     => [MDTStringParseException::class, false, 'controller.mdtimport.error.mdt_string_parsing_failed', null],
            'unrecognised format'               => [InvalidMDTStringException::class, false, 'controller.mdtimport.error.mdt_string_format_not_recognized', null],
            'missing cli parser'                => [CliWeakaurasParserNotFoundException::class, false, 'controller.mdtimport.error.cli_weakauras_parser_not_found', null],
            'any other exception, in debug'     => [Exception::class, true, 'controller.mdtimport.error.invalid_mdt_string_exception', self::EXCEPTION_MESSAGE],
            'any other exception, not in debug' => [Exception::class, false, 'controller.admintools.error.invalid_mdt_string', null],
        ];
    }

    /**
     * @param class-string<Exception> $exceptionClass
     */
    #[Test]
    #[DataProvider('import_givenTheServiceThrowsAnMdtStringException_returnsTheMessageForThatException_Provider')]
    public function import_givenTheServiceThrowsAnMdtStringException_returnsTheMessageForThatException(
        string $exceptionClass,
        string $expectedMessageKey,
    ): void {
        // Arrange
        config(['app.debug' => false]);
        $mdtImportStringService = $this->createStub(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $mdtImportStringService->method('getDungeonRoute')->willThrowException(new $exceptionClass(self::EXCEPTION_MESSAGE));
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        // Act
        $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
            'import_string' => 'not-an-mdt-string',
        ]);

        // Assert
        $response->assertBadRequest();
        $response->assertJson(['message' => __($expectedMessageKey)]);
    }

    /**
     * @return array<string, array{class-string<Exception>, string}>
     */
    public static function import_givenTheServiceThrowsAnMdtStringException_returnsTheMessageForThatException_Provider(): array
    {
        return [
            'paste defect'        => [MDTStringTruncatedException::class, 'exceptions.mdt.mdt_string_truncated'],
            'parse failure'       => [MDTStringParseException::class, 'controller.mdtimport.error.mdt_string_parsing_failed'],
            'unrecognised format' => [InvalidMDTStringException::class, 'controller.mdtimport.error.mdt_string_format_not_recognized'],
        ];
    }

    #[Test]
    public function import_givenTheImportThrowsInDebugMode_rethrowsTheException(): void
    {
        // Arrange
        config(['app.debug' => true]);
        $mdtImportStringService = $this->createStub(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $mdtImportStringService->method('getDungeonRoute')->willThrowException(new Exception(self::EXCEPTION_MESSAGE));
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        // Act
        $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
            'import_string' => 'not-an-mdt-string',
        ]);

        // Assert
        $response->assertInternalServerError();
        $response->assertJson(['message' => self::EXCEPTION_MESSAGE, 'exception' => Exception::class]);
    }

    #[Test]
    #[DataProvider('import_givenTheImportThrows_reportsTheExceptionOnlyForAnMdtString_Provider')]
    public function import_givenTheImportThrows_reportsTheExceptionOnlyForAnMdtString(string $importString, bool $expectedReported): void
    {
        // Arrange
        config(['app.debug' => false]);
        Exceptions::fake();
        $mdtImportStringService = $this->createStub(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $mdtImportStringService->method('getDungeonRoute')->willThrowException(new Exception(self::EXCEPTION_MESSAGE));
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        // Act
        $response = $this->postJson(route('dungeonroute.new.mdtimport'), [
            'import_string' => $importString,
        ]);

        // Assert
        $response->assertBadRequest();
        $isTheMockedException = static fn(Exception $exception): bool => $exception->getMessage() === self::EXCEPTION_MESSAGE;
        if ($expectedReported) {
            Exceptions::assertReported($isTheMockedException);
        } else {
            Exceptions::assertNotReported($isTheMockedException);
        }
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function import_givenTheImportThrows_reportsTheExceptionOnlyForAnMdtString_Provider(): array
    {
        return [
            'an mdt string'     => ['!~MDT2~abc', true],
            'not an mdt string' => ['not-an-mdt-string', false],
        ];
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
        $team = $this->createTeamWith($user, TeamUserRole::Member);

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
        $team = $this->createTeamWith($user, TeamUserRole::Collaborator);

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

    private function createTeamWith(User $user, TeamUserRole $role): Team
    {
        $team = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('MDT import test %s', uniqid()),
            'description'  => 'Created by MDTImportControllerTest',
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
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

    private function expectedMessage(string $key, ?string $argument): string
    {
        return $argument === null ? __($key) : sprintf(__($key), $argument);
    }
}
