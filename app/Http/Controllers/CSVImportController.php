<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CSVImportController extends Controller
{
    public function import(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:102400'
        ]);

        $file = $request->file('csv_file');
        $filePath = $file->getRealPath();

        if (($handle = fopen($filePath, 'r')) !== false) {

            // Skip the first row because it contains the column names.
            fgetcsv($handle);

            // Create an import record.
            $importFileId = DB::table('import_files')->insertGetId([
                'filename' => $file->getClientOriginalName(),
                'status' => 'processing',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $objects = [];
            $measurements = [];
            $now = now();

            DB::beginTransaction();

            try {

                $lineCount = 0;

                while (($row = fgetcsv($handle)) !== false && $lineCount < 100) {
                    
                    $lineCount++;

                    if (count($row) !== 6) {
                        continue;
                    }

                    $time = Carbon::createFromFormat(
                        'd-m-Y H:i:s',
                        trim($row[0])
                    )->format('Y-m-d H:i:s');

                    $type = trim($row[1]);
                    $layer = trim($row[2]);
                    $objectCode = trim($row[3]);
                    $attribute = trim($row[4]);
                    $value = $row[5] === '' ? null : $row[5];

                    // Create or reuse the network object.
                    $objectId = DB::table('model_objects')
                        ->where('object_code', $objectCode)
                        ->where('type', $type)
                        ->where('layer', $layer)
                        ->value('id');

                    if (!$objectId) {
                        $objectId = DB::table('model_objects')
                            ->insertGetId([
                                'object_code' => $objectCode,
                                'type' => $type,
                                'layer' => $layer,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                    }

                    // Prepare the measurement.
                    $measurements[] = [
                        'model_object_id' => $objectId,
                        'import_file_id' => $importFileId,
                        'time' => $time,
                        'attribute' => $attribute,
                        'value' => $value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    // Insert measurements in batches of 1000.
                    if (count($measurements) >= 1000) {
                        DB::table('model_measurements')
                            ->insert($measurements);

                        $measurements = [];
                    }
                }

                // Insert remaining measurements.
                if (!empty($measurements)) {
                    DB::table('model_measurements')
                        ->insert($measurements);
                }

                // Mark import as completed.
                DB::table('import_files')
                    ->where('id', $importFileId)
                    ->update([
                        'status' => 'completed',
                        'imported_at' => now(),
                        'updated_at' => now(),
                    ]);

                DB::commit();

                fclose($handle);

                return redirect()
                    ->route('dashboard')
                    ->with('success', 'CSV imported successfully!');

            } catch (\Throwable $e) {

                DB::rollBack();

                DB::table('import_files')
                    ->where('id', $importFileId)
                    ->update([
                        'status' => 'failed',
                        'updated_at' => now(),
                    ]);

                fclose($handle);

                report($e);

                return back()->with(
                    'error',
                    'CSV import failed: ' . $e->getMessage()
                );
            }
        }

        return back()->with('error', 'Failed to open the CSV file.');
    }
}
