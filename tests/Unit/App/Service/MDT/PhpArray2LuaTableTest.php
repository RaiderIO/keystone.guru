<?php

namespace Tests\Unit\App\Service\MDT;

use App\Service\MDT\Lua\LuaLiteral;
use App\Service\MDT\PhpArray2LuaTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('MDT')]
#[Group('PhpArray2LuaTable')]
final class PhpArray2LuaTableTest extends PublicTestCase
{
    #[Test]
    public function toLuaTableString_givenNestedArray_returnsIndentedTableClosedWithASemicolonOnlyAtTheTop(): void
    {
        // Arrange
        $contents = [
            'name' => 'Boss',
            1      => [
                'x' => 1,
                2   => [],
            ],
        ];

        // Act
        $result = new PhpArray2LuaTable()->toLuaTableString('MDT.test', $contents);

        // Assert
        $this->assertSame(
            "\nMDT.test = {\n" .
            "  [\"name\"] = \"Boss\",\n" .
            "  [1] = {\n" .
            "    [\"x\"] = 1,\n" .
            "    [2] = {\n" .
            "    },\n" .
            "  },\n" .
            "};\n",
            $result,
        );
    }

    #[Test]
    public function toLuaTableString_givenScalarValues_returnsEachInItsLuaForm(): void
    {
        // Arrange
        $contents = [
            'string'  => 'Grim Batol',
            'true'    => true,
            'false'   => false,
            'float'   => 1.5,
            'literal' => new LuaLiteral('L["Grim Batol"]'),
        ];

        // Act
        $result = new PhpArray2LuaTable()->toLuaTableString('t', $contents);

        // Assert
        $this->assertSame(
            "\nt = {\n" .
            "  [\"string\"] = \"Grim Batol\",\n" .
            "  [\"true\"] = true,\n" .
            "  [\"false\"] = false,\n" .
            "  [\"float\"] = 1.5,\n" .
            "  [\"literal\"] = L[\"Grim Batol\"],\n" .
            "};\n",
            $result,
        );
    }
}
