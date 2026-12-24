<?php

namespace Tests\Feature\Controller\Api\V1\APITelemetryGaugeController;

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
 * Fixtures sit in March 2010, long before any sample the seeded test database can hold, with the requested range
 * being the 10th and 11th and a decoy just outside it on either side.
 */
#[Group('Controller')]
#[Group('API')]
#[Group('Telemetry')]
#[Group('APITelemetryGauge')]
#[Group(Tier::FULL)]
final class APITelemetryGaugeControllerTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string FIRST_DAY = '2010-03-10';

    private const string LAST_DAY = '2010-03-11';

    private const string NAME = 'test-6203-size';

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
    public function index_givenGaugesInRange_returnsAverageMaximumAndLatestPerGauge(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 10, '2010-03-10 08:05:00', 'default');
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 30, '2010-03-10 08:55:00', 'default');
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 5, '2010-03-11 23:30:00', 'default');
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 7, '2010-03-10 09:00:00', 'long');
        $this->createSample(TelemetryMetric::MEASUREMENT_USER_COUNT, 100, '2010-03-10 00:00:00');
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 99999, '2010-03-09 23:59:59', 'default');
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 99999, '2010-03-12 00:00:00', 'default');
        $this->createSample(TelemetryMetric::MEASUREMENT_SCHEDULER, 99999, '2010-03-10 12:00:00');

        // Act
        $response = $this->getGauges(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $response->assertExactJson(['data' => [
            'from'        => self::FIRST_DAY,
            'to'          => self::LAST_DAY,
            'bucket'      => 'hour',
            'measurement' => null,
            'gauges'      => [
                [
                    'measurement' => TelemetryMetric::MEASUREMENT_QUEUE,
                    'name'        => self::NAME,
                    'tag'         => 'default',
                    'latest'      => ['value' => 5, 'recorded_at' => Carbon::parse('2010-03-11 23:30:00')->toIso8601String()],
                    'points'      => [
                        ['bucket' => '2010-03-10 08:00', 'average' => 20, 'maximum' => 30],
                        ['bucket' => '2010-03-11 23:00', 'average' => 5, 'maximum' => 5],
                    ],
                ],
                [
                    'measurement' => TelemetryMetric::MEASUREMENT_QUEUE,
                    'name'        => self::NAME,
                    'tag'         => 'long',
                    'latest'      => ['value' => 7, 'recorded_at' => Carbon::parse('2010-03-10 09:00:00')->toIso8601String()],
                    'points'      => [
                        ['bucket' => '2010-03-10 09:00', 'average' => 7, 'maximum' => 7],
                    ],
                ],
                [
                    'measurement' => TelemetryMetric::MEASUREMENT_USER_COUNT,
                    'name'        => self::NAME,
                    'tag'         => null,
                    'latest'      => ['value' => 100, 'recorded_at' => Carbon::parse('2010-03-10 00:00:00')->toIso8601String()],
                    'points'      => [
                        ['bucket' => '2010-03-10 00:00', 'average' => 100, 'maximum' => 100],
                    ],
                ],
            ],
        ]]);
    }

    #[Test]
    public function index_givenMeasurement_returnsOnlyThatMeasurement(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createSample(TelemetryMetric::MEASUREMENT_QUEUE, 10, '2010-03-10 08:00:00', 'default');
        $this->createSample(TelemetryMetric::MEASUREMENT_USER_COUNT, 100, '2010-03-10 08:00:00');

        // Act
        $response = $this->getGauges([
            'measurement' => TelemetryMetric::MEASUREMENT_USER_COUNT,
            'from'        => self::FIRST_DAY,
            'to'          => self::LAST_DAY,
        ], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame(TelemetryMetric::MEASUREMENT_USER_COUNT, $response->json('data.measurement'));
        $this->assertSame([TelemetryMetric::MEASUREMENT_USER_COUNT], array_column($response->json('data.gauges'), 'measurement'));
    }

    #[Test]
    public function index_givenDayBucket_returnsOnePointPerDay(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createSample(TelemetryMetric::MEASUREMENT_MYSQL, 10, '2010-03-10 01:00:00');
        $this->createSample(TelemetryMetric::MEASUREMENT_MYSQL, 30, '2010-03-10 22:00:00');

        // Act
        $response = $this->getGauges(['bucket' => 'day', 'from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame('day', $response->json('data.bucket'));
        $this->assertEquals(
            [['bucket' => self::FIRST_DAY, 'average' => 20, 'maximum' => 30]],
            $response->json('data.gauges.0.points'),
        );
    }

    #[Test]
    public function index_givenSchedulerMeasurement_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getGauges(['measurement' => TelemetryMetric::MEASUREMENT_SCHEDULER], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertNotNull($response->json('data.measurement'));
    }

    #[Test]
    public function index_givenUnknownBucket_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getGauges(['bucket' => 'minute'], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertNotNull($response->json('data.bucket'));
    }

    #[Test]
    public function index_givenRangeOf32Days_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getGauges(['from' => '2010-03-01', 'to' => '2010-04-01'], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.day_range.range_too_long', ['max' => 31])], $response->json('data.to'));
    }

    #[Test]
    public function index_givenNoCredentials_returnsForbidden(): void
    {
        // Act
        $response = $this->getJson(route('api.v1.telemetry.gauges.index'));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenRegularUser_returnsForbidden(): void
    {
        // Act - the same request passes for an admin and an AI agent, so only the role can refuse this
        $response = $this->getGauges([], $this->bearerOf(Role::ROLE_USER));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenAiAgent_returnsOk(): void
    {
        // Act
        $response = $this->getGauges([], $this->bearerOf(Role::ROLE_AI_AGENT));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenAdminTokenWithoutTheAdminScope_returnsForbidden(): void
    {
        // Act - an admin passes the role gate, so only the missing scope can refuse this
        $response = $this->getGauges([], $this->bearerOf(Role::ROLE_ADMIN, [ApiTokenScope::RoutesRead->value]));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
        $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::Admin->value])]);
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function getGauges(array $query, array $headers): TestResponse
    {
        return $this->getJson(route('api.v1.telemetry.gauges.index', $query), $headers);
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

    private function createSample(string $measurement, float $value, string $recordedAt, ?string $tag = null): void
    {
        $metric = TelemetryMetric::factory()->create([
            'measurement' => $measurement,
            'name'        => self::NAME,
            'tag'         => $tag,
            'value'       => $value,
            'recorded_at' => $recordedAt,
        ]);
        $this->createdMetricIds[] = $metric->id;
    }
}
