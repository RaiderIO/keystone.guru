<?php

namespace App\Http\Middleware;

use App;
use App\Http\Middleware\Logging\DebugInfoContextLoggerLoggingInterface;
use App\Logging\SensitiveDataRedactor;
use App\Models\DungeonRoute\DungeonRoute;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Log;

class DebugInfoContextLogger
{
    public function __construct(private readonly DebugInfoContextLoggerLoggingInterface $log)
    {
    }

    public function handle(Request $request, Closure $next): \Symfony\Component\HttpFoundation\Response
    {
        if (App::runningUnitTests()) {
            return $next($request);
        }

        $context = $this->buildLogContext($request);

        Log::withContext($context);

        try {
            $this->log->handleStart(url: $request->url(), method: $request->method());

            /** @var Response $response */
            $response = $next($request);
            $response->header('X-Correlation-Id', $context['correlationId']);
        } finally {
            $this->log->handleEnd();
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildLogContext(Request $request): array
    {
        $dungeonRoute = $request->route('dungeonroute') ?? $request->route('dungeonRoute');

        $context = [
            'correlationId' => correlationId(),
        ];

        // We don't want this on any other environment because it's just spam - I know the URLs on those environments
        if (in_array(config('app.type'), [
            'production',
            'staging',
        ])) {
            $context['url'] = SensitiveDataRedactor::scrubString($request->fullUrl());
        }

        if ($dungeonRoute instanceof DungeonRoute) {
            $context = array_merge($context, [
                'publicKey'        => $dungeonRoute->public_key,
                'mappingVersionId' => $dungeonRoute->mapping_version_id,
            ]);
        }

        return $context;
    }
}
