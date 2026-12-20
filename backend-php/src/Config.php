<?php

declare(strict_types=1);

namespace App;

final class Config
{
    public readonly string $mlServiceUrl;
    public readonly string $dbPath;
    public readonly string $appSecret;
    /** @var list<string> */
    public readonly array $allowedOrigins;
    public readonly string $demoEmail;
    public readonly string $demoPassword;

    /**
     * @param list<string> $allowedOrigins
     */
    public function __construct(
        string $mlServiceUrl,
        string $dbPath,
        string $appSecret,
        array $allowedOrigins,
        string $demoEmail,
        string $demoPassword
    ) {
        $this->mlServiceUrl = rtrim($mlServiceUrl, '/');
        $this->dbPath = $dbPath;
        $this->appSecret = $appSecret;
        $this->allowedOrigins = $allowedOrigins;
        $this->demoEmail = $demoEmail;
        $this->demoPassword = $demoPassword;
    }

    public static function fromEnv(): self
    {
        $originsRaw = self::env('CORS_ALLOWED_ORIGINS', 'http://localhost:8080,http://localhost:4200,http://127.0.0.1:8080');
        $origins = array_values(array_filter(array_map('trim', explode(',', $originsRaw)), static fn (string $o): bool => $o !== ''));

        return new self(
            self::env('ML_SERVICE_URL', 'http://ml-service:5000'),
            self::env('DB_PATH', '/var/lib/covertype/covertype.sqlite'),
            self::env('APP_SECRET', 'change-me-in-env-file-covertype-secret'),
            $origins,
            self::env('DEMO_USER_EMAIL', 'researcher@covertype.local'),
            self::env('DEMO_USER_PASSWORD', 'CovertypeDemo!2026')
        );
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);
        return ($value !== false && $value !== '') ? $value : $default;
    }
}
