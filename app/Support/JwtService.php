<?php

namespace App\Support;

/**
 * Minimal HS256 JWT implementation — drop-in for the Node backend's
 * jsonwebtoken usage. Produces the same claim shape ({sub, role, iat, exp})
 * and the same access/refresh split. The frontend only stores and forwards
 * tokens, so token compatibility with the old issuer is not required.
 */
class JwtService
{
    public static function secret(): string
    {
        return (string) config('jwt.secret');
    }

    /** '15m' | '7d' | '900' → seconds. */
    public static function parseTtl(string $ttl): int
    {
        if (is_numeric($ttl)) {
            return (int) $ttl;
        }
        $unit = strtolower(substr($ttl, -1));
        $value = (int) substr($ttl, 0, -1);
        return match ($unit) {
            's' => $value,
            'm' => $value * 60,
            'h' => $value * 3600,
            'd' => $value * 86400,
            default => (int) $ttl,
        };
    }

    public static function sign(array $payload, string $ttl): string
    {
        $now = time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $body = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + self::parseTtl($ttl),
        ]);
        $segments = [
            self::base64Url(json_encode($header)),
            self::base64Url(json_encode($body)),
        ];
        $signature = self::base64Url(hash_hmac('sha256', implode('.', $segments), self::secret(), true));

        return implode('.', [...$segments, $signature]);
    }

    /**
     * @return array decoded payload
     *
     * @throws AppError 401 with the exact Persian message the Node backend
     *                   used for expired vs invalid tokens
     */
    public static function verify(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new AppError('توکن نامعتبر است.', 401);
        }
        [$header, $body, $signature] = $parts;

        $expected = self::base64Url(hash_hmac('sha256', "$header.$body", self::secret(), true));
        if (!hash_equals($expected, $signature)) {
            throw new AppError('توکن نامعتبر است.', 401);
        }

        $payload = json_decode(self::base64UrlDecode($body), true);
        if (!is_array($payload) || !isset($payload['sub'])) {
            throw new AppError('توکن نامعتبر است.', 401);
        }

        if (isset($payload['exp']) && (int) $payload['exp'] < time()) {
            throw new AppError('نشست شما منقضی شده است، دوباره وارد شوید.', 401);
        }

        return $payload;
    }

    public static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}
