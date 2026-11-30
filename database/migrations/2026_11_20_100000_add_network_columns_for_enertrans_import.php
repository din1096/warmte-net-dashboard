<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extra kolommen voor de Enertrans/TERMIS-import:
     * - import_files houdt de voortgang van upload en verwerking bij
     * - model_objects krijgt coördinaten (RD + lat/lng), leiding-verbindingen en vaste eigenschappen
     */
    public function up(): void
    {
        Schema::table('import_files', function (Blueprint $table) {
            $table->string('path')->nullable()->after('filename');
            $table->unsignedBigInteger('size')->default(0)->after('status');
            $table->unsignedBigInteger('bytes_received')->default(0)->after('size');
            $table->unsignedBigInteger('bytes_processed')->default(0)->after('bytes_received');
            $table->unsignedInteger('rows_read')->default(0)->after('bytes_processed');
            $table->unsignedInteger('rows_imported')->default(0)->after('rows_read');
            $table->unsignedBigInteger('last_object_id')->nullable()->after('rows_imported');
            $table->text('error')->nullable()->after('last_object_id');
        });

        Schema::table('model_objects', function (Blueprint $table) {
            $table->double('x')->nullable()->after('layer');
            $table->double('y')->nullable()->after('x');
            $table->decimal('lat', 10, 7)->nullable()->after('y');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
            $table->string('node_ups')->nullable()->after('lng');
            $table->string('node_dws')->nullable()->after('node_ups');
            $table->json('properties')->nullable()->after('node_dws');

            $table->index('object_code');
        });

        Schema::table('model_measurements', function (Blueprint $table) {
            $table->index(['model_object_id', 'time']);
        });
    }

    public function down(): void
    {
        Schema::table('model_measurements', function (Blueprint $table) {
            $table->dropIndex(['model_object_id', 'time']);
        });

        Schema::table('model_objects', function (Blueprint $table) {
            $table->dropIndex(['object_code']);
            $table->dropColumn(['x', 'y', 'lat', 'lng', 'node_ups', 'node_dws', 'properties']);
        });

        Schema::table('import_files', function (Blueprint $table) {
            $table->dropColumn(['path', 'size', 'bytes_received', 'bytes_processed', 'rows_read', 'rows_imported', 'last_object_id', 'error']);
        });
    }
};
