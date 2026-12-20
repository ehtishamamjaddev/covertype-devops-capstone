<?php

declare(strict_types=1);

namespace App;

final class Validation
{
    /** @var array<string, array{min: int, max: int}> */
    public const NUMERIC_RANGES = [
        'Elevation' => ['min' => 1859, 'max' => 3858],
        'Aspect' => ['min' => 0, 'max' => 360],
        'Slope' => ['min' => 0, 'max' => 66],
        'Horizontal_Distance_To_Hydrology' => ['min' => 0, 'max' => 1397],
        'Vertical_Distance_To_Hydrology' => ['min' => -173, 'max' => 601],
        'Horizontal_Distance_To_Roadways' => ['min' => 0, 'max' => 7117],
        'Hillshade_9am' => ['min' => 0, 'max' => 255],
        'Hillshade_Noon' => ['min' => 0, 'max' => 255],
        'Hillshade_3pm' => ['min' => 0, 'max' => 255],
        'Horizontal_Distance_To_Fire_Points' => ['min' => 0, 'max' => 7173],
    ];

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function validateRegistration(array $data): array
    {
        $issues = [];
        $name = trim((string) ($data['name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if (strlen($name) < 2) {
            $issues[] = 'Name must be at least 2 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $issues[] = 'A valid email address is required.';
        }
        if (strlen($password) < 8) {
            $issues[] = 'Password must be at least 8 characters.';
        }
        return $issues;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function validateCovertypeInput(array $data): array
    {
        $issues = [];
        $expected = array_keys(self::NUMERIC_RANGES);
        for ($i = 1; $i <= 4; $i++) {
            $expected[] = 'Wilderness_Area_' . $i;
        }
        for ($i = 1; $i <= 40; $i++) {
            $expected[] = 'Soil_Type_' . $i;
        }

        $missing = array_values(array_diff($expected, array_keys($data)));
        if ($missing !== []) {
            $preview = implode(', ', array_slice($missing, 0, 6));
            $issues[] = 'Missing required features: ' . $preview . (count($missing) > 6 ? '...' : '');
            return $issues;
        }

        foreach (self::NUMERIC_RANGES as $field => $range) {
            $val = $data[$field];
            if (is_bool($val) || (!is_int($val) && !is_float($val))) {
                $issues[] = "{$field} must be a number.";
                continue;
            }
            if ($val < $range['min'] || $val > $range['max']) {
                $issues[] = "{$field} must be between {$range['min']} and {$range['max']}.";
            }
        }

        $wildernessSum = 0;
        for ($i = 1; $i <= 4; $i++) {
            $val = $data['Wilderness_Area_' . $i];
            if (is_bool($val) || !in_array($val, [0, 1], true)) {
                $issues[] = "Wilderness_Area_{$i} must be 0 or 1.";
            } else {
                $wildernessSum += $val;
            }
        }
        if ($wildernessSum !== 1) {
            $issues[] = 'Select exactly one wilderness area.';
        }

        $soilSum = 0;
        for ($i = 1; $i <= 40; $i++) {
            $val = $data['Soil_Type_' . $i];
            if (is_bool($val) || !in_array($val, [0, 1], true)) {
                $issues[] = "Soil_Type_{$i} must be 0 or 1.";
            } else {
                $soilSum += $val;
            }
        }
        if ($soilSum !== 1) {
            $issues[] = 'Select exactly one soil type.';
        }

        return $issues;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function selectedIndex(array $data, string $prefix, int $count): int
    {
        for ($i = 1; $i <= $count; $i++) {
            if (($data[$prefix . $i] ?? 0) === 1) {
                return $i;
            }
        }
        return 0;
    }
}
