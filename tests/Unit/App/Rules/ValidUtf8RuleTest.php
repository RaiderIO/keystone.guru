<?php

namespace Tests\Unit\App\Rules;

use App\Rules\ValidUtf8Rule;
use Illuminate\Translation\PotentiallyTranslatedString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('Rules')]
final class ValidUtf8RuleTest extends TestCase
{
    #[Test]
    #[DataProvider('validate_givenValue_failsOnlyForInvalidUtf8_Provider')]
    public function validate_givenValue_failsOnlyForInvalidUtf8(mixed $value, bool $expectedFailed): void
    {
        // Act
        $failed = false;
        new ValidUtf8Rule()->validate('attr', $value, function (string $failure) use (&$failed): PotentiallyTranslatedString {
            $failed = true;

            return new PotentiallyTranslatedString($failure, app('translator'));
        });

        // Assert
        $this->assertSame($expectedFailed, $failed);
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function validate_givenValue_failsOnlyForInvalidUtf8_Provider(): array
    {
        return [
            'plain text'                 => ['A route for beginners', false],
            'accents, Cyrillic and Thai' => ["Caf\u{E9} \u{41C}\u{438}\u{440} \u{E01}", false],
            'an emoji of four bytes'     => ["Pull \u{1F525}", false],
            'an empty text'              => ['', false],
            'no text'                    => [null, false],
            'an overlong sequence'       => ["Pull \xC0\xA7", true],
            'a lone continuation byte'   => ["Pull \x80", true],
            'a text cut inside a letter' => ["Caf\xC3", true],
            'Latin-1 bytes'              => ["Caf\xE9 route", true],
        ];
    }
}
