<?php

namespace Tests\Unit\App\Models;

use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use App\Service\View\RequestViewContextInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * users.map_facade_style reads as a MapFacadeStyle, while everything that serializes the user (the map's JS options,
 * the ajax user endpoint) keeps seeing the stored string.
 */
#[Group('Models')]
final class UserMapFacadeStyleCastTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('mapFacadeStyleProvider')]
    public function getAttribute_givenAStoredMapFacadeStyle_returnsTheEnumCase(string $storedValue, MapFacadeStyle $expectedCase): void
    {
        // Arrange
        $user = new User();
        $user->setRawAttributes(['map_facade_style' => $storedValue]);

        // Act
        $result = $user->getAttribute('map_facade_style');

        // Assert
        $this->assertSame($expectedCase, $result);
    }

    #[Test]
    #[DataProvider('mapFacadeStyleProvider')]
    public function attributesToArray_givenAnAssignedMapFacadeStyle_returnsTheStoredString(string $storedValue, MapFacadeStyle $case): void
    {
        // Arrange
        $user                   = (new User())->makeVisible('map_facade_style');
        $user->map_facade_style = $case;

        // Act
        $result = $user->attributesToArray();

        // Assert
        $this->assertSame($storedValue, $result['map_facade_style'] ?? null);
        $this->assertSame($storedValue, $user->getAttributes()['map_facade_style']);
    }

    #[Test]
    public function getMapFacadeStyle_givenAGuestWithASplitFloorsCookie_returnsSplitFloors(): void
    {
        // Arrange
        $originalCookie              = $_COOKIE['map_facade_style'] ?? null;
        $_COOKIE['map_facade_style'] = MapFacadeStyle::SplitFloors->value;

        try {
            // Act
            $result = app(RequestViewContextInterface::class)->getMapFacadeStyle();

            // Assert
            $this->assertSame(MapFacadeStyle::SplitFloors, $result);
        } finally {
            if ($originalCookie === null) {
                unset($_COOKIE['map_facade_style']);
            } else {
                $_COOKIE['map_facade_style'] = $originalCookie;
            }
        }
    }

    #[Test]
    public function getMapFacadeStyle_givenAGuestWithAnUnknownCookie_returnsTheDefault(): void
    {
        // Arrange
        $originalCookie              = $_COOKIE['map_facade_style'] ?? null;
        $_COOKIE['map_facade_style'] = 'both';

        try {
            // Act
            $result = app(RequestViewContextInterface::class)->getMapFacadeStyle();

            // Assert
            $this->assertSame(User::DEFAULT_MAP_FACADE_STYLE, $result);
        } finally {
            if ($originalCookie === null) {
                unset($_COOKIE['map_facade_style']);
            } else {
                $_COOKIE['map_facade_style'] = $originalCookie;
            }
        }
    }

    /**
     * @return array<string, array{string, MapFacadeStyle}>
     */
    public static function mapFacadeStyleProvider(): array
    {
        return [
            'split floors' => ['split_floors', MapFacadeStyle::SplitFloors],
            'facade'       => ['facade', MapFacadeStyle::Facade],
        ];
    }
}
