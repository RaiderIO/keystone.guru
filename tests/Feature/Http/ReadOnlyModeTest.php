<?php

namespace Tests\Feature\Http;

use App\Models\Laratrust\Role;
use App\Models\User;
use App\Models\UserIpAddress;
use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Middleware')]
#[Group('ReadOnlyMode')]
#[Group(Tier::FULL)]
final class ReadOnlyModeTest extends PublicTestCase
{
    private const string LEGAL_AGREE_URL = '/ajax/profile/legal';

    private const string READ_ONLY_MESSAGE = 'Service Unavailable - site is in read-only mode';

    private ?bool $originalReadOnly = null;

    #[Test]
    public function handle_givenAjaxWriteInReadOnlyMode_returnsServiceUnavailableJsonAndChangesNothing(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => false]);

        try {
            $this->setReadOnly(true);

            // Act
            $response = $this->actingAs($user)
                ->withHeader('X-Requested-With', 'XMLHttpRequest')
                ->post(self::LEGAL_AGREE_URL);

            // Assert
            $response->assertStatus(503);
            $response->assertExactJson(['message' => self::READ_ONLY_MESSAGE]);
            $this->assertSame(0, $user->refresh()->legal_agreed);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function handle_givenNonAjaxWriteInReadOnlyMode_returnsServiceUnavailablePlainTextAndChangesNothing(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => true, 'analytics_cookie_opt_out' => false]);
        $user->addRole(Role::ROLE_USER);

        try {
            $this->setReadOnly(true);

            // Act
            $response = $this->actingAs($user)->patch(route('profile.updateprivacy', $user), [
                'analytics_cookie_opt_out' => 1,
            ]);

            // Assert
            $response->assertStatus(503);
            $this->assertSame(self::READ_ONLY_MESSAGE, $response->getContent());
            $this->assertSame(0, $user->refresh()->analytics_cookie_opt_out);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function handle_givenNonAjaxWriteWithReadOnlyModeOff_returnsRedirectAndWrites(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => true, 'analytics_cookie_opt_out' => false]);
        $user->addRole(Role::ROLE_USER);

        try {
            $this->setReadOnly(false);

            // Act
            $response = $this->actingAs($user)->patch(route('profile.updateprivacy', $user), [
                'analytics_cookie_opt_out' => 1,
            ]);

            // Assert
            $response->assertRedirect(route('profile.edit'));
            $this->assertSame(1, $user->refresh()->analytics_cookie_opt_out);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function handle_givenAjaxWriteWithReadOnlyModeOff_returnsNoContentAndWrites(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => false]);

        try {
            $this->setReadOnly(false);

            // Act
            $response = $this->actingAs($user)
                ->withHeader('X-Requested-With', 'XMLHttpRequest')
                ->post(self::LEGAL_AGREE_URL);

            // Assert
            $response->assertNoContent();
            $this->assertSame(1, $user->refresh()->legal_agreed);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function handle_givenReadRequestInReadOnlyMode_returnsOk(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => true]);

        try {
            $this->setReadOnly(true);

            // Act
            $response = $this->actingAs($user)->get(route('misc.credits'));

            // Assert
            $response->assertOk();
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function handle_givenWhitelistedLogoutInReadOnlyMode_returnsRedirectAndLogsOut(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => true]);

        try {
            $this->setReadOnly(true);

            // Act
            $response = $this->actingAs($user)->post(route('logout'));

            // Assert
            $response->assertRedirect();
            $this->assertGuest();
        } finally {
            $this->cleanUp($user);
        }
    }

    private function setReadOnly(bool $readOnly): void
    {
        $readOnlyModeService = app(ReadOnlyModeServiceInterface::class);
        $this->originalReadOnly ??= $readOnlyModeService->isReadOnly();
        $readOnlyModeService->setReadOnly($readOnly);
    }

    private function cleanUp(User $user): void
    {
        app(ReadOnlyModeServiceInterface::class)->setReadOnly($this->originalReadOnly ?? false);
        Auth::logout();
        UserIpAddress::query()->where('user_id', $user->id)->delete();
        $user->syncRoles([]);
        $user->delete();
    }
}
