<?php

namespace Tests\Unit\App\Rules;

use App\Rules\VerticesJsonRule;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('Rules')]
final class VerticesJsonRuleTest extends TestCase
{
    #[Test]
    #[DataProvider('validate_givenVertices_dataProvider')]
    public function validate_givenVertices_returnsWhetherEveryVertexIsACoordinate(mixed $value, bool $expectedValid): void
    {
        // Arrange
        $validator = Validator::make(['vertices' => $value], ['vertices' => new VerticesJsonRule()]);

        // Act
        $messages = $validator->errors()->all();

        // Assert
        $this->assertSame($expectedValid ? [] : [__('rules.vertices_json_rule.message')], $messages);
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function validate_givenVertices_dataProvider(): array
    {
        return [
            'floats and integers' => ['[{"lat":-1.5,"lng":2},{"lat":0,"lng":0.0}]', true],
            'not a string'        => [[['lat' => 1, 'lng' => 2]], false],
            'not json'            => ['[{', false],
            'a scalar'            => ['5', false],
            'numbers'             => ['[1,2,3]', false],
            'an object'           => ['{"a":{"lat":1,"lng":2}}', false],
            'a numbered object'   => ['{"0":{"lat":1,"lng":2}}', false],
            'pairs'               => ['[[1,2],[3,4]]', false],
            'one without lng'     => ['[{"lat":1,"lng":2},{"lat":1}]', false],
            'one without lat'     => ['[{"lat":1,"lng":2},{"lng":1}]', false],
            'a string coordinate' => ['[{"lat":"1","lng":2}]', false],
            'a null coordinate'   => ['[{"lat":1,"lng":null}]', false],
            'an infinite lat'     => ['[{"lat":1e999,"lng":2}]', false],
        ];
    }
}
