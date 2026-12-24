<?php

namespace Tests\Feature\App\Http\Resources\AffixGroup;

use App\Http\Resources\AffixGroup\AffixGroupResource;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Expansion;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AffixGroupResource')]
#[Group(Tier::FULL)]
final class AffixGroupResourceTest extends PublicTestCase
{
    #[Test]
    public function toArray_givenAffixGroupOfExpansion_emitsExpansionKey(): void
    {
        // Arrange
        $expansionId = Expansion::ALL[Expansion::EXPANSION_TWW];

        $affixGroup = AffixGroup::query()->with(['expansion', 'affixes'])->where('expansion_id', $expansionId)->firstOrFail();

        // Act
        $result = new AffixGroupResource($affixGroup)->toArray(new Request());

        // Assert
        $this->assertSame(Expansion::EXPANSION_TWW, $result['expansion']);
    }
}
