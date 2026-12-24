<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Logging\Handlers\IgnoresDeliveryFailures;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use MarvinLabs\DiscordLogger\Contracts\DiscordWebHook;
use MarvinLabs\DiscordLogger\Discord\Exceptions\MessageCouldNotBeSent;
use MarvinLabs\DiscordLogger\Logger as DiscordLogger;
use Monolog\Handler\NoopHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[Group('Discord')]
#[Group(Tier::FULL)]
final class AdminToolsExceptionControllerTest extends PublicTestCase
{
    private const array SILENT_CHANNEL = ['driver' => 'monolog', 'handler' => NoopHandler::class];

    #[Test]
    #[DataProvider('deliveries')]
    public function exceptionselectsubmit_givenDiscordTest_returnsOnlyWhetherItWasDelivered(bool $delivered): void
    {
        // Arrange
        $webHook = $this->createMockPublic(DiscordWebHook::class);
        // The test message itself and the one through the stack
        $send = $webHook->expects($this->exactly(2))->method('send');
        if (!$delivered) {
            $send->willThrowException(MessageCouldNotBeSent::couldNotCommunicateWithDiscord(new RuntimeException('Stalled')));
        }
        $this->app->forgetExtenders(DiscordWebHook::class);
        $this->app->bind(DiscordWebHook::class, static fn(): DiscordWebHook => $webHook);
        $this->configureDiscordChannel([
            'driver' => 'custom',
            'url'    => 'https://discord.example/webhook',
            'via'    => DiscordLogger::class,
            'level'  => 'error',
            'tap'    => [IgnoresDeliveryFailures::class],
        ]);

        // Act
        $response = $this->submitDiscordTest();

        // Assert
        $response->assertOk()->assertExactJson(['discord_delivered' => $delivered]);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function deliveries(): array
    {
        return [
            'delivered'     => [true],
            'not delivered' => [false],
        ];
    }

    #[Test]
    public function exceptionselectsubmit_givenNoWebhookConfigured_returnsNotDelivered(): void
    {
        // Arrange
        $this->configureDiscordChannel(self::SILENT_CHANNEL);

        // Act
        $response = $this->submitDiscordTest();

        // Assert
        $response->assertOk()->assertExactJson(['discord_delivered' => false]);
    }

    /**
     * @param array<string, mixed> $discordChannel
     */
    private function configureDiscordChannel(array $discordChannel): void
    {
        config([
            'logging.default'          => 'daily',
            'logging.channels.daily'   => self::SILENT_CHANNEL,
            'logging.channels.stderr'  => self::SILENT_CHANNEL,
            'logging.channels.sentry'  => self::SILENT_CHANNEL,
            'logging.channels.discord' => $discordChannel,
        ]);
        foreach (['daily', 'stderr', 'sentry', 'discord'] as $channel) {
            Log::forgetChannel($channel);
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function submitDiscordTest(): TestResponse
    {
        return $this->actingAs(User::findOrFail(1))
            ->post(route('admin.tools.exception.select.submit'), ['exception' => 'DiscordException']);
    }
}
