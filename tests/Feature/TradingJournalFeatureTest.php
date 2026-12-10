<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TradingJournalFeatureTest extends TestCase
{
    private $originalDatabaseConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabaseConfig = [
            'database.default' => config('database.default'),
            'database.connections.sqlite.database' => config('database.connections.sqlite.database'),
        ];
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('trading_journals', function ($table) {
            $table->id();
            $table->string('symbol');
            $table->date('entry_date');
            $table->date('exit_date')->nullable();
            $table->decimal('entry_price', 12, 4);
            $table->decimal('exit_price', 12, 4)->nullable();
            $table->decimal('current_price', 12, 4)->nullable();
            $table->decimal('buying_average', 12, 4)->nullable();
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('profit_loss', 14, 2)->nullable();
            $table->decimal('profit_loss_percentage', 8, 4)->nullable();
            $table->unsignedInteger('days_held')->nullable();
            $table->string('entry_image')->nullable();
            $table->string('exit_image')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('trading_journals');
        config($this->originalDatabaseConfig);
        DB::purge('sqlite');
        DB::setDefaultConnection($this->originalDatabaseConfig['database.default']);
        DB::purge($this->originalDatabaseConfig['database.default']);

        parent::tearDown();
    }

    public function test_it_refreshes_each_symbol_once_per_day_and_updates_all_matching_records(): void
    {
        DB::table('trading_journals')->insert([
            ['symbol' => 'RELIANCE', 'entry_date' => '2026-11-26', 'entry_price' => 100, 'current_price' => null],
            ['symbol' => 'RELIANCE', 'entry_date' => '2026-11-27', 'entry_price' => 110, 'current_price' => null],
        ]);

        Http::fake([
            'http://127.0.0.1:8001/api/v1/stocks*' => Http::response([
                'data' => ['current_price' => 125.50],
            ]),
        ]);

        $this->get(route('trading-journals.index'))->assertOk();

        $this->assertSame(
            [125.5, 125.5],
            DB::table('trading_journals')->orderBy('id')->pluck('current_price')->map(static function ($price) {
                return (float) $price;
            })->all()
        );
        Http::assertSentCount(1);

        $this->get(route('trading-journals.index'))->assertOk();
        Http::assertSentCount(1);
    }
}