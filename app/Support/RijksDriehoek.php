<?php

namespace App\Support;

/**
 * Omrekening van Rijksdriehoek-coördinaten (EPSG:28992, meters)
 * naar WGS84 lat/lng (graden), zoals Leaflet ze nodig heeft.
 *
 * Benaderingsformule van Schreutelkamp & Strang van Hees; nauwkeurig tot ~1 meter binnen Nederland.
 */
class RijksDriehoek
{
    private const X0 = 155000.0;
    private const Y0 = 463000.0;
    private const LAT0 = 52.15517440;
    private const LNG0 = 5.38720621;

    /** [p, q, K] voor de breedtegraad */
    private const K = [
        [0, 1, 3235.65389], [2, 0, -32.58297], [0, 2, -0.24750], [2, 1, -0.84978],
        [0, 3, -0.06550], [2, 2, -0.01709], [1, 0, -0.00738], [4, 0, 0.00530],
        [2, 3, -0.00039], [4, 1, 0.00033], [1, 1, -0.00012],
    ];

    /** [p, q, L] voor de lengtegraad */
    private const L = [
        [1, 0, 5260.52916], [1, 1, 105.94684], [1, 2, 2.45656], [3, 0, -0.81885],
        [1, 3, 0.05594], [3, 1, -0.05607], [0, 1, 0.01199], [3, 2, -0.00256],
        [1, 4, 0.00128], [0, 2, 0.00022], [2, 0, -0.00022], [5, 0, 0.00026],
    ];

    /** @return array{0: float, 1: float} [lat, lng] */
    public static function toLatLng(float $x, float $y): array
    {
        $dx = ($x - self::X0) * 1e-5;
        $dy = ($y - self::Y0) * 1e-5;

        $lat = 0.0;
        foreach (self::K as [$p, $q, $k]) {
            $lat += $k * ($dx ** $p) * ($dy ** $q);
        }

        $lng = 0.0;
        foreach (self::L as [$p, $q, $l]) {
            $lng += $l * ($dx ** $p) * ($dy ** $q);
        }

        return [self::LAT0 + $lat / 3600, self::LNG0 + $lng / 3600];
    }
}
