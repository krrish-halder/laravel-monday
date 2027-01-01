<?php

namespace KrrishHalder\LaravelMonday\Webhooks;

/**
 * Checks the HS256 JSON Web Tokens monday.com signs its requests with.
 */
final class Jwt
{
    /**
     * The token's claims, or null if it isn't an HS256 token signed with
     * this secret, or it has expired.
     *
     * @param  int  $leeway  Seconds of clock difference to allow.
     * @return array<string, mixed>|null
     */
    public static function claims(string $token, string $secret, int $leeway = 60): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3 || $secret === '') {
            return null;
        }

        [$header, $payload, $signature] = $parts;

        // Only HS256, so a token can't pick a weaker algorithm or "none".
        if ((self::decode($header)['alg'] ?? null) !== 'HS256') {
            return null;
        }

        $expected = self::base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $secret, true));

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $claims = self::decode($payload);

        if ($claims === null) {
            return null;
        }

        if (isset($claims['exp']) && is_numeric($claims['exp']) && time() > $claims['exp'] + $leeway) {
            return null;
        }

        return $claims;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(string $part): ?array
    {
        $json = base64_decode(strtr($part, '-_', '+/'), true);
        $data = is_string($json) ? json_decode($json, true) : null;

        return is_array($data) ? $data : null;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
