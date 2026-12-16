<?php

namespace App\Http\Controllers;

use App\Models\ImportFile;
use App\Services\EnertransImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Upload in stukjes + verwerking in stukjes.
 *
 * De CSV-bestanden zijn ~50 MB per stuk, groter dan de PHP-limiet (post_max_size).
 * Daarom stuurt de browser elk bestand in blokken van 4 MB (chunk) en laat het daarna
 * telkens ~10 seconden verwerken (process) tot het klaar is.
 */
class ImportController extends Controller
{
    public function index()
    {
        $imports = ImportFile::latest()->take(30)->get();

        return view('Upload', compact('imports'));
    }

    /** Verwijdert alle geïmporteerde leiding- en netwerkdata. */
    public function reset(Request $request)
    {
        $paths = ImportFile::query()
            ->whereNotNull('path')
            ->pluck('path');

        DB::transaction(function () {
            \App\Models\ModelMeasurement::query()->delete();
            \App\Models\ModelObject::query()->delete();
            ImportFile::query()->delete();
        });

        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }

        return back()->with('success', 'Alle geïmporteerde leidingdata is gewist.');
    }

    /** Stap 1: nieuw importbestand aanmaken. */
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255', 'regex:/\.csv$/i'],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        // Hetzelfde bestand opnieuw uploaden? Dan de oude import (en zijn meetwaarden) vervangen.
        ImportFile::where('filename', $data['filename'])->get()->each(function (ImportFile $old) {
            if ($old->path) {
                Storage::disk('local')->delete($old->path);
            }
            $old->delete();
        });

        $import = ImportFile::create([
            'filename' => $data['filename'],
            'status' => 'uploading',
            'size' => $data['size'],
        ]);
        $import->update(['path' => "imports/{$import->id}.csv"]);
        Storage::disk('local')->put($import->path, '');

        return response()->json($import->progress());
    }

    /** Stap 2: een blok van het bestand toevoegen (ruwe body, ?offset=...). */
    public function chunk(Request $request, ImportFile $import): JsonResponse
    {
        abort_unless($import->status === 'uploading', 409, 'Dit bestand wordt niet meer geüpload.');

        $offset = (int) $request->query('offset', -1);
        if ($offset !== (int) $import->bytes_received) {
            // Blok in de verkeerde volgorde: vertel de browser waar hij verder moet.
            return response()->json($import->progress(), 409);
        }

        $body = $request->getContent();
        file_put_contents(Storage::disk('local')->path($import->path), $body, FILE_APPEND | LOCK_EX);

        $import->bytes_received += strlen($body);
        if ($import->bytes_received >= $import->size) {
            $import->status = 'uploaded';
        }
        $import->save();

        return response()->json($import->progress());
    }

    /** Stap 3: een deel van het bestand verwerken. Wordt herhaald tot status 'done'. */
    public function process(ImportFile $import, EnertransImporter $importer): JsonResponse
    {
        if ($import->status === 'done') {
            return response()->json($import->progress());
        }

        abort_unless(in_array($import->status, ['uploaded', 'processing'], true), 409, 'Bestand is nog niet volledig geüpload.');

        @set_time_limit(120);

        try {
            $importer->processChunk($import, 10.0);
        } catch (\Throwable $e) {
            report($e);
            $import->refresh()->update(['status' => 'failed', 'error' => $e->getMessage()]);
        }

        return response()->json($import->refresh()->progress());
    }
}
