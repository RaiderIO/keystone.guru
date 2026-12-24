<?php

namespace App\Http\Controllers\AdminTools;

use App\Exceptions\Logging\HandlerLoggingInterface;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use MarvinLabs\DiscordLogger\Discord\Exceptions\MessageCouldNotBeSent;

class AdminToolsExceptionController extends Controller
{
    public function exceptionselect(Request $request): View
    {
        return view('admin.tools.exception.select', [
            'exceptions' => [
                'TokenMismatchException' => 'TokenMismatchException',
                'InternalServerError'    => 'InternalServerError',
                'DiscordException'       => 'DiscordException',
            ],
        ]);
    }

    /**
     * @throws TokenMismatchException
     * @throws Exception
     *
     * @return array<string, bool>
     */
    public function exceptionselectsubmit(Request $request): array
    {
        switch ($request->get('exception')) {
            case 'TokenMismatchException':
                throw new TokenMismatchException(__('controller.admintools.flash.exception'));
            case 'InternalServerError':
                throw new Exception(__('controller.admintools.flash.exception'));
            case 'DiscordException':
                Log::error('Manual Generic test log from web');

                $discordDelivered = $this->sendDiscordTestLog();

                Log::stack([
                    'daily',
                    'discord',
                    'sentry',
                ])->error('Manual stack log test from web');

                $handlerLogging = app()->make(HandlerLoggingInterface::class);
                $handlerLogging->uncaughtException(
                    $request->ip(),
                    $request->url(),
                    null,
                    null,
                    null,
                    'DiscordException',
                    'Structured logging test from web',
                    // False so this test record is not mistaken for a duplicate of a natively reported exception and
                    // filtered out of Sentry - there is no real exception here for the SDK to have reported
                    false,
                );

                return ['discord_delivered' => $discordDelivered];
        }

        return [];
    }

    /**
     * @return bool Whether Discord accepted the message; false as well when no webhook is configured
     */
    private function sendDiscordTestLog(): bool
    {
        $channel = Config::array('logging.channels.discord');
        if (empty($channel['url'])) {
            return false;
        }

        try {
            // An on-demand channel applies no taps, so a failed delivery throws here instead of being ignored
            Log::build($channel)->error('Manual Discord test log from web');
        } catch (MessageCouldNotBeSent) {
            return false;
        }

        return true;
    }
}
