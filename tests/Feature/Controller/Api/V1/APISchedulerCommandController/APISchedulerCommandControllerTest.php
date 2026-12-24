<?php

namespace Tests\Feature\Controller\Api\V1\APISchedulerCommandController;

use App\Models\Laratrust\Role;
use App\Models\Telemetry\TelemetryMetric;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Fixtures sit in March 2010, long before any run the seeded test database can hold, with the requested range
 * being the 10th and 11th and a decoy just outside it on either side.
 */
#[Group('Controller')]
#[Group('API')]
#[Group('Telemetry')]
#[Group('APISchedulerCommand')]
#[Group(Tier::FULL)]
final class APISchedulerCommandControllerTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string FIRST_DAY = '2010-03-10';

    private const string LAST_DAY = '2010-03-11';

    private const string COMMAND_CHEAP = 'test-6198:cheap';

    private const string COMMAND_COSTLY = 'test-6198:costly';

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, int> */
    private array $createdMetricIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->usePassportKeys();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            TelemetryMetric::query()->whereIn('id', $this->createdMetricIds)->delete();
            foreach ($this->createdUsers as $user) {
                Passport::token()->newQuery()->where('user_id', $user->id)->delete();
                $user->syncRoles([]);
                $user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function index_givenRunsInRange_returnsOneSummaryPerCommandMostTotalTimeFirst(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-10 00:00:00');
        $this->createRun(self::COMMAND_CHEAP, 300, '2010-03-11 23:59:59', false);
        $this->createRun(self::COMMAND_COSTLY, 1000, '2010-03-10 12:00:00');
        $this->createRun(self::COMMAND_CHEAP, 99999, '2010-03-09 23:59:59');
        $this->createRun(self::COMMAND_CHEAP, 99999, '2010-03-12 00:00:00');
        $this->createRun(self::COMMAND_CHEAP, 99999, '2010-03-10 12:00:00', measurement: TelemetryMetric::MEASUREMENT_MYSQL);

        // Act
        $response = $this->getRuns(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $response->assertExactJson(['data' => [
            'from'     => self::FIRST_DAY,
            'to'       => self::LAST_DAY,
            'commands' => [
                [
                    'command'      => self::COMMAND_COSTLY,
                    'runs'         => 1,
                    'failed_runs'  => 0,
                    'total_ms'     => 1000,
                    'average_ms'   => 1000,
                    'minimum_ms'   => 1000,
                    'maximum_ms'   => 1000,
                    'first_run_at' => Carbon::parse('2010-03-10 12:00:00')->toIso8601String(),
                    'last_run_at'  => Carbon::parse('2010-03-10 12:00:00')->toIso8601String(),
                ],
                [
                    'command'      => self::COMMAND_CHEAP,
                    'runs'         => 2,
                    'failed_runs'  => 1,
                    'total_ms'     => 400,
                    'average_ms'   => 200,
                    'minimum_ms'   => 100,
                    'maximum_ms'   => 300,
                    'first_run_at' => Carbon::parse('2010-03-10 00:00:00')->toIso8601String(),
                    'last_run_at'  => Carbon::parse('2010-03-11 23:59:59')->toIso8601String(),
                ],
            ],
        ]]);
    }

    #[Test]
    public function index_givenNoDates_returnsTheLastSevenDays(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getRuns([], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame(Carbon::today()->subDays(6)->toDateString(), $response->json('data.from'));
        $this->assertSame(Carbon::today()->toDateString(), $response->json('data.to'));
    }

    #[Test]
    public function index_givenFromAfterTo_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getRuns(['from' => self::LAST_DAY, 'to' => self::FIRST_DAY], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.day_range.from_after_to')], $response->json('data.from'));
    }

    #[Test]
    public function index_givenRangeOf32Days_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getRuns(['from' => '2010-03-01', 'to' => '2010-04-01'], $headers);

        // Assert - 2010-03-01 to 2010-04-01 covers 32 days, one more than the next test
        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.day_range.range_too_long', ['max' => 31])], $response->json('data.to'));
    }

    #[Test]
    public function index_givenRangeOf31Days_returnsOk(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getRuns(['from' => '2010-03-01', 'to' => '2010-03-31'], $headers);

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenNoCredentials_returnsForbidden(): void
    {
        // Act
        $response = $this->getJson(route('api.v1.telemetry.scheduler_commands.index'));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenRegularUser_returnsForbidden(): void
    {
        // Act - the same request passes for an admin and an AI agent, so only the role can refuse this
        $response = $this->getRuns([], $this->bearerOf(Role::ROLE_USER));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenAiAgent_returnsOk(): void
    {
        // Act
        $response = $this->getRuns([], $this->bearerOf(Role::ROLE_AI_AGENT));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenAdminTokenWithoutTheAdminScope_returnsForbidden(): void
    {
        // Act - an admin passes the role gate, so only the missing scope can refuse this
        $response = $this->getRuns([], $this->bearerOf(Role::ROLE_ADMIN, [ApiTokenScope::RoutesRead->value]));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
        $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::Admin->value])]);
    }

    #[Test]
    public function series_givenHourBucket_returnsAverageAndMaximumPerHourMarkingFailures(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-10 08:05:00');
        $this->createRun(self::COMMAND_CHEAP, 300, '2010-03-10 08:55:00');
        $this->createRun(self::COMMAND_CHEAP, 50, '2010-03-11 23:30:00', false);
        $this->createRun(self::COMMAND_COSTLY, 99999, '2010-03-10 08:30:00');
        $this->createRun(self::COMMAND_CHEAP, 99999, '2010-03-12 00:00:00', false);

        // Act
        $response = $this->getSeries(['command' => self::COMMAND_CHEAP, 'from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $response->assertExactJson(['data' => [
            'command' => self::COMMAND_CHEAP,
            'from'    => self::FIRST_DAY,
            'to'      => self::LAST_DAY,
            'bucket'  => 'hour',
            'points'  => [
                ['bucket' => '2010-03-10 08:00', 'average_ms' => 200, 'maximum_ms' => 300, 'has_failure' => false],
                ['bucket' => '2010-03-11 23:00', 'average_ms' => 50, 'maximum_ms' => 50, 'has_failure' => true],
            ],
        ]]);
    }

    #[Test]
    public function series_givenDayBucket_returnsOnePointPerDay(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-10 01:00:00');
        $this->createRun(self::COMMAND_CHEAP, 300, '2010-03-10 22:00:00');

        // Act
        $response = $this->getSeries(['command' => self::COMMAND_CHEAP, 'bucket' => 'day', 'from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame('day', $response->json('data.bucket'));
        $this->assertEquals(
            [['bucket' => self::FIRST_DAY, 'average_ms' => 200, 'maximum_ms' => 300, 'has_failure' => false]],
            $response->json('data.points'),
        );
    }

    #[Test]
    public function series_givenCommandWithoutRunsInRange_returnsNoPoints(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-12 00:00:00');

        // Act
        $response = $this->getSeries(['command' => self::COMMAND_CHEAP, 'from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame([], $response->json('data.points'));
    }

    #[Test]
    public function series_givenCommandThatNeverRan_returnsUnprocessable(): void
    {
        // Arrange - recorded under another measurement, so only the measurement condition can refuse it
        $headers = $this->bearerOf();
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-10 00:00:00', measurement: TelemetryMetric::MEASUREMENT_MYSQL);

        // Act
        $response = $this->getSeries(['command' => self::COMMAND_CHEAP], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertNotNull($response->json('data.command'));
    }

    #[Test]
    public function series_givenUnknownBucket_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-10 00:00:00');

        // Act
        $response = $this->getSeries(['command' => self::COMMAND_CHEAP, 'bucket' => 'minute'], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertNotNull($response->json('data.bucket'));
        $this->assertNull($response->json('data.command'));
    }

    #[Test]
    public function series_givenRegularUser_returnsForbidden(): void
    {
        // Arrange
        $this->createRun(self::COMMAND_CHEAP, 100, '2010-03-10 00:00:00');

        // Act
        $response = $this->getSeries(['command' => self::COMMAND_CHEAP], $this->bearerOf(Role::ROLE_USER));

        // Assert
        $response->assertForbidden();
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function getRuns(array $query, array $headers): TestResponse
    {
        return $this->getJson(route('api.v1.telemetry.scheduler_commands.index', $query), $headers);
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function getSeries(array $query, array $headers): TestResponse
    {
        return $this->getJson(route('api.v1.telemetry.scheduler_commands.series', $query), $headers);
    }

    /**
     * @param  array<int, string>    $scopes
     * @return array<string, string>
     */
    private function bearerOf(string $roleName = Role::ROLE_ADMIN, array $scopes = [ApiTokenScope::Admin->value]): array
    {
        $user                 = User::factory()->create();
        $this->createdUsers[] = $user;
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());

        $token = $roleName === Role::ROLE_USER
            ? $this->createTokenAsFormerAdmin($user, $scopes)
            : $user->createToken('test', $scopes)->accessToken;

        return ['Authorization' => sprintf('Bearer %s', $token)];
    }

    private function createRun(
        string $command,
        float  $durationMs,
        string $recordedAt,
        bool   $success = true,
        string $measurement = TelemetryMetric::MEASUREMENT_SCHEDULER,
    ): void {
        $metric = TelemetryMetric::factory()->create([
            'measurement' => $measurement,
            'name'        => $command,
            'value'       => $durationMs,
            'success'     => $success,
            'recorded_at' => $recordedAt,
        ]);
        $this->createdMetricIds[] = $metric->id;
    }
}
