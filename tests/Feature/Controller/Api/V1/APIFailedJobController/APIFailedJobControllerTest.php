<?php

namespace Tests\Feature\Controller\Api\V1\APIFailedJobController;

use App\Models\Laratrust\Role;
use App\Models\Queue\FailedJob;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Laravel\Passport\Passport;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Fixtures sit in March 2010, long before any failure the seeded test database can hold, with the requested range
 * being the 10th and 11th and a decoy just outside it on either side.
 */
#[Group('Controller')]
#[Group('API')]
#[Group('Queue')]
#[Group('APIFailedJob')]
#[Group(Tier::FULL)]
final class APIFailedJobControllerTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string FIRST_DAY = '2010-03-10';

    private const string LAST_DAY = '2010-03-11';

    private const string JOB_FREQUENT = 'Tests\\Fake6203\\FrequentlyFailingJob';

    private const string JOB_RARE = 'Tests\\Fake6203\\RarelyFailingJob';

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, int> */
    private array $createdFailedJobIds = [];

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
            FailedJob::query()->whereIn('id', $this->createdFailedJobIds)->delete();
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
    public function index_givenFailuresInRange_returnsOneSummaryPerJobClassAndQueueMostFailuresFirst(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createFailure(self::JOB_FREQUENT, 'default', '2010-03-11 23:59:59', "LogicException: the newest failure in /var/www/app/Jobs/Newest.php:12\nStack trace:\n#0 {main}");
        $this->createFailure(self::JOB_FREQUENT, 'default', '2010-03-10 00:00:00', "RuntimeException: an older failure in /var/www/app/Jobs/Older.php:34\nStack trace:\n#0 {main}");
        $this->createFailure(self::JOB_FREQUENT, 'long', '2010-03-10 12:00:00', "RuntimeException: on the long queue in /var/www/app/Jobs/Long.php:56\nStack trace:\n#0 {main}");
        $this->createFailure(self::JOB_RARE, 'default', '2010-03-10 06:00:00', "RuntimeException: rare in /var/www/app/Jobs/Rare.php:78\nStack trace:\n#0 {main}");
        $this->createFailure(self::JOB_RARE, 'default', '2010-03-09 23:59:59', "RuntimeException: before the range in /var/www/app/Jobs/Before.php:1\nStack trace:\n#0 {main}");
        $this->createFailure(self::JOB_FREQUENT, 'default', '2010-03-12 00:00:00', "RuntimeException: after the range in /var/www/app/Jobs/After.php:1\nStack trace:\n#0 {main}");

        // Act
        $response = $this->getFailedJobs(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $response->assertExactJson(['data' => [
            'from'        => self::FIRST_DAY,
            'to'          => self::LAST_DAY,
            'failed_jobs' => [
                [
                    'job_class'                 => self::JOB_FREQUENT,
                    'queue'                     => 'default',
                    'failures'                  => 2,
                    'first_failed_at'           => Carbon::parse('2010-03-10 00:00:00')->toIso8601String(),
                    'last_failed_at'            => Carbon::parse('2010-03-11 23:59:59')->toIso8601String(),
                    'latest_exception_class'    => 'LogicException',
                    'latest_exception_location' => '/var/www/app/Jobs/Newest.php:12',
                ],
                [
                    'job_class'                 => self::JOB_FREQUENT,
                    'queue'                     => 'long',
                    'failures'                  => 1,
                    'first_failed_at'           => Carbon::parse('2010-03-10 12:00:00')->toIso8601String(),
                    'last_failed_at'            => Carbon::parse('2010-03-10 12:00:00')->toIso8601String(),
                    'latest_exception_class'    => 'RuntimeException',
                    'latest_exception_location' => '/var/www/app/Jobs/Long.php:56',
                ],
                [
                    'job_class'                 => self::JOB_RARE,
                    'queue'                     => 'default',
                    'failures'                  => 1,
                    'first_failed_at'           => Carbon::parse('2010-03-10 06:00:00')->toIso8601String(),
                    'last_failed_at'            => Carbon::parse('2010-03-10 06:00:00')->toIso8601String(),
                    'latest_exception_class'    => 'RuntimeException',
                    'latest_exception_location' => '/var/www/app/Jobs/Rare.php:78',
                ],
            ],
        ]]);
    }

    #[Test]
    public function index_givenQueryExceptionWithUserData_returnsOnlyTheOutermostExceptionClassAndLocation(): void
    {
        // Arrange - a QueryException quotes its bindings in its message and wraps the PDOException that failed
        $headers        = $this->bearerOf();
        $pdoException   = new PDOException("SQLSTATE[23000]: Duplicate entry 'secret-pdo-6203'");
        $queryLine      = __LINE__ + 1;
        $queryException = new QueryException('mysql', 'insert into `users` (`email`) values (?)', ['secret-binding-6203'], $pdoException);
        $failedJob      = FailedJob::factory()->forJob(self::JOB_RARE)->create([
            'payload'   => (string)json_encode(['displayName' => self::JOB_RARE, 'data' => ['command' => 'secret-payload-6203']]),
            'exception' => (string)$queryException,
            'failed_at' => '2010-03-10 06:00:00',
        ]);
        $this->createdFailedJobIds[] = $failedJob->id;

        // Act
        $response = $this->getFailedJobs(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertStringNotContainsString('secret-payload-6203', (string)$response->getContent());
        $this->assertStringNotContainsString('secret-binding-6203', (string)$response->getContent());
        $this->assertStringNotContainsString('secret-pdo-6203', (string)$response->getContent());
        $this->assertSame(QueryException::class, $response->json('data.failed_jobs.0.latest_exception_class'));
        $this->assertSame(sprintf('%s:%d', __FILE__, $queryLine), $response->json('data.failed_jobs.0.latest_exception_location'));
    }

    #[Test]
    public function index_givenThreeLevelExceptionChain_returnsTheOutermostException(): void
    {
        // Arrange
        $headers   = $this->bearerOf();
        $inner     = new InvalidArgumentException('innermost');
        $middle    = new LogicException('middle', 0, $inner);
        $outerLine = __LINE__ + 1;
        $outer     = new RuntimeException('outermost', 0, $middle);
        $this->createFailure(self::JOB_RARE, 'default', '2010-03-10 06:00:00', (string)$outer);

        // Act
        $response = $this->getFailedJobs(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame(RuntimeException::class, $response->json('data.failed_jobs.0.latest_exception_class'));
        $this->assertSame(sprintf('%s:%d', __FILE__, $outerLine), $response->json('data.failed_jobs.0.latest_exception_location'));
    }

    #[Test]
    public function index_givenMultiLineExceptionMessage_returnsTheLocationAfterTheMessage(): void
    {
        // Arrange
        $headers = $this->bearerOf();
        $this->createFailure(self::JOB_RARE, 'default', '2010-03-10 06:00:00', "RuntimeException: first message line\nsecond message line in /var/www/app/Jobs/Rare.php:78\nStack trace:\n#0 {main}");

        // Act
        $response = $this->getFailedJobs(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame('RuntimeException', $response->json('data.failed_jobs.0.latest_exception_class'));
        $this->assertSame('/var/www/app/Jobs/Rare.php:78', $response->json('data.failed_jobs.0.latest_exception_location'));
    }

    #[Test]
    public function index_givenExceptionWithoutClassOrLocation_returnsNullForBoth(): void
    {
        // Arrange - free text where the class and location would be, e.g. from a hand-written failure
        $headers = $this->bearerOf();
        $this->createFailure(self::JOB_RARE, 'default', '2010-03-10 06:00:00', 'a hand-written failure without a class');

        // Act
        $response = $this->getFailedJobs(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame(1, $response->json('data.failed_jobs.0.failures'));
        $this->assertNull($response->json('data.failed_jobs.0.latest_exception_class'));
        $this->assertNull($response->json('data.failed_jobs.0.latest_exception_location'));
    }

    #[Test]
    public function index_givenNoDates_returnsTheLastSevenDays(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getFailedJobs([], $headers);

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
        $response = $this->getFailedJobs(['from' => self::LAST_DAY, 'to' => self::FIRST_DAY], $headers);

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
        $response = $this->getFailedJobs(['from' => '2010-03-01', 'to' => '2010-04-01'], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.day_range.range_too_long', ['max' => 31])], $response->json('data.to'));
    }

    #[Test]
    public function index_givenNoCredentials_returnsForbidden(): void
    {
        // Act
        $response = $this->getJson(route('api.v1.queue.failed_jobs.index'));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenRegularUser_returnsForbidden(): void
    {
        // Act - the same request passes for an admin and an AI agent, so only the role can refuse this
        $response = $this->getFailedJobs([], $this->bearerOf(Role::ROLE_USER));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenAiAgent_returnsOk(): void
    {
        // Act
        $response = $this->getFailedJobs([], $this->bearerOf(Role::ROLE_AI_AGENT));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenAdminTokenWithoutTheAdminScope_returnsForbidden(): void
    {
        // Act - an admin passes the role gate, so only the missing scope can refuse this
        $response = $this->getFailedJobs([], $this->bearerOf(Role::ROLE_ADMIN, [ApiTokenScope::RoutesRead->value]));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
        $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::Admin->value])]);
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function getFailedJobs(array $query, array $headers): TestResponse
    {
        return $this->getJson(route('api.v1.queue.failed_jobs.index', $query), $headers);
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

    private function createFailure(string $jobClass, string $queue, string $failedAt, string $exception): void
    {
        $failedJob = FailedJob::factory()->forJob($jobClass)->create([
            'queue'     => $queue,
            'exception' => $exception,
            'failed_at' => $failedAt,
        ]);
        $this->createdFailedJobIds[] = $failedJob->id;
    }
}
