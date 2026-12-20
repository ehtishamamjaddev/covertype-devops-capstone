<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Router
{
    public function __construct(
        private readonly Config $config,
        private readonly PDO $pdo,
        private readonly AuthService $auth,
        private readonly MlClientInterface $ml
    ) {
    }

    /**
     * @param array<string, mixed>|null $jsonBody
     * @param array<string, string> $query
     * @return array{status: int, body: array<string, mixed>, headers: array<string, string>}
     */
    public function dispatch(
        string $method,
        string $path,
        ?array $jsonBody,
        ?string $authHeader,
        ?string $originHeader,
        array $query = []
    ): array {
        $corsHeaders = $this->buildCorsHeaders($originHeader);
        $method = strtoupper($method);
        $cleanPath = rtrim($path, '/') ?: '/';

        if ($method === 'OPTIONS') {
            return ['status' => 204, 'body' => [], 'headers' => $corsHeaders];
        }

        if ($cleanPath === '/' || $cleanPath === '/api') {
            return $this->json(200, [
                'service' => 'Covertype PHP Backend API',
                'version' => '1.0.0',
                'status' => 'ok',
                'endpoints' => [
                    'GET /api/health',
                    'GET /api/metrics',
                    'GET /api/schema',
                    'POST /api/auth/register',
                    'POST /api/auth/login',
                    'GET /api/auth/me',
                    'GET /api/plots',
                    'GET /api/plots/{id}',
                    'POST /api/predict',
                    'GET /api/predictions',
                    'DELETE /api/predictions/{id}',
                ],
            ], $corsHeaders);
        }

        if ($method === 'GET' && $cleanPath === '/api/health') {
            $mlHealth = $this->ml->get('/health');
            $mlOk = $mlHealth['status'] === 200 && (($mlHealth['body']['model_loaded'] ?? false) === true);
            return $this->json(200, [
                'status' => $mlOk ? 'ok' : 'degraded',
                'service' => 'backend-php',
                'php_version' => PHP_VERSION,
                'database' => 'ok',
                'model_loaded' => $mlOk,
                'ml_service' => $mlHealth['body'],
            ], $corsHeaders);
        }

        if ($method === 'GET' && $cleanPath === '/api/metrics') {
            $resp = $this->ml->get('/metrics');
            return $this->json($resp['status'], $resp['body'], $corsHeaders);
        }

        if ($method === 'GET' && $cleanPath === '/api/schema') {
            $resp = $this->ml->get('/schema');
            return $this->json($resp['status'], $resp['body'], $corsHeaders);
        }

        if ($method === 'POST' && $cleanPath === '/api/auth/register') {
            $body = $jsonBody ?? [];
            $issues = Validation::validateRegistration($body);
            if ($issues !== []) {
                return $this->json(400, ['error' => 'Invalid registration data', 'details' => $issues], $corsHeaders);
            }
            try {
                $result = $this->auth->register(
                    (string) $body['name'],
                    (string) $body['email'],
                    (string) $body['password']
                );
                return $this->json(201, $result, $corsHeaders);
            } catch (\InvalidArgumentException $exc) {
                return $this->json(409, ['error' => $exc->getMessage()], $corsHeaders);
            }
        }

        if ($method === 'POST' && $cleanPath === '/api/auth/login') {
            $body = $jsonBody ?? [];
            $email = (string) ($body['email'] ?? '');
            $password = (string) ($body['password'] ?? '');
            if ($email === '' || $password === '') {
                return $this->json(400, ['error' => 'Email and password are required.'], $corsHeaders);
            }
            $result = $this->auth->login($email, $password);
            if ($result === null) {
                return $this->json(401, ['error' => 'Invalid email or password.'], $corsHeaders);
            }
            return $this->json(200, $result, $corsHeaders);
        }

        if ($method === 'GET' && $cleanPath === '/api/auth/me') {
            $user = $this->auth->verifyBearerHeader($authHeader);
            if ($user === null) {
                return $this->json(401, ['error' => 'Authentication required.'], $corsHeaders);
            }
            return $this->json(200, ['user' => $user], $corsHeaders);
        }

        if ($method === 'GET' && $cleanPath === '/api/plots') {
            $coverFilter = isset($query['cover_type']) && ctype_digit($query['cover_type'])
                ? (int) $query['cover_type']
                : null;
            if ($coverFilter !== null) {
                $stmt = $this->pdo->prepare(
                    'SELECT id, code, title, wilderness_name, cover_type_id, cover_type_name, elevation, aspect, slope, notes
                     FROM forest_plots WHERE cover_type_id = :cid ORDER BY id ASC'
                );
                $stmt->execute(['cid' => $coverFilter]);
            } else {
                $stmt = $this->pdo->query(
                    'SELECT id, code, title, wilderness_name, cover_type_id, cover_type_name, elevation, aspect, slope, notes
                     FROM forest_plots ORDER BY id ASC'
                );
            }
            $rows = $stmt->fetchAll();
            return $this->json(200, ['plots' => $rows, 'count' => count($rows)], $corsHeaders);
        }

        if ($method === 'GET' && preg_match('#^/api/plots/(\d+)$#', $cleanPath, $matches)) {
            $stmt = $this->pdo->prepare(
                'SELECT id, code, title, wilderness_name, cover_type_id, cover_type_name, elevation, aspect, slope, notes, features_json
                 FROM forest_plots WHERE id = :id'
            );
            $stmt->execute(['id' => (int) $matches[1]]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                return $this->json(404, ['error' => 'Forest plot not found.'], $corsHeaders);
            }
            $row['features'] = json_decode((string) $row['features_json'], true);
            unset($row['features_json']);
            return $this->json(200, ['plot' => $row], $corsHeaders);
        }

        if ($method === 'POST' && $cleanPath === '/api/predict') {
            $payload = $jsonBody ?? [];
            $issues = Validation::validateCovertypeInput($payload);
            if ($issues !== []) {
                return $this->json(400, ['error' => 'Invalid input', 'details' => $issues], $corsHeaders);
            }

            $mlResp = $this->ml->post('/predict', $payload);
            if ($mlResp['status'] !== 200) {
                return $this->json($mlResp['status'], $mlResp['body'], $corsHeaders);
            }

            $body = $mlResp['body'];
            $prediction = is_array($body['prediction'] ?? null) ? $body['prediction'] : ['id' => 0, 'name' => 'Unknown'];
            $probabilities = is_array($body['probabilities'] ?? null) ? $body['probabilities'] : [];
            $classId = (int) ($prediction['id'] ?? 0);
            $className = (string) ($prediction['name'] ?? 'Unknown');
            $confidence = isset($probabilities[(string) $classId]) ? (float) $probabilities[(string) $classId] : 0.0;
            $modelName = (string) ($body['model'] ?? 'Histogram Gradient Boosting');
            $modelVersion = (string) ($body['model_version'] ?? '1.0.0');

            $user = $this->auth->verifyBearerHeader($authHeader);
            $createdAt = gmdate('c');

            $stmt = $this->pdo->prepare(
                'INSERT INTO predictions (user_id, predicted_class_id, predicted_class_name, confidence, model_name, model_version, probabilities_json, input_json, elevation, wilderness_area, soil_type, created_at)
                 VALUES (:uid, :cid, :cname, :conf, :mname, :mver, :probs, :input, :elev, :wa, :soil, :created)'
            );
            $stmt->execute([
                'uid' => $user !== null ? $user['id'] : null,
                'cid' => $classId,
                'cname' => $className,
                'conf' => round($confidence, 6),
                'mname' => $modelName,
                'mver' => $modelVersion,
                'probs' => json_encode($probabilities, JSON_THROW_ON_ERROR),
                'input' => json_encode($payload, JSON_THROW_ON_ERROR),
                'elev' => (int) $payload['Elevation'],
                'wa' => Validation::selectedIndex($payload, 'Wilderness_Area_', 4),
                'soil' => Validation::selectedIndex($payload, 'Soil_Type_', 40),
                'created' => $createdAt,
            ]);

            $body['record_id'] = (int) $this->pdo->lastInsertId();
            $body['saved_by'] = $user !== null ? $user['email'] : 'guest';
            $body['created_at'] = $createdAt;
            $body['orchestrated_by'] = 'backend-php';

            return $this->json(200, $body, $corsHeaders);
        }

        if ($method === 'GET' && $cleanPath === '/api/predictions') {
            $user = $this->auth->verifyBearerHeader($authHeader);
            $scope = $query['scope'] ?? '';
            if ($user !== null && $scope !== 'all') {
                $stmt = $this->pdo->prepare(
                    'SELECT id, user_id, predicted_class_id, predicted_class_name, confidence, model_name, model_version, elevation, wilderness_area, soil_type, created_at
                     FROM predictions WHERE user_id = :uid ORDER BY id DESC LIMIT 50'
                );
                $stmt->execute(['uid' => $user['id']]);
            } else {
                $stmt = $this->pdo->query(
                    'SELECT id, user_id, predicted_class_id, predicted_class_name, confidence, model_name, model_version, elevation, wilderness_area, soil_type, created_at
                     FROM predictions ORDER BY id DESC LIMIT 50'
                );
            }
            $rows = $stmt->fetchAll();
            return $this->json(200, ['predictions' => $rows, 'count' => count($rows)], $corsHeaders);
        }

        if ($method === 'DELETE' && preg_match('#^/api/predictions/(\d+)$#', $cleanPath, $matches)) {
            $user = $this->auth->verifyBearerHeader($authHeader);
            if ($user === null) {
                return $this->json(401, ['error' => 'Authentication required to delete prediction records.'], $corsHeaders);
            }
            $id = (int) $matches[1];
            $stmt = $this->pdo->prepare('DELETE FROM predictions WHERE id = :id AND user_id = :uid');
            $stmt->execute(['id' => $id, 'uid' => $user['id']]);
            if ($stmt->rowCount() === 0) {
                return $this->json(404, ['error' => 'Prediction record not found or not owned by user.'], $corsHeaders);
            }
            return $this->json(200, ['deleted' => true, 'id' => $id], $corsHeaders);
        }

        return $this->json(404, ['error' => 'Endpoint not found.', 'path' => $cleanPath], $corsHeaders);
    }

    /**
     * @return array<string, string>
     */
    private function buildCorsHeaders(?string $originHeader): array
    {
        $headers = [
            'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
            'Access-Control-Max-Age' => '86400',
            'Vary' => 'Origin',
        ];
        if ($originHeader !== null && $originHeader !== '') {
            if (in_array('*', $this->config->allowedOrigins, true) || in_array($originHeader, $this->config->allowedOrigins, true)) {
                $headers['Access-Control-Allow-Origin'] = $originHeader;
                $headers['Access-Control-Allow-Credentials'] = 'true';
            }
        } elseif ($this->config->allowedOrigins !== []) {
            $headers['Access-Control-Allow-Origin'] = $this->config->allowedOrigins[0];
        }
        return $headers;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @return array{status: int, body: array<string, mixed>, headers: array<string, string>}
     */
    private function json(int $status, array $body, array $headers): array
    {
        $headers['Content-Type'] = 'application/json; charset=utf-8';
        return ['status' => $status, 'body' => $body, 'headers' => $headers];
    }
}
