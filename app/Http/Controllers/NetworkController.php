<?php

namespace App\Http\Controllers;

use App\Models\ModelObject;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Levert het geïmporteerde warmtenet als JSON voor de Leaflet-kaart.
 */
class NetworkController extends Controller
{
    /** Attribuut dat de aanvoertemperatuur geeft, per type (voor de kleur op de kaart). */
    private const SUPPLY_TEMP = [
        'TERMIS2Pipe' => 'TSupUps',
        'TERMIS2Node' => 'TSup',
        'TERMIS2Plant' => 'TUps',
        'TERMIS2Heatexchanger' => 'TUps',
    ];

    public function index(): JsonResponse
    {
        $objects = ModelObject::query()
            ->select('id', 'object_code', 'type', 'lat', 'lng', 'node_ups', 'node_dws', 'properties')
            ->get();

        $latestTime = DB::table('model_measurements')->max('time');
        $temps = $latestTime
            ? DB::table('model_measurements')
                ->where('time', $latestTime)
                ->whereIn('attribute', array_values(self::SUPPLY_TEMP))
                ->pluck('value', 'model_object_id')
            : collect();

        // Puntobjecten met coördinaten, op code opgezocht voor de leidingen.
        // Een gewone Node gaat voor als dezelfde code bij meerdere types voorkomt.
        $byCode = [];
        foreach ($objects->whereNotNull('lat')->sortBy(fn ($o) => $o->type === 'TERMIS2Node' ? 1 : 0) as $o) {
            $byCode[$o->object_code] = [$o->lat, $o->lng];
        }

        $points = [];
        $pipes = [];
        $missing = 0;

        foreach ($objects as $o) {
            $props = $o->properties ?? [];
            // TERMIS slaat temperatuur op in Kelvin; de kaart werkt in °C
            $temp = isset($temps[$o->id]) ? round((float) $temps[$o->id] - 273.15, 1) : null;

            if ($o->type === 'TERMIS2Pipe') {
                $from = $byCode[$o->node_ups] ?? null;
                $to = $byCode[$o->node_dws] ?? null;
                if (! $from || ! $to) {
                    $missing++;
                    continue;
                }
                $pipes[] = [
                    'id' => $o->id,
                    'code' => $o->object_code,
                    'coords' => [$from, $to],
                    'temp' => $temp,
                    'dn' => $props['DN_Maat'] ?? null,
                    'materiaal' => $props['Materiaal'] ?? null,
                    'soort' => $props['TypeLeidin'] ?? null,
                ];
            } elseif ($o->lat !== null) {
                $points[] = [
                    'id' => $o->id,
                    'code' => $o->object_code,
                    'type' => $o->type,
                    'lat' => $o->lat,
                    'lng' => $o->lng,
                    'temp' => $temp,
                ];
            }
        }

        return response()->json([
            'time' => $latestTime,
            'points' => $points,
            'pipes' => $pipes,
            'pipes_without_coordinates' => $missing,
        ]);
    }

    /** Details van één object: vaste eigenschappen + meetwaarden op het laatste tijdstip. */
    public function show(ModelObject $object): JsonResponse
    {
        $latestTime = DB::table('model_measurements')
            ->where('model_object_id', $object->id)
            ->max('time');

        $values = $latestTime
            ? DB::table('model_measurements')
                ->where('model_object_id', $object->id)
                ->where('time', $latestTime)
                ->orderBy('attribute')
                ->pluck('value', 'attribute')
                ->map(fn ($v) => round((float) $v, 3))
            : collect();

        return response()->json([
            'id' => $object->id,
            'code' => $object->object_code,
            'type' => $object->type,
            'properties' => $object->properties ?? [],
            'time' => $latestTime,
            'values' => $values,
        ]);
    }
}
