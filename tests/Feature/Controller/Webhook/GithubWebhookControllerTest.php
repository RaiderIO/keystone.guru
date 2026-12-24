<?php

namespace Tests\Feature\Controller\Webhook;

use App\Service\Discord\DiscordApiServiceInterface;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Traits\StallsHttpConnections;
use Tests\TestCase;
use Tests\Tier\Tier;
use Throwable;

#[Group('Controller')]
#[Group('Webhook')]
#[Group(Tier::FULL)]
final class GithubWebhookControllerTest extends TestCase
{
    use StallsHttpConnections;

    private const string SECRET = 'test-webhook-secret';

    private const string INVALID_SIGNATURE_HASH = '0123456789abcdef0123456789abcdef01234567';

    private const string INVALID_SIGNATURE = 'sha1=' . self::INVALID_SIGNATURE_HASH;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'keystoneguru.webhook.github.secret' => self::SECRET,
            'keystoneguru.webhook.github.url'    => 'https://discord.example/webhook',
        ]);
    }

    #[Test]
    public function github_givenDistinctCommitOnNormalBranch_sendsDiscordEmbeds(): void
    {
        // Arrange
        $this->expectDiscordEmbeds(1);

        // Act
        $response = $this->postWebhook('refs/heads/master', [$this->distinctCommit()]);

        // Assert
        $response->assertNoContent();
    }

    #[Test]
    public function github_givenDiscordDoesNotAnswer_returnsNoContentWithinTheTimeout(): void
    {
        // Arrange
        config([
            'keystoneguru.webhook.github.url'      => $this->openStalledServer(),
            'keystoneguru.webhook.discord.timeout' => 0.3,
        ]);

        // Act
        $startedAt = microtime(true);
        $response  = $this->postWebhook('refs/heads/master', [$this->distinctCommit()]);
        $elapsed   = microtime(true) - $startedAt;

        // Assert
        $response->assertNoContent();
        $this->assertGreaterThanOrEqual(0.3, $elapsed, 'The post must have waited for Discord.');
        $this->assertLessThan(1.5, $elapsed);
    }

    #[Test]
    public function github_givenNoWebhookUrlConfigured_returnsNoContent(): void
    {
        // Arrange
        config(['keystoneguru.webhook.github.url' => null]);

        // Act
        $response = $this->postWebhook('refs/heads/master', [$this->distinctCommit()]);

        // Assert
        $response->assertNoContent();
    }

    #[Test]
    public function github_givenSquashMergeMessage_sendsTitleOfOnlyTheSubjectLine(): void
    {
        // Arrange
        $sent    = $this->captureDiscordEmbeds();
        $subject = '#1234 Fix a thing (#1235)';
        $message = sprintf("%s\n\n%s", $subject, str_repeat('Body text of the pull request. ', 20));

        // Act
        $this->postWebhook('refs/heads/master', [array_merge($this->distinctCommit(), ['message' => $message])]);

        // Assert
        $this->assertSame(sprintf('master: %s', $subject), $sent->embeds[0]['title']);
    }

    #[Test]
    public function github_givenSubjectLongerThanDiscordTitleLimit_sendsTitleOfAtMost256Characters(): void
    {
        // Arrange
        $sent = $this->captureDiscordEmbeds();

        // Act
        $this->postWebhook('refs/heads/a-long-branch-name', [array_merge($this->distinctCommit(), ['message' => str_repeat('x', 300)])]);

        // Assert
        $this->assertSame(256, mb_strlen($sent->embeds[0]['title']));
    }

    #[Test]
    public function github_givenMultiLineMessage_sendsBodyUnescapedAsDescription(): void
    {
        // Arrange
        $sent = $this->captureDiscordEmbeds();

        // Act
        $this->postWebhook('refs/heads/master', [array_merge($this->distinctCommit(), ['message' => "Subject

Move A -> B"])]);

        // Assert
        $this->assertSame('Move A -> B', $sent->embeds[0]['description']);
    }

    #[Test]
    public function commitView_givenBodyLines_rendersLinesFollowedByBlankLine(): void
    {
        // Arrange
        $lines = ['Line one', '  - indented item', 'Move A -> B'];

        // Act
        $rendered = view('app.commit.commit', [
            'commit' => $this->distinctCommit(),
            'lines'  => $lines,
        ])->render();

        // Assert
        $this->assertSame("Line one\n  - indented item\nMove A -> B\n\n", $rendered);
    }

    #[Test]
    public function github_givenManyLongCommits_sendsAtMost6000EmbedCharacters(): void
    {
        // Arrange
        $sent    = $this->captureDiscordEmbeds();
        $commits = [];
        for ($i = 0; $i < 5; $i++) {
            $commits[] = array_merge($this->distinctCommit(), [
                'message' => sprintf("%s\n\n%s", str_repeat('s', 300), str_repeat('b', 3000)),
            ]);
        }

        // Act
        $this->postWebhook('refs/heads/master', $commits);

        // Assert
        $total = 0;
        foreach ($sent->embeds as $embed) {
            $total += mb_strlen($embed['title'] ?? '') + mb_strlen($embed['description'] ?? '') + mb_strlen($embed['footer']['text'] ?? '');
        }
        $this->assertGreaterThan(5000, $total);
        $this->assertLessThanOrEqual(6000, $total);
    }

    #[Test]
    public function github_givenMappingBranch_doesNotSendDiscordEmbeds(): void
    {
        // Arrange
        $this->expectDiscordEmbeds(0);

        // Act
        $response = $this->postWebhook('refs/heads/mapping', [$this->distinctCommit()]);

        // Assert
        $response->assertNoContent();
    }

    #[Test]
    public function github_givenVerificationScreenshotsBranch_doesNotSendDiscordEmbeds(): void
    {
        // Arrange
        $this->expectDiscordEmbeds(0);

        // Act
        $response = $this->postWebhook('refs/heads/verification-screenshots', [$this->distinctCommit()]);

        // Assert
        $response->assertNoContent();
    }

    #[Test]
    public function github_givenInvalidSignature_doesNotSendDiscordEmbeds(): void
    {
        // Arrange
        $this->expectDiscordEmbeds(0);
        $payload = json_encode(['ref' => 'refs/heads/master', 'commits' => [$this->distinctCommit()]], JSON_THROW_ON_ERROR);

        // Act
        $response = $this->call(
            'POST',
            route('webhook.github'),
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'X-Hub-Signature' => 'sha1=deadbeef',
                'Content-Type'    => 'application/json',
            ]),
            $payload,
        );

        // Assert
        $this->assertNotSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
    }

    #[Test]
    public function github_givenNoSignatureHeader_doesNotSendDiscordEmbeds(): void
    {
        // Arrange
        $this->expectDiscordEmbeds(0);
        $payload = json_encode(['ref' => 'refs/heads/master', 'commits' => [$this->distinctCommit()]], JSON_THROW_ON_ERROR);

        // Act
        $response = $this->call(
            'POST',
            route('webhook.github'),
            [],
            [],
            [],
            $this->transformHeadersToServerVars(['Content-Type' => 'application/json']),
            $payload,
        );

        // Assert
        $this->assertNotSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
    }

    #[Test]
    public function github_givenInvalidSignature_returnsForbidden(): void
    {
        // Arrange
        $this->expectDiscordEmbeds(0);

        // Act
        $response = $this->postWebhookWithSignatureHeader(self::INVALID_SIGNATURE);

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function github_givenInvalidSignature_doesNotReportException(): void
    {
        // Arrange
        Exceptions::fake();
        $this->expectDiscordEmbeds(0);

        // Act
        $this->postWebhookWithSignatureHeader(self::INVALID_SIGNATURE);

        // Assert
        Exceptions::assertNothingReported();
    }

    #[Test]
    public function github_givenInvalidSignature_throwsExceptionWithoutSignature(): void
    {
        // Arrange
        $this->withoutExceptionHandling();
        $this->expectDiscordEmbeds(0);
        $thrown = null;

        // Act
        try {
            $this->postWebhookWithSignatureHeader(self::INVALID_SIGNATURE);
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }

        // Assert
        $this->assertNotNull($thrown);
        $this->assertStringNotContainsString(self::INVALID_SIGNATURE_HASH, $thrown->getMessage());
    }

    #[Test]
    #[DataProvider('badRequestSignatureHeaderProvider')]
    public function github_givenMissingOrMalformedSignatureHeader_returnsBadRequestWithoutReporting(?string $signatureHeader): void
    {
        // Arrange
        Exceptions::fake();
        $this->expectDiscordEmbeds(0);

        // Act
        $response = $this->postWebhookWithSignatureHeader($signatureHeader);

        // Assert
        $response->assertBadRequest();
        Exceptions::assertNothingReported();
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function badRequestSignatureHeaderProvider(): array
    {
        return [
            'missing header'    => [null],
            'no algorithm part' => [self::INVALID_SIGNATURE_HASH],
            'too many parts'    => ['sha1=' . self::INVALID_SIGNATURE_HASH . '=extra'],
        ];
    }

    /**
     * @param array<string, mixed> $commitOverrides
     */
    #[Test]
    #[DataProvider('skippedCommitProvider')]
    public function github_givenOnlySkippedCommits_doesNotSendDiscordEmbeds(array $commitOverrides): void
    {
        // Arrange
        $this->expectDiscordEmbeds(0);

        // Act
        $response = $this->postWebhook('refs/heads/master', [array_merge($this->distinctCommit(), $commitOverrides)]);

        // Assert
        $response->assertNoContent();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function skippedCommitProvider(): array
    {
        return [
            'not distinct'         => [['distinct' => false]],
            'github system commit' => [['committer' => ['name' => 'Github', 'email' => 'noreply@github.com']]],
            'merge commit'         => [['message' => 'Merge remote-tracking branch \'origin/master\'']],
        ];
    }

    #[Test]
    #[DataProvider('unsetConfiguredSecretProvider')]
    public function github_givenUnsetConfiguredSecret_throwsRuntimeExceptionEvenWithMatchingSignature(mixed $configuredSecret): void
    {
        // Arrange
        $this->withoutExceptionHandling();
        config(['keystoneguru.webhook.github.secret' => $configuredSecret]);
        $this->expectDiscordEmbeds(0);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Github webhook secret is not configured');

        // Act
        $this->postWebhook('refs/heads/master', [$this->distinctCommit()], (string)$configuredSecret);
    }

    /**
     * Configured secret values that must all be treated as "not configured": the empty string, null, the
     * `false` that env() yields for an unquoted `false`, and a whitespace-only string.
     *
     * @return array<string, array{mixed}>
     */
    public static function unsetConfiguredSecretProvider(): array
    {
        return [
            'empty string'    => [''],
            'null'            => [null],
            'boolean false'   => [false],
            'whitespace only' => ['   '],
        ];
    }

    /**
     * Bind a mocked Discord service that expects `sendEmbeds` to be called exactly $times (0 = never).
     */
    private function expectDiscordEmbeds(int $times): void
    {
        $mock = Mockery::mock(DiscordApiServiceInterface::class);
        $this->instance(DiscordApiServiceInterface::class, $mock);

        /** @var \Mockery\Expectation $expectation */
        $expectation = $mock->shouldReceive('sendEmbeds');
        $expectation->times($times)->andReturnTrue();
    }

    /**
     * Bind a Discord service that records the embeds of the single `sendEmbeds` call it expects.
     *
     * @return object{embeds: array<int, array<string, mixed>>}
     */
    private function captureDiscordEmbeds(): object
    {
        $sent = new class {
            /** @var array<int, array<string, mixed>> */
            public array $embeds = [];
        };

        $mock = Mockery::mock(DiscordApiServiceInterface::class);
        $this->instance(DiscordApiServiceInterface::class, $mock);

        /** @var \Mockery\Expectation $expectation */
        $expectation = $mock->shouldReceive('sendEmbeds');
        $expectation->once()->andReturnUsing(static function (string $url, array $embeds) use ($sent): bool {
            $sent->embeds = $embeds;

            return true;
        });

        return $sent;
    }

    /**
     * POST a GitHub push webhook with a valid HMAC signature computed over the raw JSON body, mirroring
     * how GitHub signs the request (content_type: json).
     *
     * @param array<int, array<string, mixed>> $commits
     *
     * @return TestResponse<Response>
     */
    private function postWebhook(string $ref, array $commits, string $secret = self::SECRET): TestResponse
    {
        $payload   = json_encode(['ref' => $ref, 'commits' => $commits], JSON_THROW_ON_ERROR);
        $signature = 'sha1=' . hash_hmac('sha1', $payload, $secret);

        return $this->call(
            'POST',
            route('webhook.github'),
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'X-Hub-Signature' => $signature,
                'Content-Type'    => 'application/json',
            ]),
            $payload,
        );
    }

    /**
     * POST a GitHub push webhook carrying the given X-Hub-Signature header verbatim (null = no header).
     *
     * @return TestResponse<Response>
     */
    private function postWebhookWithSignatureHeader(?string $signatureHeader): TestResponse
    {
        $payload = json_encode(['ref' => 'refs/heads/master', 'commits' => [$this->distinctCommit()]], JSON_THROW_ON_ERROR);
        $headers = ['Content-Type' => 'application/json'];
        if ($signatureHeader !== null) {
            $headers['X-Hub-Signature'] = $signatureHeader;
        }

        return $this->call(
            'POST',
            route('webhook.github'),
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers),
            $payload,
        );
    }

    /**
     * A commit that passes every skip filter in the controller (distinct, not a system/merge commit), so
     * it would normally produce a Discord embed.
     *
     * @return array<string, mixed>
     */
    private function distinctCommit(): array
    {
        return [
            'message'   => 'Add a thing',
            'distinct'  => true,
            'url'       => 'https://github.com/RaiderIO/keystone.guru/commit/deadbeef',
            'timestamp' => '2026-07-17T12:00:00+00:00',
            'committer' => ['name' => 'Wouter', 'email' => 'wouter@example.com'],
            'added'     => [],
            'modified'  => [],
            'removed'   => [],
        ];
    }
}
