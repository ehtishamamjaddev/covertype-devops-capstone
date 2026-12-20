<?php

declare(strict_types=1);

namespace App;

use PDO;

final class AuthService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $secret
    ) {
    }

    /**
     * @return array{token: string, user: array{id: int, name: string, email: string, role: string, created_at: string}}
     */
    public function register(string $name, string $email, string $password): array
    {
        $normalizedEmail = strtolower(trim($email));
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $normalizedEmail]);
        if ($stmt->fetch()) {
            throw new \InvalidArgumentException('An account with this email already exists.');
        }

        $createdAt = gmdate('c');
        $insert = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role, created_at) VALUES (:name, :email, :hash, :role, :created)'
        );
        $insert->execute([
            'name' => trim($name),
            'email' => $normalizedEmail,
            'hash' => password_hash($password, PASSWORD_BCRYPT),
            'role' => 'researcher',
            'created' => $createdAt,
        ]);

        $user = [
            'id' => (int) $this->pdo->lastInsertId(),
            'name' => trim($name),
            'email' => $normalizedEmail,
            'role' => 'researcher',
            'created_at' => $createdAt,
        ];

        return ['token' => $this->issueToken($user['id'], $user['email'], $user['role']), 'user' => $user];
    }

    /**
     * @return array{token: string, user: array{id: int, name: string, email: string, role: string, created_at: string}}|null
     */
    public function login(string $email, string $password): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role, created_at FROM users WHERE email = :email'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $row = $stmt->fetch();

        if (!is_array($row) || !password_verify($password, (string) $row['password_hash'])) {
            return null;
        }

        $user = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'created_at' => (string) $row['created_at'],
        ];

        return ['token' => $this->issueToken($user['id'], $user['email'], $user['role']), 'user' => $user];
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, created_at: string}|null
     */
    public function verifyBearerHeader(?string $authHeader): ?array
    {
        if ($authHeader === null || !preg_match('/^Bearer\s+(\S+)$/i', trim($authHeader), $matches)) {
            return null;
        }

        $payload = $this->decodeToken($matches[1]);
        if ($payload === null) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT id, name, email, role, created_at FROM users WHERE id = :id');
        $stmt->execute(['id' => $payload['sub']]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    public function issueToken(int $userId, string $email, string $role): string
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $this->base64UrlEncode(json_encode([
            'sub' => $userId,
            'email' => $email,
            'role' => $role,
            'iat' => time(),
            'exp' => time() + 86400 * 7,
        ], JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, $this->secret, true));
        return $header . '.' . $payload . '.' . $signature;
    }

    /**
     * @return array{sub: int, email: string, role: string, iat: int, exp: int}|null
     */
    private function decodeToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $signature] = $parts;
        $expected = $this->base64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, $this->secret, true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $decoded = json_decode($this->base64UrlDecode($payload), true);
        if (!is_array($decoded) || !isset($decoded['sub'], $decoded['exp']) || (int) $decoded['exp'] < time()) {
            return null;
        }

        return [
            'sub' => (int) $decoded['sub'],
            'email' => (string) ($decoded['email'] ?? ''),
            'role' => (string) ($decoded['role'] ?? 'researcher'),
            'iat' => (int) ($decoded['iat'] ?? 0),
            'exp' => (int) $decoded['exp'],
        ];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $padded = str_pad(strtr($data, '-_', '+/'), (int) (ceil(strlen($data) / 4) * 4), '=');
        return (string) base64_decode($padded, true);
    }
}
