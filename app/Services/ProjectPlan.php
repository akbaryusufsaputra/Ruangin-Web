<?php

namespace App\Services;

/**
 * Floor plan of a synced project, for the admin project page.
 *
 * Reads the app's ProjectSnapshot (`projects.payload_json`, format v1: floors, rooms,
 * walls, openings, columns as drift rows in camelCase) and keeps only what the 2D plan
 * draws. Wall coordinates are floor coordinates in metres (y grows downwards, as on
 * the phone). An opening sits on its wall from `offsetFromStartM` for `widthM`,
 * measured from the wall start, the same rule as the app's sketch painter.
 *
 * Notes, electrical points, material configs and trace images are not passed on.
 */
class ProjectPlan
{
    private const OPENING_STYLES = [
        'door' => ['singleDoor', 'doubleDoor', 'slidingDoor'],
        'window' => ['window', 'fixedWindow', 'ventilation'],
    ];

    /** @return array{floors: list<array>}|null null when the payload is missing, broken or a newer format */
    public static function fromPayload(?string $payload): ?array
    {
        if (blank($payload)) {
            return null;
        }
        $data = json_decode($payload, true);
        if (! is_array($data) || ! is_numeric($data['v'] ?? null) || (int) $data['v'] > 1) {
            return null;
        }

        $rows = fn (string $key) => array_values(array_filter((array) ($data[$key] ?? []), 'is_array'));

        $openingsByWall = [];
        foreach ($rows('openings') as $o) {
            $openingsByWall[(string) ($o['wallId'] ?? '')][] = $o;
        }
        $wallsByRoom = [];
        foreach ($rows('walls') as $w) {
            $wallsByRoom[(string) ($w['roomId'] ?? '')][] = $w;
        }
        $columnsByRoom = [];
        foreach ($rows('columns') as $c) {
            $columnsByRoom[(string) ($c['roomId'] ?? '')][] = $c;
        }
        $roomsByFloor = [];
        foreach ($rows('rooms') as $r) {
            $roomsByFloor[(string) ($r['floorId'] ?? '')][] = $r;
        }

        $floors = $rows('floors');
        usort($floors, fn ($a, $b) => ((int) ($a['levelIndex'] ?? 0)) <=> ((int) ($b['levelIndex'] ?? 0)));

        $out = [];
        foreach ($floors as $floor) {
            $rooms = [];
            foreach ($roomsByFloor[(string) ($floor['id'] ?? '')] ?? [] as $room) {
                $rooms[] = self::room($room, $wallsByRoom[(string) ($room['id'] ?? '')] ?? [], $openingsByWall, $columnsByRoom[(string) ($room['id'] ?? '')] ?? []);
            }
            $out[] = [
                'id' => (string) ($floor['id'] ?? ''),
                'name' => (string) ($floor['name'] ?? 'Lantai'),
                'level' => (int) ($floor['levelIndex'] ?? 0),
                'rooms' => $rooms,
                'bounds' => self::bounds($rooms),
            ];
        }

        return ['floors' => $out];
    }

    private static function room(array $room, array $walls, array $openingsByWall, array $columns): array
    {
        usort($walls, fn ($a, $b) => ((int) ($a['orderIndex'] ?? 0)) <=> ((int) ($b['orderIndex'] ?? 0)));

        $outWalls = [];
        $openings = [];
        $polygon = [];
        foreach ($walls as $w) {
            [$x1, $y1, $x2, $y2] = [self::num($w['startX'] ?? 0), self::num($w['startY'] ?? 0), self::num($w['endX'] ?? 0), self::num($w['endY'] ?? 0)];
            $geomLength = hypot($x2 - $x1, $y2 - $y1);
            $length = self::num($w['lengthM'] ?? 0) > 0 ? self::num($w['lengthM']) : $geomLength;
            $polygon[] = [$x1, $y1];
            $outWalls[] = [
                'x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2,
                'length' => round($length, 3),
                'thickness' => max(0.02, self::num($w['thicknessM'] ?? 0.15)),
            ];

            if ($geomLength <= 0 || $length <= 0) {
                continue;
            }
            // Same as the sketch painter: metres along the wall, scaled onto its drawn segment.
            [$ux, $uy] = [($x2 - $x1) / $length, ($y2 - $y1) / $length];
            foreach ($openingsByWall[(string) ($w['id'] ?? '')] ?? [] as $o) {
                $type = ($o['type'] ?? '') === 'window' ? 'window' : 'door';
                $config = is_string($o['configJson'] ?? null) ? (json_decode($o['configJson'], true) ?: []) : [];
                $style = in_array($config['style'] ?? null, self::OPENING_STYLES[$type], true)
                    ? $config['style']
                    : ($type === 'door' ? 'singleDoor' : 'window');
                $start = min(max(self::num($o['offsetFromStartM'] ?? 0.5), 0), $length);
                $end = min(max($start + self::num($o['widthM'] ?? 0), 0), $length);
                $openings[] = [
                    'type' => $type,
                    'style' => $style,
                    'x1' => round($x1 + $ux * $start, 4), 'y1' => round($y1 + $uy * $start, 4),
                    'x2' => round($x1 + $ux * $end, 4), 'y2' => round($y1 + $uy * $end, 4),
                    'thickness' => max(0.02, self::num($w['thicknessM'] ?? 0.15)),
                    'hinge_at_end' => ($config['hingeAtEnd'] ?? false) === true,
                    'swings_left' => ($config['swingsLeft'] ?? true) !== false,
                    'width' => round(self::num($o['widthM'] ?? 0), 3),
                    'height' => round(self::num($o['heightM'] ?? 0), 3),
                ];
            }
        }

        return [
            'id' => (string) ($room['id'] ?? ''),
            'name' => (string) ($room['name'] ?? 'Ruangan'),
            'ceiling_height' => round(self::num($room['ceilingHeightM'] ?? 3), 2),
            'area' => round(self::area($polygon), 2),
            'polygon' => $polygon,
            'walls' => $outWalls,
            'openings' => $openings,
            'columns' => array_map(fn (array $c) => [
                'x' => self::num($c['centerX'] ?? 0),
                'y' => self::num($c['centerY'] ?? 0),
                'width' => max(0.05, self::num($c['widthM'] ?? 0.2)),
                'depth' => max(0.05, self::num($c['depthM'] ?? 0.2)),
                'rotation' => self::num($c['rotationDeg'] ?? 0),
            ], $columns),
        ];
    }

    /** Shoelace area of the wall chain (start points in wall order). */
    private static function area(array $polygon): float
    {
        $n = count($polygon);
        if ($n < 3) {
            return 0.0;
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            [$x1, $y1] = $polygon[$i];
            [$x2, $y2] = $polygon[($i + 1) % $n];
            $sum += $x1 * $y2 - $x2 * $y1;
        }

        return abs($sum) / 2;
    }

    /** @return array{min_x: float, min_y: float, max_x: float, max_y: float}|null */
    private static function bounds(array $rooms): ?array
    {
        $xs = [];
        $ys = [];
        foreach ($rooms as $room) {
            foreach ($room['walls'] as $w) {
                array_push($xs, $w['x1'], $w['x2']);
                array_push($ys, $w['y1'], $w['y2']);
            }
            foreach ($room['columns'] as $c) {
                $xs[] = $c['x'];
                $ys[] = $c['y'];
            }
        }

        return $xs === [] ? null : ['min_x' => min($xs), 'min_y' => min($ys), 'max_x' => max($xs), 'max_y' => max($ys)];
    }

    private static function num(mixed $v): float
    {
        return is_numeric($v) && is_finite((float) $v) ? (float) $v : 0.0;
    }
}
