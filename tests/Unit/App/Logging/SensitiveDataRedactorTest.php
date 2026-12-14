<?php

namespace Tests\Unit\App\Logging;

use App\Logging\SensitiveDataRedactor;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Logging')]
final class SensitiveDataRedactorTest extends PublicTestCase
{
    /**
     * @param non-empty-string $expectedDriverError
     */
    #[Test]
    #[DataProvider('exceptionMessage_driverErrorsQuotingAValue_provider')]
    public function exceptionMessage_givenQueryExceptionWhoseDriverErrorQuotesAValue_returnsTheErrorWithThatValueReplaced(
        string $driverError,
        string $expectedDriverError,
    ): void {
        // Arrange
        $exception = new QueryException(
            'mysql::write',
            'insert into `users` (`email`, `logins`) values (?, ?)',
            ['leaky.user@example.com', 'leaky-count'],
            new PDOException($driverError),
        );

        // Act
        $result = SensitiveDataRedactor::exceptionMessage($exception);

        // Assert
        self::assertStringNotContainsString('leaky', $result);
        self::assertStringStartsWith($expectedDriverError, $result);
        self::assertStringContainsString('insert into `users` (`email`, `logins`) values (?, ?)', $result);
    }

    /**
     * @return array<string, array{string, non-empty-string}>
     */
    public static function exceptionMessage_driverErrorsQuotingAValue_provider(): array
    {
        return [
            'duplicate entry' => [
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'leaky.user@example.com' for key 'users_email_unique'",
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '?' for key 'users_email_unique'",
            ],
            'incorrect value' => [
                "SQLSTATE[HY000]: General error: 1366 Incorrect integer value: 'leaky-count' for column 'logins' at row 1",
                "SQLSTATE[HY000]: General error: 1366 Incorrect integer value: '?' for column 'logins' at row 1",
            ],
            'apostrophe and parenthesis inside the value' => [
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'prefix' (leaky-name)' for key 'users_name_unique'",
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '?' for key 'users_name_unique'",
            ],
            'clause text inside the value' => [
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'a' for key 'b' leaky' for key 'users_name_unique'",
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '?' for key 'users_name_unique'",
            ],
            'unknown tail' => [
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'leaky' for index users_name_unique",
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '?' (Connection: mysql::write",
            ],
            'truncated value at the end' => [
                "SQLSTATE[22007]: Invalid datetime format: 1292 Truncated incorrect DOUBLE value: 'leaky-count'",
                "SQLSTATE[22007]: Invalid datetime format: 1292 Truncated incorrect DOUBLE value: '?' (Connection: mysql::write",
            ],
        ];
    }

    #[Test]
    #[DataProvider('isSensitiveKey_sensitiveKeys_provider')]
    public function isSensitiveKey_givenSensitiveKey_returnsTrue(string $key): void
    {
        // Act
        $result = SensitiveDataRedactor::isSensitiveKey($key);

        // Assert
        self::assertTrue($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function isSensitiveKey_sensitiveKeys_provider(): array
    {
        $keys = [
            'password',
            'current_password',
            'new_password',
            'new_password-confirm',
            'password_confirmation',
            'confirm_password',
            'passwd',
            'PHP_AUTH_PW',
            'php-auth-pw',
            'secret',
            'client_secret',
            '_token',
            'token',
            'access_token',
            'refresh_token',
            'remember_token',
            'accessToken',
            'auth_token',
            'csrf_token',
            'X-CSRF-TOKEN',
            'X-XSRF-TOKEN',
            'XSRF-TOKEN',
            'api_key',
            'apiKey',
            'APIKEY',
            'access_key',
            'Authorization',
            'auth',
            'Cookie',
            'Set-Cookie',
            'HTTP_COOKIE',
            'keystoneguru_session',
            'remember_web_59ba36addc2b2f9401580f014c7f58ea4e30989d',
            'signature',
            'auth_signature',
            'X-Amz-Signature',
            'X-Amz-Credential',
            'X-Amz-Security-Token',
            'X-Forwarded-For',
            'HTTP_X_FORWARDED_FOR',
            'Forwarded',
            'X-Real-IP',
            'CF-Connecting-IP',
            'True-Client-IP',
            'X-Client-IP',
            'REMOTE_ADDR',
            'xForwardedFor',
            'phpAuthPw',
        ];

        return array_combine($keys, array_map(static fn(string $key): array => [$key], $keys));
    }

    #[Test]
    #[DataProvider('isSensitiveKey_harmlessKeys_provider')]
    public function isSensitiveKey_givenHarmlessKey_returnsFalse(string $key): void
    {
        // Act
        $result = SensitiveDataRedactor::isSensitiveKey($key);

        // Assert
        self::assertFalse($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function isSensitiveKey_harmlessKeys_provider(): array
    {
        $keys = [
            'title',
            'dungeon_id',
            'author_id',
            'authored_at',
            'name',
            'tokens',
            'token_type',
            'code',
            'state',
            'User-Agent',
            'X-Forwarded-Proto',
            'description',
            'url',
        ];

        return array_combine($keys, array_map(static fn(string $key): array => [$key], $keys));
    }

    #[Test]
    #[DataProvider('isSensitiveRequestParameter_oauthParameters_provider')]
    public function isSensitiveRequestParameter_givenOAuthParameter_returnsTrue(string $name): void
    {
        // Act
        $result = SensitiveDataRedactor::isSensitiveRequestParameter($name);

        // Assert
        self::assertTrue($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function isSensitiveRequestParameter_oauthParameters_provider(): array
    {
        return [
            'code'  => ['code'],
            'state' => ['state'],
        ];
    }

    #[Test]
    public function scrubArray_givenNestedArrays_redactsSensitiveKeysAtEveryDepth(): void
    {
        // Arrange
        $values = [
            'title'  => 'My route',
            'nested' => [
                'dungeon_id' => 12,
                'deeper'     => [
                    'new_password-confirm' => 'hunter3',
                    'X-Forwarded-For'      => '203.0.113.7',
                    'url'                  => 'https://keystone.guru/x?refresh_token=abc&page=2',
                ],
            ],
            'list'         => [['api_key' => 'k3y'], ['name' => 'Wotuu']],
            'Cookie'       => ['keystoneguru_session' => 'abc'],
            'code'         => 404,
            'hasSignature' => true,
        ];

        // Act
        $result = SensitiveDataRedactor::scrubArray($values);

        // Assert
        self::assertSame([
            'title'  => 'My route',
            'nested' => [
                'dungeon_id' => 12,
                'deeper'     => [
                    'new_password-confirm' => '[Filtered]',
                    'X-Forwarded-For'      => '[Filtered]',
                    'url'                  => 'https://keystone.guru/x?refresh_token=[Filtered]&page=2',
                ],
            ],
            'list'         => [['api_key' => '[Filtered]'], ['name' => 'Wotuu']],
            'Cookie'       => '[Filtered]',
            'code'         => 404,
            'hasSignature' => true,
        ], $result);
    }

    #[Test]
    #[DataProvider('isEmailKey_emailKeys_provider')]
    public function isEmailKey_givenEmailKey_returnsTrue(string $key): void
    {
        // Act
        $result = SensitiveDataRedactor::isEmailKey($key);

        // Assert
        self::assertTrue($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function isEmailKey_emailKeys_provider(): array
    {
        return [
            'email'         => ['email'],
            'camelCase'     => ['userEmail'],
            'snake_case'    => ['patreon_email'],
            'hyphenated'    => ['e-mail'],
            'email address' => ['emailAddress'],
        ];
    }

    #[Test]
    #[DataProvider('isEmailKey_otherKeys_provider')]
    public function isEmailKey_givenOtherKey_returnsFalse(string $key): void
    {
        // Act
        $result = SensitiveDataRedactor::isEmailKey($key);

        // Assert
        self::assertFalse($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function isEmailKey_otherKeys_provider(): array
    {
        return [
            'verified at' => ['email_verified_at'],
            'mailer'      => ['mailer'],
            'gmail'       => ['gmail'],
            'voicemail'   => ['voicemail'],
            'name'        => ['name'],
        ];
    }

    #[Test]
    #[DataProvider('maskEmail_values_provider')]
    public function maskEmail_givenValue_keepsFirstTwoCharactersAndDomain(string $value, string $expected): void
    {
        // Act
        $result = SensitiveDataRedactor::maskEmail($value);

        // Assert
        self::assertSame($expected, $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function maskEmail_values_provider(): array
    {
        return [
            'address'           => ['wotuu@example.com', 'wo***@example.com'],
            'one-letter local'  => ['w@example.com', 'w***@example.com'],
            'no at sign'        => ['wotuu', 'wo***'],
            'quoted local part' => ['"a@b"@example.com', '"a***@example.com'],
        ];
    }

    #[Test]
    public function scrubArray_givenEmailKeys_masksTheirValuesAtEveryDepth(): void
    {
        // Arrange
        $values = [
            'email'  => 'wotuu@example.com',
            'nested' => ['userEmail' => 'someone@example.org', 'name' => 'Wotuu'],
            'emails' => ['wotuu@example.com'],
        ];

        // Act
        $result = SensitiveDataRedactor::scrubArray($values);

        // Assert
        self::assertSame([
            'email'  => 'wo***@example.com',
            'nested' => ['userEmail' => 'so***@example.org', 'name' => 'Wotuu'],
            'emails' => ['wotuu@example.com'],
        ], $result);
    }

    #[Test]
    public function scrubString_givenUrlWithEmailParameter_masksItsValue(): void
    {
        // Act
        $result = SensitiveDataRedactor::scrubString('https://keystone.guru/password/reset?email=wotuu%40example.com&page=2');

        // Assert
        self::assertSame('https://keystone.guru/password/reset?email=wo***@example.com&page=2', $result);
    }

    #[Test]
    public function scrubArray_givenRequestInput_alsoRedactsOAuthParameters(): void
    {
        // Arrange
        $values = ['code' => 'oauthcode123', 'state' => 'oauthstate456', 'page' => '2'];

        // Act
        $result = SensitiveDataRedactor::scrubArray($values, true);

        // Assert
        self::assertSame(['code' => '[Filtered]', 'state' => '[Filtered]', 'page' => '2'], $result);
    }

    #[Test]
    #[DataProvider('scrubString_sensitiveUrls_provider')]
    public function scrubString_givenUrlWithSensitiveParameter_redactsOnlyThatValue(string $value, string $expected): void
    {
        // Act
        $result = SensitiveDataRedactor::scrubString($value);

        // Assert
        self::assertSame($expected, $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function scrubString_sensitiveUrls_provider(): array
    {
        return [
            'oauth callback' => [
                'https://keystone.guru/patreon-link?code=oauthcode123&state=oauthstate456&page=2',
                'https://keystone.guru/patreon-link?code=[Filtered]&state=[Filtered]&page=2',
            ],
            'camelCase api key' => [
                'https://example.com/v1?apiKey=k3y&region=eu',
                'https://example.com/v1?apiKey=[Filtered]&region=eu',
            ],
            'nested name in plain brackets' => [
                'https://keystone.guru/x?account[password]=hunter2&account[name]=Wotuu',
                'https://keystone.guru/x?account[password]=[Filtered]&account[name]=Wotuu',
            ],
            'nested name in percent-encoded brackets' => [
                'https://keystone.guru/x?account%5Bpassword%5D=hunter2&page=2',
                'https://keystone.guru/x?account%5Bpassword%5D=[Filtered]&page=2',
            ],
            'deeply nested name' => [
                'filter[oauth][refresh_token]=r3fresh&filter[dungeon_id]=12',
                'filter[oauth][refresh_token]=[Filtered]&filter[dungeon_id]=12',
            ],
            'nested harmless names only' => [
                'https://keystone.guru/routes?filter[dungeon_id]=12&filter%5Btitle%5D=My+route&sort[0]=rating',
                'https://keystone.guru/routes?filter[dungeon_id]=12&filter%5Btitle%5D=My+route&sort[0]=rating',
            ],
            'client secret and refresh token' => [
                'grant_type=refresh_token&refresh_token=r3fresh&client_secret=s3cret&client_id=12',
                'grant_type=refresh_token&refresh_token=[Filtered]&client_secret=[Filtered]&client_id=12',
            ],
        ];
    }

    #[Test]
    #[DataProvider('browserScrubFields_provider')]
    public function browserScrubFields_givenField_isOneTheRedactorTreatsAsSensitive(string $field): void
    {
        // Act
        $isRedacted = SensitiveDataRedactor::isSensitiveRequestParameter($field) || SensitiveDataRedactor::isEmailKey($field);

        // Assert
        self::assertTrue($isRedacted, sprintf('%s is scrubbed in the browser but not by the redactor', $field));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function browserScrubFields_provider(): array
    {
        $fields = SensitiveDataRedactor::browserScrubFields();

        return array_combine($fields, array_map(static fn(string $field): array => [$field], $fields));
    }

    #[Test]
    #[DataProvider('browserScrubFields_requiredFields_provider')]
    public function browserScrubFields_givenRequiredField_containsIt(string $field): void
    {
        // Act
        $fields = SensitiveDataRedactor::browserScrubFields();

        // Assert
        self::assertContains($field, $fields);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function browserScrubFields_requiredFields_provider(): array
    {
        $fields = [
            'password',
            'password_confirmation',
            'current_password',
            '_token',
            'access_token',
            'api_token',
            'remember_token',
            'X-CSRF-TOKEN',
            'X-XSRF-TOKEN',
            'authorization',
            'cookie',
            'code',
            'state',
            'email',
        ];

        return array_combine($fields, array_map(static fn(string $field): array => [$field], $fields));
    }
}
