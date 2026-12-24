<?php

namespace App\Services\Geo;

use InvalidArgumentException;

/**
 * Operasi geometri untuk GeoJSON Polygon dan MultiPolygon.
 *
 * GeoJSON menyimpan koordinat sebagai [longitude, latitude]; seluruh metode publik menerima (lat, lng) agar tidak tertukar.
 */
class Geometry
{
    private const R = 6371008.8;

    /** Memeriksa dan menormalkan geometri (menerima Geometry atau Feature). */
    public static function normalize(array $g): array
    {
        if (($g['type'] ?? '') === 'Feature') {
            $g = $g['geometry'] ?? [];
        }
        $type = $g['type'] ?? '';
        if (! in_array($type, ['Polygon', 'MultiPolygon'], true) || ! is_array($g['coordinates'] ?? null)) {
            throw new InvalidArgumentException('Area harus berupa Polygon atau MultiPolygon.');
        }
        $polygons = $type === 'Polygon' ? [$g['coordinates']] : $g['coordinates'];
        $total = 0;
        foreach ($polygons as &$rings) {
            if (! is_array($rings) || ! $rings) {
                throw new InvalidArgumentException('Polygon kosong.');
            }
            foreach ($rings as &$ring) {
                $clean = [];
                foreach (is_array($ring) ? $ring : [] as $p) {
                    if (! is_array($p) || ! is_numeric($p[0] ?? null) || ! is_numeric($p[1] ?? null)) {
                        throw new InvalidArgumentException('Koordinat tidak valid.');
                    }
                    [$lng, $lat] = [(float) $p[0], (float) $p[1]];
                    if (abs($lat) > 90 || abs($lng) > 180) {
                        throw new InvalidArgumentException('Koordinat di luar rentang. GeoJSON memakai urutan [longitude, latitude].');
                    }
                    if (! $clean || $clean[count($clean) - 1] !== [$lng, $lat]) {
                        $clean[] = [$lng, $lat];
                    }
                }
                if ($clean && $clean[0] !== $clean[count($clean) - 1]) {
                    $clean[] = $clean[0];
                }
                if (count($clean) < 4) {
                    throw new InvalidArgumentException('Polygon membutuhkan minimal tiga titik berbeda.');
                }
                $total += count($clean);
                if ($total > 5000) {
                    throw new InvalidArgumentException('Polygon terlalu rumit (maksimum 5.000 titik).');
                }
                if (self::selfIntersects($clean)) {
                    throw new InvalidArgumentException('Garis polygon saling berpotongan. Rapikan bentuknya.');
                }
                $ring = $clean;
            }
            unset($ring);
            $rings = array_values($rings);
        }
        unset($rings);

        return ['type' => $type, 'coordinates' => $type === 'Polygon' ? $polygons[0] : array_values($polygons)];
    }

    /** Point in polygon (ray casting), termasuk lubang di dalam polygon. */
    public static function contains(array $g, float $lat, float $lng): bool
    {
        foreach (self::polygons($g) as $rings) {
            if (! self::inRing($rings[0], $lat, $lng)) {
                continue;
            }
            foreach (array_slice($rings, 1) as $hole) {
                if (self::inRing($hole, $lat, $lng)) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }

    /** Jarak terdekat (meter) ke garis batas polygon. */
    public static function distanceToBoundary(array $g, float $lat, float $lng): float
    {
        $kx = cos(deg2rad($lat)) * self::R * M_PI / 180;
        $ky = self::R * M_PI / 180;
        $best = INF;
        foreach (self::polygons($g) as $rings) {
            foreach ($rings as $ring) {
                for ($i = 1, $n = count($ring); $i < $n; $i++) {
                    $ax = ($ring[$i - 1][0] - $lng) * $kx;
                    $ay = ($ring[$i - 1][1] - $lat) * $ky;
                    $dx = ($ring[$i][0] - $lng) * $kx - $ax;
                    $dy = ($ring[$i][1] - $lat) * $ky - $ay;
                    $len = $dx * $dx + $dy * $dy;
                    $t = $len > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $len)) : 0;
                    $best = min($best, hypot($ax + $t * $dx, $ay + $t * $dy));
                }
            }
        }

        return $best;
    }

    /** Luas (m2) pada bola, dikurangi lubang. */
    public static function area(array $g): float
    {
        $sum = 0.0;
        foreach (self::polygons($g) as $rings) {
            foreach ($rings as $i => $ring) {
                $a = 0.0;
                for ($k = 1, $n = count($ring); $k < $n; $k++) {
                    $a += deg2rad($ring[$k][0] - $ring[$k - 1][0]) * (2 + sin(deg2rad($ring[$k - 1][1])) + sin(deg2rad($ring[$k][1])));
                }
                $sum += ($i === 0 ? 1 : -1) * abs($a * self::R * self::R / 2);
            }
        }

        return max(0, $sum);
    }

    /** @return array{min_lat:float,min_lng:float,max_lat:float,max_lng:float} */
    public static function bounds(array $g): array
    {
        $lat = $lng = [];
        foreach (self::polygons($g) as $rings) {
            foreach ($rings[0] as $p) {
                $lng[] = $p[0];
                $lat[] = $p[1];
            }
        }

        return ['min_lat' => min($lat), 'min_lng' => min($lng), 'max_lat' => max($lat), 'max_lng' => max($lng)];
    }

    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * self::R * asin(min(1, sqrt($a)));
    }

    private static function polygons(array $g): array
    {
        return $g['type'] === 'Polygon' ? [$g['coordinates']] : $g['coordinates'];
    }

    private static function inRing(array $ring, float $lat, float $lng): bool
    {
        $inside = false;
        for ($i = 0, $n = count($ring), $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function selfIntersects(array $ring): bool
    {
        $n = count($ring) - 1;
        if ($n > 600) {
            return false; // pemeriksaan O(n^2) dibatasi; bentuk sangat rinci tetap diterima
        }
        $cross = fn ($a, $b, $c) => ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 2; $j < $n; $j++) {
                if ($i === 0 && $j === $n - 1) {
                    continue;
                }
                [$a, $b, $c, $d] = [$ring[$i], $ring[$i + 1], $ring[$j], $ring[$j + 1]];
                if ($cross($a, $b, $c) * $cross($a, $b, $d) < 0 && $cross($c, $d, $a) * $cross($c, $d, $b) < 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
