<?php
/**
 * JWT Helper Class
 * Handles JWT token generation and validation
 */

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class JWTHandler
{
    private static $secret;
    private static $expiration;

    public static function init()
    {
        self::$secret = $_SERVER['JWT_SECRET'] ?? $_ENV['JWT_SECRET'] ?? 'HeloFluxo_Secure_Token_2026_Key_!@#';
        self::$expiration = 86400; // 24 hours
    }

    /**
     * Generate JWT token
     */
    public static function encode($userId, $email, $role)
    {
        self::init();

        $issuedAt = time();
        $expire = $issuedAt + self::$expiration;

        $payload = [
            'iat' => $issuedAt,
            'exp' => $expire,
            'userId' => $userId,
            'email' => $email,
            'role' => $role
        ];

        return JWT::encode($payload, self::$secret, 'HS256');
    }

    /**
     * Decode and validate JWT token
     */
    public static function decode($token)
    {
        self::init();

        try {
            $decoded = JWT::decode($token, new Key(self::$secret, 'HS256'));
            return (array) $decoded;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Get token from Authorization header
     */
    public static function getBearerToken()
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];

        // Try getallheaders
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? null;

        // Try $_SERVER
        if (!$authHeader) {
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        }

        if ($authHeader) {
            $matches = [];
            if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * Verify token and return user data
     */
    public static function verifyToken($token = null)
    {
        if ($token === null) {
            $token = self::getBearerToken();
        }

        if (!$token) {
            return null;
        }

        $decoded = self::decode($token);
        if ($decoded && isset($decoded['userId'])) {
            // Update last activity
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("UPDATE users SET last_active_at = NOW() WHERE id = ?");
                $stmt->execute([$decoded['userId']]);
            } catch (Exception $e) {
                // Silent fail
            }
        }
        return $decoded;
    }
}
