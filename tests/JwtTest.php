<?php

namespace KrrishHalder\LaravelMonday\Tests;

use KrrishHalder\LaravelMonday\Webhooks\Jwt;
use PHPUnit\Framework\TestCase;

class JwtTest extends TestCase
{
    public function test_it_returns_the_claims_of_a_token_signed_with_the_secret(): void
    {
        $token = self::token(['accountId' => 1, 'exp' => time() + 60], 'secret');

        $this->assertSame(1, Jwt::claims($token, 'secret')['accountId']);
    }

    public function test_it_accepts_a_token_made_by_another_library(): void
    {
        // The example token on jwt.io.
        $token = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIiwibmFtZSI6IkpvaG4gRG9lIiwiaWF0IjoxNTE2MjM5MDIyfQ.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c';

        $this->assertSame('John Doe', Jwt::claims($token, 'your-256-bit-secret')['name']);
        $this->assertNull(Jwt::claims($token, 'another-secret'));
    }

    public function test_it_rejects_a_token_signed_with_another_secret(): void
    {
        $this->assertNull(Jwt::claims(self::token(['accountId' => 1], 'other'), 'secret'));
    }

    public function test_it_rejects_a_changed_payload(): void
    {
        [$header, , $signature] = explode('.', self::token(['accountId' => 1], 'secret'));
        $payload = self::encode(json_encode(['accountId' => 2]));

        $this->assertNull(Jwt::claims("{$header}.{$payload}.{$signature}", 'secret'));
    }

    public function test_it_rejects_an_expired_token_after_the_leeway(): void
    {
        $this->assertNotNull(Jwt::claims(self::token(['exp' => time() - 30], 'secret'), 'secret'));
        $this->assertNull(Jwt::claims(self::token(['exp' => time() - 90], 'secret'), 'secret'));
        $this->assertNull(Jwt::claims(self::token(['exp' => time() - 30], 'secret'), 'secret', leeway: 0));
    }

    public function test_it_only_accepts_hs256(): void
    {
        $payload = self::encode(json_encode(['accountId' => 1]));

        // An unsigned token.
        $none = self::encode(json_encode(['alg' => 'none', 'typ' => 'JWT']));
        $this->assertNull(Jwt::claims("{$none}.{$payload}.", 'secret'));

        // A token signed with another algorithm, even with the right secret.
        $hs512 = self::encode(json_encode(['alg' => 'HS512', 'typ' => 'JWT']));
        $signature = self::encode(hash_hmac('sha512', "{$hs512}.{$payload}", 'secret', true));
        $this->assertNull(Jwt::claims("{$hs512}.{$payload}.{$signature}", 'secret'));
    }

    public function test_it_rejects_malformed_tokens_and_an_empty_secret(): void
    {
        $this->assertNull(Jwt::claims('not-a-token', 'secret'));
        $this->assertNull(Jwt::claims('a.b.c', 'secret'));
        $this->assertNull(Jwt::claims('', 'secret'));
        $this->assertNull(Jwt::claims(self::token(['accountId' => 1], ''), ''));
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public static function token(array $claims, string $secret): string
    {
        $header = self::encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::encode(json_encode($claims));

        return "{$header}.{$payload}.".self::encode(hash_hmac('sha256', "{$header}.{$payload}", $secret, true));
    }

    private static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
