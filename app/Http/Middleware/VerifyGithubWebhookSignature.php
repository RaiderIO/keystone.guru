<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @see https://dev.to/ryan1/how-to-validate-github-webhooks-with-laravel-and-php-2he1
 */
class VerifyGithubWebhookSignature
{
    /**
     * @throws BadRequestException|AccessDeniedHttpException|RuntimeException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (($signature = $request->headers->get('X-Hub-Signature')) == null) {
            throw new BadRequestException('Header not set');
        }

        $signatureParts = explode('=', $signature);

        if (count($signatureParts) != 2) {
            throw new BadRequestException('signature has invalid format');
        }

        $secret = config('keystoneguru.webhook.github.secret');
        if (!is_string($secret) || trim($secret) === '') {
            throw new RuntimeException('Github webhook secret is not configured');
        }

        $knownSignature = hash_hmac('sha1', $request->getContent(), $secret);

        if (!hash_equals($knownSignature, $signatureParts[1])) {
            throw new AccessDeniedHttpException('Could not verify request signature');
        }

        return $next($request);
    }
}
