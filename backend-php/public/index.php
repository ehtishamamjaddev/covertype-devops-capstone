<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\AuthService;
use App\Config;
use App\Database;
use App\MlClient;
use App\Router;

$config = Config::fromEnv();
$database = new Database($config->dbPath, $config->demoEmail, $config->demoPassword);
$auth = new AuthService($database->pdo(), $config->appSecret);
$mlClient = new MlClient($config->mlServiceUrl);
$router = new Router($config, $database->pdo(), $auth, $mlClient);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

$rawBody = file_get_contents('php://input');
$jsonBody = null;
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
if ($authHeader === null && function_exists('apache_request_headers')) {
    $headers = apache_request_headers();
    foreach ($headers as $k => $v) {
        if (strtolower((string) $k) === 'authorization') {
            $authHeader = (string) $v;
            break;
        }
    }
}

$originHeader = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : null;

/** @var array<string, string> $query */
$query = [];
foreach ($_GET as $k => $v) {
    if (is_string($v)) {
        $query[(string) $k] = $v;
    }
}

$response = $router->dispatch($method, $path, $jsonBody, $authHeader, $originHeader, $query);

http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header($name . ': ' . $value);
}

if ($response['status'] !== 204) {
    echo json_encode($response['body'], JSON_THROW_ON_ERROR);
}
