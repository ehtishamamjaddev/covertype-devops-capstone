<?php

declare(strict_types=1);

namespace Tests;

use App\AuthService;
use App\Database;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testRegisterLoginAndVerifyToken(): void
    {
        $db = new Database(':memory:', 'demo@example.com', 'DemoPass123!');
        $auth = new AuthService($db->pdo(), 'unit-test-secret');

        $reg = $auth->register('Alice Forest', 'alice@example.com', 'StrongPass99!');
        self::assertSame('alice@example.com', $reg['user']['email']);
        self::assertNotEmpty($reg['token']);

        $verified = $auth->verifyBearerHeader('Bearer ' . $reg['token']);
        self::assertNotNull($verified);
        self::assertSame('Alice Forest', $verified['name']);

        $login = $auth->login('alice@example.com', 'StrongPass99!');
        self::assertNotNull($login);
        self::assertSame($reg['user']['id'], $login['user']['id']);

        self::assertNull($auth->login('alice@example.com', 'wrong-password'));
        self::assertNull($auth->verifyBearerHeader('Bearer invalid.token.here'));
    }

    public function testDuplicateRegistrationThrows(): void
    {
        $db = new Database(':memory:', 'demo@example.com', 'DemoPass123!');
        $auth = new AuthService($db->pdo(), 'unit-test-secret');

        $this->expectException(\InvalidArgumentException::class);
        $auth->register('Duplicate', 'demo@example.com', 'AnotherPass1!');
    }
}
