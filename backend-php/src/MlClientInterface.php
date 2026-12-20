<?php

declare(strict_types=1);

namespace App;

interface MlClientInterface
{
    /** @return array{status: int, body: array<string, mixed>} */
    public function get(string $path): array;

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function post(string $path, array $payload): array;
}
