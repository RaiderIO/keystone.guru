<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Http\Controllers\AdminTools\AdminToolsArtisanCommandsController;
use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[Group(Tier::FULL)]
final class AdminToolsArtisanCommandsControllerTest extends PublicTestCase
{
    public const string WHITELISTED_COMMAND = 'ksg:whitelisted-test-command';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->be(User::findOrFail(1));
    }

    #[Test]
    public function run_givenWhitelistedCommand_returnsJsonWithOutput(): void
    {
        // Arrange
        $this->whitelistTestCommand();
        Artisan::shouldReceive('call')->once()->with(self::WHITELISTED_COMMAND, ['--min' => '1', '--max' => '100'])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Updated: 100 rows');

        // Act
        $response = $this->post(route('admin.tools.artisancommands.run'), [
            'command' => self::WHITELISTED_COMMAND,
            'options' => ['--min' => '1', '--max' => '100'],
        ]);

        // Assert
        $response->assertOk();
        $response->assertJson(['exit_code' => 0, 'output' => 'Updated: 100 rows']);
    }

    #[Test]
    public function run_givenNonWhitelistedCommand_returns422(): void
    {
        // Arrange
        Artisan::shouldReceive('call')->never();

        // Act
        $response = $this->post(route('admin.tools.artisancommands.run'), [
            'command' => 'some:dangerous-command',
            'options' => [],
        ]);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonPath('error', 'Command "some:dangerous-command" is not allowed.');
    }

    #[Test]
    public function run_givenNonAdmin_returnsForbiddenWithoutRunningTheCommand(): void
    {
        // Arrange
        $user = null;
        $this->whitelistTestCommand();
        Artisan::shouldReceive('call')->never();

        try {
            $user = User::factory()->create();
            $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
            $this->be($user);

            // Act
            $response = $this->post(route('admin.tools.artisancommands.run'), [
                'command' => self::WHITELISTED_COMMAND,
                'options' => [],
            ]);

            // Assert
            $response->assertForbidden();
        } finally {
            $user?->delete();
        }
    }

    private function whitelistTestCommand(): void
    {
        $this->app->instance(AdminToolsArtisanCommandsController::class, new class() extends AdminToolsArtisanCommandsController {
            protected const array ALLOWED_COMMANDS = [AdminToolsArtisanCommandsControllerTest::WHITELISTED_COMMAND];
        });
    }
}
