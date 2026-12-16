<?php

namespace Tests\Feature;

use App\Models\ImportFile;
use App\Models\ModelMeasurement;
use App\Models\ModelObject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnertransImportTest extends TestCase
{
    use RefreshDatabase;

    private const CSV = <<<'CSV'
time,type,layer,object,attribute,value
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_1","TSup","363.15"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_1","TRet",""
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_1","Comment","**null**"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_1","ID","NO_1"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_1","X","106435.15"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_1","Y","423585.51"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_2","TSup","353.15"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_2","X","106500"
22-6-2026 00:00:00,TERMIS2Node,"Scenario_WN","NO_2","Y","423600"
22-6-2026 00:00:00,TERMIS2Pipe,"Scenario_WN","PI_1","TSupUps","362.15"
22-6-2026 00:00:00,TERMIS2Pipe,"Scenario_WN","PI_1","Materiaal","Staal"
22-6-2026 00:00:00,TERMIS2Pipe,"Scenario_WN","PI_1","DN_Maat","100"
22-6-2026 00:00:00,TERMIS2Pipe,"Scenario_WN","PI_1","Node_ups_ID","NO_1"
22-6-2026 00:00:00,TERMIS2Pipe,"Scenario_WN","PI_1","Node_dws_ID","NO_2"
22-6-2026 01:00:00,TERMIS2Node,"Scenario_WN","NO_1","TSup","364.15"
22-6-2026 01:00:00,TERMIS2Pipe,"Scenario_WN","PI_1","TSupUps","361.15"

CSV;

    public function test_upload_in_chunks_then_process_puts_network_on_map(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $csv = str_replace("\n", "\r\n", self::CSV);

        $start = $this->actingAs($user)->postJson('/imports', ['filename' => 'export.csv', 'size' => strlen($csv)])
            ->assertOk()
            ->assertJson(['status' => 'uploading', 'bytes_received' => 0]);
        $id = $start->json('id');

        // Upload in twee blokken, plus een blok met de verkeerde offset
        $half = intdiv(strlen($csv), 2);
        $this->call('POST', "/imports/{$id}/chunk?offset=0", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], substr($csv, 0, $half))
            ->assertOk()->assertJson(['bytes_received' => $half]);
        $this->call('POST', "/imports/{$id}/chunk?offset=0", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], 'dubbel')
            ->assertStatus(409)->assertJson(['bytes_received' => $half]);
        $this->call('POST', "/imports/{$id}/chunk?offset={$half}", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], substr($csv, $half))
            ->assertOk()->assertJson(['status' => 'uploaded']);

        $this->postJson("/imports/{$id}/process")
            ->assertOk()
            ->assertJson(['status' => 'done', 'rows_read' => 16, 'rows_imported' => 5]);

        Storage::disk('local')->assertMissing("imports/{$id}.csv");

        $network = $this->getJson('/network')->assertOk();
        $network->assertJsonCount(2, 'points')->assertJsonCount(1, 'pipes');
        $this->assertSame('2026-06-22 01:00:00', $network->json('time'));

        $pipe = $network->json('pipes.0');
        $this->assertSame('PI_1', $pipe['code']);
        $this->assertSame('100', $pipe['dn']);
        $this->assertEqualsWithDelta(88.0, $pipe['temp'], 0.01); // 361.15 K
        $this->assertEqualsWithDelta(51.7988, $pipe['coords'][0][0], 0.001);
        $this->assertEqualsWithDelta(4.6832, $pipe['coords'][0][1], 0.001);

        $this->getJson('/network/objects/'.$pipe['id'])
            ->assertOk()
            ->assertJsonPath('properties.Materiaal', 'Staal')
            ->assertJsonPath('values.TSupUps', 361.15);
    }

    public function test_uploading_the_same_file_again_replaces_the_old_import(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $first = $this->actingAs($user)->postJson('/imports', ['filename' => 'export.csv', 'size' => 10])->json('id');
        $second = $this->postJson('/imports', ['filename' => 'export.csv', 'size' => 10])->json('id');

        $this->assertNull(ImportFile::find($first));
        $this->assertNotNull(ImportFile::find($second));
    }

    public function test_object_cut_off_at_end_of_file_is_completed_by_next_import(): void
    {
        Storage::fake('local');
        $importer = app(\App\Services\EnertransImporter::class);

        $files = [
            // Bestand houdt op midden in de leiding (zonder Node_ups/dws)
            'a.csv' => "22-6-2026 00:00:00,TERMIS2Pipe,\"Scenario_WN\",\"PI_9\",\"Materiaal\",\"Staal\"\n",
            // Volgend bestand bevat de rest
            'b.csv' => "22-6-2026 00:00:00,TERMIS2Pipe,\"Scenario_WN\",\"PI_9\",\"Node_ups_ID\",\"NO_1\"\n"
                ."22-6-2026 00:00:00,TERMIS2Pipe,\"Scenario_WN\",\"PI_9\",\"Node_dws_ID\",\"NO_2\"\n",
        ];

        foreach ($files as $name => $content) {
            Storage::disk('local')->put("imports/{$name}", $content);
            $import = ImportFile::create(['filename' => $name, 'path' => "imports/{$name}", 'status' => 'uploaded', 'size' => strlen($content)]);
            $this->assertTrue($importer->processChunk($import));
        }

        $pipe = \App\Models\ModelObject::where('object_code', 'PI_9')->sole();
        $this->assertSame('NO_1', $pipe->node_ups);
        $this->assertSame('NO_2', $pipe->node_dws);
        $this->assertSame('Staal', $pipe->properties['Materiaal']);
    }

    public function test_guests_cannot_upload(): void
    {
        $this->postJson('/imports', ['filename' => 'export.csv', 'size' => 10])->assertUnauthorized();
        $this->getJson('/network')->assertUnauthorized();
    }

    public function test_reset_removes_imported_network_data(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $import = ImportFile::create([
            'filename' => 'export.csv',
            'path' => 'imports/export.csv',
            'status' => 'done',
            'size' => 10,
        ]);
        Storage::disk('local')->put($import->path, 'csv-data');

        $object = ModelObject::create([
            'object_code' => 'PI_1',
            'type' => 'TERMIS2Pipe',
        ]);
        ModelMeasurement::create([
            'import_file_id' => $import->id,
            'model_object_id' => $object->id,
            'time' => '2026-06-22 00:00:00',
            'attribute' => 'TSupUps',
            'value' => 362.15,
        ]);

        $this->actingAs($user)
            ->post('/imports/reset')
            ->assertRedirect()
            ->assertSessionHas('success', 'Alle geïmporteerde leidingdata is gewist.');

        $this->assertDatabaseCount('import_files', 0);
        $this->assertDatabaseCount('model_objects', 0);
        $this->assertDatabaseCount('model_measurements', 0);
        Storage::disk('local')->assertMissing($import->path);
    }
}
