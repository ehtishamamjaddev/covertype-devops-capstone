<?php

declare(strict_types=1);

namespace Tests;

use App\Validation;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    /** @return array<string, int> */
    private function sampleInput(): array
    {
        $data = [
            'Elevation' => 2596,
            'Aspect' => 51,
            'Slope' => 3,
            'Horizontal_Distance_To_Hydrology' => 258,
            'Vertical_Distance_To_Hydrology' => 0,
            'Horizontal_Distance_To_Roadways' => 510,
            'Hillshade_9am' => 221,
            'Hillshade_Noon' => 232,
            'Hillshade_3pm' => 148,
            'Horizontal_Distance_To_Fire_Points' => 6279,
        ];
        for ($i = 1; $i <= 4; $i++) {
            $data['Wilderness_Area_' . $i] = $i === 1 ? 1 : 0;
        }
        for ($i = 1; $i <= 40; $i++) {
            $data['Soil_Type_' . $i] = $i === 29 ? 1 : 0;
        }
        return $data;
    }

    public function testValidSamplePasses(): void
    {
        self::assertSame([], Validation::validateCovertypeInput($this->sampleInput()));
    }

    public function testOutOfRangeElevationFails(): void
    {
        $input = $this->sampleInput();
        $input['Elevation'] = 9999;
        $issues = Validation::validateCovertypeInput($input);
        self::assertNotEmpty($issues);
        self::assertStringContainsString('Elevation', $issues[0]);
    }

    public function testMultipleSoilTypesFail(): void
    {
        $input = $this->sampleInput();
        $input['Soil_Type_1'] = 1;
        $issues = Validation::validateCovertypeInput($input);
        self::assertContains('Select exactly one soil type.', $issues);
    }
}
