<?php

namespace App\Services;

use App\Models\ImportFile;
use App\Support\RijksDriehoek;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Leest een TERMIS/Enertrans "ModelDataExport" CSV in stukjes in.
 *
 * Formaat (elke rij): time,type,layer,object,attribute,value
 *   22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_309","TSup","71.3"
 *
 * - Meetwaarden per uur (temperatuur, druk, debiet, ...) gaan naar model_measurements.
 * - Vaste eigenschappen (X/Y, begin/eind-node van een leiding, materiaal, ...) gaan één keer naar model_objects.
 * - Lege waarden en "**null**" worden overgeslagen.
 *
 * processChunk() verwerkt zoveel regels als binnen het tijdsbudget past en onthoudt
 * de byte-positie, zodat de browser het blijft aanroepen tot het bestand klaar is.
 */
class EnertransImporter
{
    /** Attributen die per uur veranderen en als meetwaarde worden opgeslagen. */
    public const MEASUREMENTS = [
        'TERMIS2Node' => ['TSup', 'TRet', 'PSup', 'PRet', 'DPDiff', 'Q', 'Qvol', 'E', 'Power', 'TemperatureRet'],
        'TERMIS2Pipe' => ['TSupUps', 'TSupDws', 'TRetUps', 'TRetDws', 'PSupUps', 'PSupDws', 'PRetUps', 'PRetDws',
            'QSupUps', 'QRetUps', 'QvolSupUps', 'QvolRetUps', 'VSupUps', 'VRetUps', 'HeatLossSup', 'HeatLossRet'],
        'TERMIS2Plant' => ['E', 'Q', 'Qvol', 'TUps', 'TDws', 'PSup', 'PRet', 'DPDiff', 'EPump', 'TotCost'],
        'TERMIS2Heatexchanger' => ['E', 'Q', 'Qvol', 'TUps', 'TDws', 'PSup', 'PRet', 'DPDiff', 'EPump'],
        'TERMIS2ShutoffValve' => ['ValveOpen'],
    ];

    /** Vaste eigenschappen die bij het object worden bewaard (in properties). */
    public const PROPERTIES = [
        'ID', 'X', 'Y', 'Z', 'Node_ups_ID', 'Node_dws_ID',
        'Materiaal', 'DN_Maat', 'Buitendiam', 'Wanddikte', 'Aanlegdatu', 'TypeLeidin', 'TypeSup',
        'Eigendom', 'Lekdetecti', '_Status', 'Cascadedee', 'AanvRet', 'LengthSup', 'DiameterSup', 'K_Waarde',
        'ConnectionID', 'Location', 'PrimaryNode', 'SecondaryNode', 'ControlNode',
    ];

    private const INSERT_BATCH = 1000;

    /** @var array<string, int> "type|layer|code" => model_objects.id */
    private array $objectIds = [];

    /** @var array<int, true> objecten waarvan de vaste eigenschappen al zijn opgeslagen */
    private array $objectsDone = [];

    /** @var array<int, array<string, string>> nieuw verzamelde eigenschappen per object-id */
    private array $pendingProperties = [];

    /** @var array<string, string> cache "22-6-2026 00:00:00" => "2026-06-22 00:00:00" */
    private array $times = [];

    /**
     * Verwerk een deel van het bestand.
     *
     * @return bool true als het bestand helemaal verwerkt is
     */
    public function processChunk(ImportFile $import, float $maxSeconds = 10.0): bool
    {
        $path = Storage::disk('local')->path($import->path);
        if (! is_file($path)) {
            throw new RuntimeException("Bestand niet gevonden: {$import->path}");
        }

        $start = microtime(true);
        $this->loadObjects($import);

        $handle = fopen($path, 'rb');
        fseek($handle, (int) $import->bytes_processed);

        $offset = (int) $import->bytes_processed;
        $rowsRead = 0;
        $measurements = [];
        $imported = 0;
        $lastObjectId = $import->last_object_id;
        $now = now()->toDateTimeString();

        DB::beginTransaction();
        try {
            while (($line = fgets($handle)) !== false) {
                $offset += strlen($line);
                $line = rtrim($line, "\r\n");

                // Kopregel (alleen in het eerste bestand) en lege regels overslaan
                if ($line === '' || str_starts_with($line, 'time,')) {
                    continue;
                }

                $rowsRead++;
                $row = str_getcsv($line, ',', '"', '');
                if (count($row) !== 6) {
                    continue;
                }

                [$time, $type, $layer, $code, $attribute, $value] = $row;

                if ($value === '' || $value === '**null**') {
                    continue;
                }

                $objectId = $this->objectId($type, $layer, $code, $now);
                $lastObjectId = $objectId;

                if (in_array($attribute, self::MEASUREMENTS[$type] ?? [], true)) {
                    $number = $this->toNumber($value);
                    if ($number !== null) {
                        $measurements[] = [
                            'model_object_id' => $objectId,
                            'import_file_id' => $import->id,
                            'time' => $this->time($time),
                            'attribute' => $attribute,
                            'value' => $number,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        if (count($measurements) >= self::INSERT_BATCH) {
                            DB::table('model_measurements')->insert($measurements);
                            $imported += count($measurements);
                            $measurements = [];
                        }
                    }
                } elseif (! isset($this->objectsDone[$objectId]) && in_array($attribute, self::PROPERTIES, true)) {
                    $this->pendingProperties[$objectId][$attribute] = $value;
                }

                // Tijd op? Stop aan het einde van deze regel; de volgende aanroep gaat hier verder.
                if (($rowsRead % 2000) === 0 && (microtime(true) - $start) >= $maxSeconds) {
                    break;
                }
            }

            $finished = feof($handle) || $offset >= filesize($path);
            fclose($handle);

            if ($measurements) {
                DB::table('model_measurements')->insert($measurements);
                $imported += count($measurements);
            }

            $this->flushProperties($now);

            $import->bytes_processed = $offset;
            $import->rows_read += $rowsRead;
            $import->rows_imported += $imported;
            $import->last_object_id = $lastObjectId;
            $import->status = $finished ? 'done' : 'processing';
            if ($finished) {
                $import->imported_at = now();
            }
            $import->save();

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw $e;
        }

        if ($finished) {
            // Het ruwe CSV-bestand is niet meer nodig; alles staat in de database.
            Storage::disk('local')->delete($import->path);
        }

        return $finished;
    }

    private function loadObjects(ImportFile $import): void
    {
        $this->objectIds = [];
        $this->objectsDone = [];
        $this->pendingProperties = [];

        $columns = ['id', 'type', 'layer', 'object_code', 'properties', 'lat', 'node_ups', 'node_dws'];
        foreach (DB::table('model_objects')->select($columns)->cursor() as $o) {
            $this->objectIds[$o->type.'|'.$o->layer.'|'.$o->object_code] = $o->id;

            // Pas "klaar" als de kaart het object kan tekenen; anders mag een volgende import het aanvullen.
            $complete = $o->type === 'TERMIS2Pipe'
                ? ($o->node_ups !== null && $o->node_dws !== null)
                : $o->lat !== null;
            if ($o->properties !== null && $complete) {
                $this->objectsDone[$o->id] = true;
            }
        }

        // Het object waar de vorige aanroep stopte kan half verwerkt zijn: dat mag nog aangevuld worden.
        if ($import->last_object_id) {
            unset($this->objectsDone[$import->last_object_id]);
        }
    }

    private function objectId(string $type, string $layer, string $code, string $now): int
    {
        $key = $type.'|'.$layer.'|'.$code;

        return $this->objectIds[$key] ??= DB::table('model_objects')->insertGetId([
            'object_code' => $code,
            'type' => $type,
            'layer' => $layer,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** Sla verzamelde vaste eigenschappen op, inclusief coördinaten en leidingverbindingen. */
    private function flushProperties(string $now): void
    {
        if (! $this->pendingProperties) {
            return;
        }

        $existing = DB::table('model_objects')
            ->whereIn('id', array_keys($this->pendingProperties))
            ->whereNotNull('properties')
            ->pluck('properties', 'id');

        foreach ($this->pendingProperties as $id => $props) {
            if (isset($existing[$id])) {
                $props = array_merge(json_decode($existing[$id], true) ?: [], $props);
            }

            $update = [
                'properties' => json_encode($props, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ];
            if (isset($props['Node_ups_ID'])) {
                $update['node_ups'] = $props['Node_ups_ID'];
            }
            if (isset($props['Node_dws_ID'])) {
                $update['node_dws'] = $props['Node_dws_ID'];
            }

            $x = $this->toNumber($props['X'] ?? '');
            $y = $this->toNumber($props['Y'] ?? '');
            if ($x !== null && $y !== null) {
                [$lat, $lng] = RijksDriehoek::toLatLng($x, $y);
                $update += ['x' => $x, 'y' => $y, 'lat' => round($lat, 7), 'lng' => round($lng, 7)];
            }

            DB::table('model_objects')->where('id', $id)->update($update);
            $this->objectsDone[$id] = true;
        }

        $this->pendingProperties = [];
    }

    private function time(string $value): string
    {
        return $this->times[$value] ??= Carbon::createFromFormat('j-n-Y H:i:s', $value)->toDateTimeString();
    }

    private function toNumber(string $value): ?float
    {
        if ($value === 'True') {
            return 1.0;
        }
        if ($value === 'False') {
            return 0.0;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
