<?php
/**
 * 下载令牌：HMAC 签名、短时有效、无状态。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

if (!defined('ABSPATH')) {
    exit;
}

final class Token
{
    /**
     * @param array<string, mixed> $payload 载荷（uid、fid 等）。
     */
    public static function sign(array $payload, int $ttl): string
    {
        $payload['iat'] = time();
        $payload['exp'] = time() + $ttl;

        $encoded = self::b64url_encode((string) wp_json_encode($payload));
        $sig     = hash_hmac('sha256', $encoded, self::key(), true);

        return $encoded . '.' . self::b64url_encode($sig);
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public static function verify(string $token)
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return new \WP_Error('asfm_token_invalid', '下载令牌无效。', ['status' => 403]);
        }

        [$encoded, $sig] = $parts;

        $expected = self::b64url_encode(hash_hmac('sha256', $encoded, self::key(), true));

        if (!hash_equals($expected, $sig)) {
            return new \WP_Error('asfm_token_invalid', '下载令牌签名不匹配。', ['status' => 403]);
        }

        $json = self::b64url_decode($encoded);

        if ($json === '') {
            return new \WP_Error('asfm_token_invalid', '下载令牌内容损坏。', ['status' => 403]);
        }

        $payload = json_decode($json, true);

        if (!is_array($payload)) {
            return new \WP_Error('asfm_token_invalid', '下载令牌内容损坏。', ['status' => 403]);
        }

        if (($payload['exp'] ?? 0) < time()) {
            return new \WP_Error('asfm_token_expired', '下载链接已过期，请刷新页面重试。', ['status' => 403]);
        }

        return $payload;
    }

    private static function key(): string
    {
        if (function_exists('wp_salt')) {
            return wp_salt('auth');
        }

        return defined('AUTH_KEY') ? (string) AUTH_KEY : 'asfm-default-key';
    }

    public static function b64url_encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function b64url_decode(string $data): string
    {
        $padded = str_pad(strtr($data, '-_', '+/'), (int) (ceil(strlen($data) / 4) * 4), '=');

        $decoded = base64_decode($padded, true);

        return is_string($decoded) ? $decoded : '';
    }
}
