<?php

namespace Tests\Feature;

use App\Http\Controllers\CsvImportController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CsvImportFeatureTest extends \Tests\TestCase
{
    public function test_csv_import_creates_table_from_first_row_headers_and_infers_column_types(): void
    {
        $table = 'csv_auto_test_' . uniqid();

        Schema::dropIfExists($table);

        $file = UploadedFile::fake()->createWithContent(
            'sample.csv',
            "name,age,amount,active,created_at\nAlice,25,100.50,true,2026-01-01\nBob,30,75.25,false,2026-01-02\n"
        );

        $request = new Request();
        $request->setMethod('POST');
        $request->request->add([
            'mode' => 'new',
            'new_table_name' => $table,
        ]);
        $request->files->add([
            'file' => $file,
        ]);

        $controller = new CsvImportController();
        $response = $controller->store($request);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertTrue(Schema::hasTable($table));
        $this->assertEquals(2, DB::table($table)->count());

        $columns = DB::select('SHOW COLUMNS FROM ' . $table);
        $columnTypes = [];
        $columnDefaults = [];

        foreach ($columns as $column) {
            $columnTypes[$column->Field] = $column->Type;
            $columnDefaults[$column->Field] = $column->Default;
        }

        $this->assertStringContainsString('varchar', $columnTypes['name']);
        $this->assertStringContainsString('int', $columnTypes['age']);
        $this->assertStringContainsString('double', $columnTypes['amount']);
        $this->assertStringContainsString('tinyint', $columnTypes['active']);
        $this->assertStringContainsString('date', $columnTypes['created_at']);
        $this->assertTrue(array_key_exists('created_at', $columnTypes));

        Schema::dropIfExists($table);
    }

    public function test_csv_import_sets_created_at_to_today_for_existing_table(): void
    {
        $table = 'csv_existing_test_' . uniqid();
        $today = now()->toDateString();

        Schema::dropIfExists($table);
        Schema::create($table, function ($tableBlueprint) {
            $tableBlueprint->string('name')->nullable();
            $tableBlueprint->dateTime('created_at')->nullable();
        });

        $file = UploadedFile::fake()->createWithContent(
            'sample.csv',
            "name,created_at\nAlice,2000-01-01 00:00:00\n"
        );

        $request = new Request();
        $request->setMethod('POST');
        $request->request->add([
            'mode' => 'existing',
            'selected_table' => $table,
        ]);
        $request->files->add([
            'file' => $file,
        ]);

        $controller = new CsvImportController();
        $response = $controller->store($request);

        $this->assertEquals(302, $response->getStatusCode());
        $record = DB::table($table)->first();
        $this->assertNotNull($record);
        $this->assertSame($today, \Illuminate\Support\Carbon::parse($record->created_at)->toDateString());

        Schema::dropIfExists($table);
    }
}
