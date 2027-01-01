<?php

namespace KrrishHalder\LaravelMonday\Http\Controllers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use KrrishHalder\LaravelMonday\Events\WebhookReceived;
use KrrishHalder\LaravelMonday\Webhooks\Jwt;

/**
 * Receives monday.com webhooks. Register it with Route::mondayWebhooks().
 */
class WebhookController
{
    public function __invoke(Request $request, Dispatcher $events, Config $config): JsonResponse
    {
        // monday.com checks a new webhook's URL by sending a challenge to send back.
        $challenge = $request->json('challenge');

        if (is_string($challenge)) {
            return new JsonResponse(['challenge' => $challenge]);
        }

        $claims = null;
        $secret = $config->get('monday.webhooks.signing_secret');

        if (filled($secret)) {
            $token = Str::after((string) $request->header('Authorization'), 'Bearer ');
            $claims = Jwt::claims($token, (string) $secret);

            if ($claims === null) {
                return new JsonResponse(['message' => 'The webhook signature is missing or invalid.'], 401);
            }
        }

        $event = $request->json('event');

        if (! is_array($event)) {
            return new JsonResponse(['message' => 'The request has no event.'], 400);
        }

        $events->dispatch(WebhookReceived::fromPayload($event, $claims));

        return new JsonResponse(['received' => true]);
    }
}
