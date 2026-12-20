<?php

declare(strict_types=1);

namespace Tests;

use App\AuthService;
use App\Config;
use App\Database;
use App\MlClientInterface;
use App\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private function buildRouter(): Router
    {
        $config = new Config(
            'http://ml-stub:5000',
            ':memory:',
            'test-secret',
            ['http://localhost:8080'],
            'demo@covertype.local',
            'DemoPass123!'
        );
        $db = new Database(':memory:', $config->demoEmail, $config->demoPassword);
        $auth = new AuthService($db->pdo(), $config->appSecret);

        $stubMl = new class () implements MlClientInterface {
            public function get(string $path): array
            {
                if ($path === '/health') {
                    return ['status' => 200, 'body' => ['status' => 'ok', 'model_loaded' => true]];
                }
                return ['status' => 200, 'body' => ['model' => 'Histogram Gradient Boosting', 'accuracy' => 0.9]];
            }

            public function post(string $path, array $payload): array
            {
                return [
                    'status' => 200,
                    'body' => [
                        'prediction' => ['id' => 5, 'name' => 'Aspen'],
                        'probabilities' => ['1' => 0.05, '2' => 0.1, '3' => 0.01, '4' => 0.0, '5' => 0.82, '6' => 0.01, '7' => 0.01],
                        'model' => 'Histogram Gradient Boosting',
                        'model_version' => '1.0.0',
                    ],
                ];
            }
        };

        return new Router($config, $db->pdo(), $auth, $stubMl);
    }

    public function testHealthAndCorsPreflight(): void
    {
        $router = $this->buildRouter();

        $preflight = $router->dispatch('OPTIONS', '/api/predict', null, null, 'http://localhost:8080');
        self::assertSame(204, $preflight['status']);
        self::assertSame('http://localhost:8080', $preflight['headers']['Access-Control-Allow-Origin']);

        $health = $router->dispatch('GET', '/api/health', null, null, 'http://localhost:8080');
        self::assertSame(200, $health['status']);
        self::assertSame('ok', $health['body']['status']);
        self::assertTrue($health['body']['model_loaded']);
    }

    public function testFullWorkflowAuthCatalogPredictHistoryDelete(): void
    {
        $router = $this->buildRouter();

        $login = $router->dispatch('POST', '/api/auth/login', [
            'email' => 'demo@covertype.local',
            'password' => 'DemoPass123!',
        ], null, null);
        self::assertSame(200, $login['status']);
        $authHeader = 'Bearer ' . $login['body']['token'];

        $plots = $router->dispatch('GET', '/api/plots', null, $authHeader, null);
        self::assertSame(200, $plots['status']);
        self::assertGreaterThanOrEqual(7, $plots['body']['count']);

        $plotDetail = $router->dispatch('GET', '/api/plots/1', null, $authHeader, null);
        self::assertSame(200, $plotDetail['status']);
        $features = $plotDetail['body']['plot']['features'];
        self::assertCount(54, $features);

        $prediction = $router->dispatch('POST', '/api/predict', $features, $authHeader, null);
        self::assertSame(200, $prediction['status']);
        self::assertSame(5, $prediction['body']['prediction']['id']);
        $recordId = $prediction['body']['record_id'];
        self::assertSame('backend-php', $prediction['body']['orchestrated_by']);

        $history = $router->dispatch('GET', '/api/predictions', null, $authHeader, null);
        self::assertSame(200, $history['status']);
        self::assertSame(1, $history['body']['count']);

        $delete = $router->dispatch('DELETE', '/api/predictions/' . $recordId, null, $authHeader, null);
        self::assertSame(200, $delete['status']);
        self::assertTrue($delete['body']['deleted']);
    }
}
