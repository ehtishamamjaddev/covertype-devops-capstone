<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Database
{
    private PDO $pdo;

    public function __construct(string $dbPath, string $demoEmail, string $demoPassword)
    {
        if ($dbPath !== ':memory:') {
            $dir = dirname($dbPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $this->pdo = new PDO($dbPath === ':memory:' ? 'sqlite::memory:' : 'sqlite:' . $dbPath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA foreign_keys = ON;');

        $this->migrate();
        $this->seed($demoEmail, $demoPassword);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    private function migrate(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'researcher',
                created_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS forest_plots (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                wilderness_name TEXT NOT NULL,
                cover_type_id INTEGER NOT NULL,
                cover_type_name TEXT NOT NULL,
                elevation INTEGER NOT NULL,
                aspect INTEGER NOT NULL,
                slope INTEGER NOT NULL,
                notes TEXT NOT NULL,
                features_json TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS predictions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                predicted_class_id INTEGER NOT NULL,
                predicted_class_name TEXT NOT NULL,
                confidence REAL NOT NULL,
                model_name TEXT NOT NULL,
                model_version TEXT NOT NULL,
                probabilities_json TEXT NOT NULL,
                input_json TEXT NOT NULL,
                elevation INTEGER NOT NULL,
                wilderness_area INTEGER NOT NULL,
                soil_type INTEGER NOT NULL,
                created_at TEXT NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            );
        SQL);
    }

    private function seed(string $demoEmail, string $demoPassword): void
    {
        $userCount = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($userCount === 0) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, created_at) VALUES (:name, :email, :hash, :role, :created)'
            );
            $stmt->execute([
                'name' => 'Demo Researcher',
                'email' => strtolower(trim($demoEmail)),
                'hash' => password_hash($demoPassword, PASSWORD_BCRYPT),
                'role' => 'researcher',
                'created' => gmdate('c'),
            ]);
        }

        $plotCount = (int) $this->pdo->query('SELECT COUNT(*) FROM forest_plots')->fetchColumn();
        if ($plotCount === 0) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO forest_plots (code, title, wilderness_name, cover_type_id, cover_type_name, elevation, aspect, slope, notes, features_json)
                 VALUES (:code, :title, :wilderness, :cid, :cname, :elev, :aspect, :slope, :notes, :features)'
            );

            foreach (self::seedPlots() as $plot) {
                $stmt->execute([
                    'code' => $plot['code'],
                    'title' => $plot['title'],
                    'wilderness' => $plot['wilderness_name'],
                    'cid' => $plot['cover_type_id'],
                    'cname' => $plot['cover_type_name'],
                    'elev' => $plot['Elevation'],
                    'aspect' => $plot['Aspect'],
                    'slope' => $plot['Slope'],
                    'notes' => $plot['notes'],
                    'features' => json_encode($plot['features'], JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    /**
     * @param array<string, int> $overrides
     * @return array<string, int>
     */
    private static function buildFeatures(array $overrides, int $wildernessArea, int $soilType): array
    {
        $features = [
            'Elevation' => $overrides['Elevation'],
            'Aspect' => $overrides['Aspect'],
            'Slope' => $overrides['Slope'],
            'Horizontal_Distance_To_Hydrology' => $overrides['Horizontal_Distance_To_Hydrology'],
            'Vertical_Distance_To_Hydrology' => $overrides['Vertical_Distance_To_Hydrology'],
            'Horizontal_Distance_To_Roadways' => $overrides['Horizontal_Distance_To_Roadways'],
            'Hillshade_9am' => $overrides['Hillshade_9am'],
            'Hillshade_Noon' => $overrides['Hillshade_Noon'],
            'Hillshade_3pm' => $overrides['Hillshade_3pm'],
            'Horizontal_Distance_To_Fire_Points' => $overrides['Horizontal_Distance_To_Fire_Points'],
        ];
        for ($i = 1; $i <= 4; $i++) {
            $features['Wilderness_Area_' . $i] = $i === $wildernessArea ? 1 : 0;
        }
        for ($i = 1; $i <= 40; $i++) {
            $features['Soil_Type_' . $i] = $i === $soilType ? 1 : 0;
        }
        return $features;
    }

    /**
     * Curated catalog plots representing all 7 UCI Covertype classes across the 4 wilderness areas.
     *
     * @return list<array<string, mixed>>
     */
    private static function seedPlots(): array
    {
        $raw = [
            ['PLOT-101', 'Rawah Subalpine Ridge', 'Rawah Wilderness', 5, 'Aspen', 2596, 51, 3, 258, 0, 510, 221, 232, 148, 6279, 1, 29, 'Public Covertype observation #1 — gentle NE-facing Aspen stand near surface water.'],
            ['PLOT-102', 'Rawah Spruce Basin', 'Rawah Wilderness', 1, 'Spruce / fir', 3182, 342, 11, 212, 35, 3420, 198, 224, 165, 2980, 1, 29, 'High-elevation cool north-facing slope typical of Spruce/fir canopies.'],
            ['PLOT-103', 'Comanche Lodgepole Bench', 'Comanche Peak Wilderness', 2, 'Lodgepole pine', 2845, 134, 9, 340, 48, 1950, 234, 232, 128, 1840, 3, 23, 'Broad mid-elevation montane terrace dominated by Lodgepole pine.'],
            ['PLOT-104', 'Cache la Poudre Dry Slope', 'Cache la Poudre Wilderness', 3, 'Ponderosa pine', 2280, 182, 21, 120, 42, 870, 229, 241, 136, 940, 4, 10, 'Steep south-facing dry slope with Ponderosa pine overstory.'],
            ['PLOT-105', 'Cache Riparian Corridor', 'Cache la Poudre Wilderness', 4, 'Cottonwood / willow', 2085, 145, 8, 60, 7, 420, 228, 237, 142, 610, 4, 17, 'Low-elevation riparian patch adjacent to hydrology channel.'],
            ['PLOT-106', 'Comanche Shaded Ravine', 'Comanche Peak Wilderness', 6, 'Douglas-fir', 2390, 298, 18, 180, 62, 1110, 174, 225, 192, 1320, 4, 10, 'Cool NW ravine with afternoon insolation favoring Douglas-fir.'],
            ['PLOT-107', 'Neota Timberline Crest', 'Neota Wilderness', 7, 'Krummholz', 3452, 86, 16, 410, 94, 4120, 240, 212, 95, 2650, 2, 39, 'Exposed wind-sculpted timberline site supporting Krummholz vegetation.'],
            ['PLOT-108', 'Rawah Upper Trail', 'Rawah Wilderness', 1, 'Spruce / fir', 3090, 15, 14, 275, 22, 2890, 203, 216, 150, 3210, 1, 29, 'North-aspect conifer stand along upper watershed drainage.'],
        ];

        $plots = [];
        foreach ($raw as $r) {
            $overrides = [
                'Elevation' => $r[5],
                'Aspect' => $r[6],
                'Slope' => $r[7],
                'Horizontal_Distance_To_Hydrology' => $r[8],
                'Vertical_Distance_To_Hydrology' => $r[9],
                'Horizontal_Distance_To_Roadways' => $r[10],
                'Hillshade_9am' => $r[11],
                'Hillshade_Noon' => $r[12],
                'Hillshade_3pm' => $r[13],
                'Horizontal_Distance_To_Fire_Points' => $r[14],
            ];
            $plots[] = [
                'code' => $r[0],
                'title' => $r[1],
                'wilderness_name' => $r[2],
                'cover_type_id' => $r[3],
                'cover_type_name' => $r[4],
                'Elevation' => $r[5],
                'Aspect' => $r[6],
                'Slope' => $r[7],
                'notes' => $r[17],
                'features' => self::buildFeatures($overrides, $r[15], $r[16]),
            ];
        }
        return $plots;
    }
}
