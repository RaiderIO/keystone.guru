<?php

namespace App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Jobs\Logging\RegenerateCombatLogRouteLoggingInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use GuzzleHttp\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RegenerateCombatLogRoute implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 1800;

    public function __construct(private readonly int $dungeonRouteId)
    {
        $this->queue = QueueName::LongRunning->queueName();
    }

    /**
     * @throws BindingResolutionException
     */
    public function handle(DungeonRouteRepositoryInterface $dungeonRouteRepository): void
    {
        /** @var RegenerateCombatLogRouteLoggingInterface $log */
        $log    = app()->make(RegenerateCombatLogRouteLoggingInterface::class);
        $result = false;

        try {
            $log->handleStart(dungeonRouteId: $this->dungeonRouteId);

            $dungeonRoute = $dungeonRouteRepository->findWithChallengeModeRunData($this->dungeonRouteId);

            if ($dungeonRoute === null) {
                $log->handleDungeonRouteNotFound();

                return;
            }

            $challengeModeRun = $dungeonRoute->challengeModeRun;
            if ($challengeModeRun === null || $challengeModeRun->challengeModeRunData === null) { // @phpstan-ignore identical.alwaysFalse
                $log->handleChallengeModeRunNotSet();

                return;
            }

            $user     = (string)config('keystoneguru.combat_log_route_regeneration.user');
            $password = (string)config('keystoneguru.combat_log_route_regeneration.password');

            // Guzzle happily sends `Basic Og==` for null credentials, which the API answers with the very
            // same opaque 401 as a wrong password - so refuse to make the request at all instead
            if ($user === '' || $password === '') {
                $log->handleCredentialsNotConfigured();

                return;
            }

            $client = app()->make(Client::class);

            try {
                $bodyArr = json_decode((string)$challengeModeRun->challengeModeRunData->post_body, true);
                // Make sure we're regenerating this route!
                $bodyArr['settings']['publicKey'] = $dungeonRoute->public_key;

                $client->post(route('api.v1.combatlog.route.store'), [
                    'auth' => [
                        $user,
                        $password,
                    ],
                    'body'    => json_encode($bodyArr),
                    'headers' => [
                        'Content-Type' => 'application/json',
                    ],
                ]);
                $log->handleSuccess();

                $result = true;
            } catch (Throwable $e) {
                $log->handleRequestError(message: $e->getMessage());
            }
        } finally {
            $log->handleEnd(result: $result);
        }
    }
}
