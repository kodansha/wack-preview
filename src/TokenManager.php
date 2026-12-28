<?php

namespace WackPreview;

use Throwable;
use WP_Post;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Class TokenManager
 *
 * @package WackPreview
 */
final class TokenManager
{
    /**
     * Minimum key length in bytes for HS256, required by firebase/php-jwt
     */
    public const MIN_KEY_LENGTH = 32;

    private string $key;
    private int $expiry_time;
    private string $issuer = 'wack-preview';

    public function __construct()
    {
        $this->key = PluginSettings::get()->jwtSecretKey();
        $this->expiry_time = PluginSettings::get()->jwtExpiryTime();
    }

    /**
     * Whether the secret key is configured and long enough to sign tokens
     */
    public function hasValidKey(): bool
    {
        return strlen($this->key) >= self::MIN_KEY_LENGTH;
    }

    /**
     * Generate a preview token (JWT) which includes the post ID
     *
     * JWT payload example:
     * {
     *   // Post ID (always the ID, even if the "%slug%" template is set in the path mappings,
     *   // as a slug does not always identify a single post)
     *   "sub": 123,
     *   // Issuer (always set to `wack-preview`)
     *   "iss": "wack-preview",
     *   // Issued at (UNIX timestamp)
     *   "iat": 1630000000,
     *   // Expiry time (UNIX timestamp)
     *   "exp": 1630003600
     * }
     *
     * @param WP_Post $post
     *
     * @return string
     */
    public function generateToken(WP_Post $post): string
    {
        $time = time();
        $payload = [
            'sub' => (int) $post->ID,
            'iss' => $this->issuer,
            'iat' => $time,
            'exp' => $time + $this->expiry_time,
        ];

        return JWT::encode($payload, $this->key, 'HS256');
    }

    /**
     * Verify that a preview token (JWT) is valid and was issued for the given post
     *
     * @param string $token
     * @param WP_Post $post The post to be displayed
     *
     * @return bool
     */
    public function verifyToken(string $token, WP_Post $post): bool
    {
        if (!$this->hasValidKey()) {
            return false;
        }

        try {
            $payload = JWT::decode($token, new Key($this->key, 'HS256'));
        } catch (Throwable) {
            // Not only Exception, as a malformed header can also cause a TypeError
            return false;
        }

        // JWT::decode() accepts tokens without "exp", so its existence must be checked here
        if (!isset($payload->exp) || ($payload->iss ?? null) !== $this->issuer) {
            return false;
        }

        // Compare strictly, as a string "sub" is a slug in the tokens issued by older versions
        return ($payload->sub ?? null) === (int) $post->ID;
    }
}
