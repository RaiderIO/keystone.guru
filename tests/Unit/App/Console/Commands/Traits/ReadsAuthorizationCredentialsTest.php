<?php

namespace Tests\Unit\App\Console\Commands\Traits;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\ReadsAuthorizationCredentialsConsumer;
use Tests\TestCase;

#[Group('Console')]
final class ReadsAuthorizationCredentialsTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sprintf('%s/reads-authorization-credentials-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists($this->tempDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('toAuthorization_dataProvider')]
    public function toAuthorization_givenCredentials_returnsHeaderValue(string $credentials, ?string $expected): void
    {
        // Arrange
        $command = new ReadsAuthorizationCredentialsConsumer();

        // Act
        $result = $command->convert($credentials, 'stdin');

        // Assert
        $this->assertSame($expected, $result);
        $this->assertSame($expected === null ? 1 : 0, count($command->errors));
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function toAuthorization_dataProvider(): array
    {
        return [
            'bearer header value'         => ['Bearer abc123', 'Bearer abc123'],
            'basic header, any case'      => ['basic dXNlcjpwYXNz', 'basic dXNlcjpwYXNz'],
            'user:password line'          => ['user:pass', sprintf('Basic %s', base64_encode('user:pass'))],
            'trailing newline is trimmed' => ["user:pass\n", sprintf('Basic %s', base64_encode('user:pass'))],
            'two lines'                   => ["user:pass\nother:pass", null],
            'no colon and no header'      => ['just-a-token', null],
            'empty'                       => ['', null],
        ];
    }

    #[Test]
    public function toAuthorization_givenUnusableCredentials_namesTheSourceInTheError(): void
    {
        // Arrange
        $command = new ReadsAuthorizationCredentialsConsumer();

        // Act
        $command->convert('just-a-token', 'stdin');

        // Assert
        $this->assertSame(
            ['Stdin must hold an Authorization header value ("Bearer <token>") or one "user:password" line'],
            $command->errors,
        );
    }

    #[Test]
    public function readAuthorizationFromFile_givenCredentialsFile_returnsHeaderValue(): void
    {
        // Arrange
        $credentialsPath = sprintf('%s/credentials', $this->tempDir);
        File::put($credentialsPath, "user:pass\n");
        $command = new ReadsAuthorizationCredentialsConsumer();

        // Act
        $result = $command->readFile($credentialsPath, 'point SOME_PATH at it');

        // Assert
        $this->assertSame(sprintf('Basic %s', base64_encode('user:pass')), $result);
        $this->assertSame([], $command->errors);
    }

    #[Test]
    public function readAuthorizationFromFile_givenPathInHomeDirectory_readsItFromTheHomeDirectory(): void
    {
        // Arrange
        $originalHome = getenv('HOME');
        File::put(sprintf('%s/credentials', $this->tempDir), 'Bearer from-home');
        $command = new ReadsAuthorizationCredentialsConsumer();

        try {
            putenv(sprintf('HOME=%s', $this->tempDir));

            // Act
            $result = $command->readFile('~/credentials', 'point SOME_PATH at it');
        } finally {
            putenv($originalHome === false ? 'HOME' : sprintf('HOME=%s', $originalHome));
        }

        // Assert
        $this->assertSame('Bearer from-home', $result);
    }

    #[Test]
    public function readAuthorizationFromFile_givenMissingFile_returnsNullWithTheHint(): void
    {
        // Arrange
        $credentialsPath = sprintf('%s/missing', $this->tempDir);
        $command         = new ReadsAuthorizationCredentialsConsumer();

        // Act
        $result = $command->readFile($credentialsPath, 'point SOME_PATH at it');

        // Assert
        $this->assertNull($result);
        $this->assertSame(
            [sprintf('Credentials file %s does not exist or is not readable; point SOME_PATH at it', $credentialsPath)],
            $command->errors,
        );
    }

    #[Test]
    public function readAuthorizationFromFile_givenUnusableFile_namesTheFileInTheError(): void
    {
        // Arrange
        $credentialsPath = sprintf('%s/credentials', $this->tempDir);
        File::put($credentialsPath, 'just-a-token');
        $command = new ReadsAuthorizationCredentialsConsumer();

        // Act
        $result = $command->readFile($credentialsPath, 'point SOME_PATH at it');

        // Assert
        $this->assertNull($result);
        $this->assertSame(
            [sprintf('Credentials file %s must hold an Authorization header value ("Bearer <token>") or one "user:password" line', $credentialsPath)],
            $command->errors,
        );
    }
}
