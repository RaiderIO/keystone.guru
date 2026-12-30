<?php

namespace Tests\Feature\App\Repository;

use App\Models\Team;
use App\Repositories\Database\TeamRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('TeamRepository')]
#[Group(Tier::FULL)]
final class TeamRepositoryTest extends PublicTestCase
{
    private TeamRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new TeamRepository();
    }

    #[Test]
    public function countAll_givenANewTeam_returnsOneMore(): void
    {
        // Arrange
        $countBefore = $this->repository->countAll();
        $team        = Team::create([
            'name'         => sprintf('Repository test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by TeamRepositoryTest',
            'icon_file_id' => -1,
        ]);

        try {
            // Act
            $result = $this->repository->countAll();

            // Assert
            $this->assertSame($countBefore + 1, $result);
        } finally {
            $team->delete();
        }
    }
}
