<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class TradingJournalController extends Controller
{
    public function index()
    {
        $this->syncCurrentPricesOnceDaily();

        $journals = DB::table('trading_journals')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(15);

        return view('trading-journals.index', compact('journals'));
    }

    protected function syncCurrentPricesOnceDaily(): void
    {
        $cacheKey = 'trading-journals-current-prices:' . now()->toDateString();
        if (Cache::has($cacheKey)) {
            return;
        }

        $symbols = DB::table('trading_journals')
            ->whereNotNull('symbol')
            ->distinct()
            ->pluck('symbol')
            ->map(static function ($symbol) {
                return trim((string) $symbol);
            })
            ->filter()
            ->unique()
            ->values();

        if ($symbols->isEmpty() || !Cache::add($cacheKey, true, now()->addDay()->startOfDay())) {
            return;
        }

        foreach ($symbols as $symbol) {
            try {
                $response = Http::acceptJson()
                    ->timeout(10)
                    ->get('http://127.0.0.1:8001/api/v1/stocks', [
                        'symbol' => $symbol,
                        'exchange' => 'NSE',
                    ]);

                if ($response->status() === 503) {
                    $response = Http::acceptJson()
                        ->timeout(10)
                        ->get('http://127.0.0.1:8001/api/v1/stocks', [
                            'symbol' => $symbol,
                            'exchange' => 'BSE',
                        ]);
                }

                if ($response->failed()) {
                    continue;
                }

                $payload = $response->json();
                $data = is_array($payload) ? ($payload['data'] ?? $payload['result'] ?? $payload) : [];
                $data = is_array($data) && isset($data[0]) && is_array($data[0]) ? $data[0] : $data;
                if (!is_array($data)) {
                    continue;
                }

                $currentPrice = null;
                foreach (['current_price', 'currentPrice', 'price', 'close'] as $key) {
                    if (!array_key_exists($key, $data)) {
                        continue;
                    }

                    $value = $data[$key];
                    if (is_numeric($value)) {
                        $currentPrice = (float) $value;
                    } elseif (is_string($value) && is_numeric(str_replace(',', '', trim($value)))) {
                        $currentPrice = (float) str_replace(',', '', trim($value));
                    }

                    if ($currentPrice !== null) {
                        break;
                    }
                }

                if ($currentPrice !== null) {
                    DB::table('trading_journals')
                        ->where('symbol', $symbol)
                        ->update([
                            'current_price' => $currentPrice,
                            'updated_at' => now(),
                        ]);
                }
            } catch (\Throwable $exception) {
                continue;
            }
        }
    }

    public function searchSymbols(Request $request)
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:32'],
        ]);

        if (!Schema::hasTable('stock_snapshots') || !Schema::hasColumn('stock_snapshots', 'symbol')) {
            return response()->json(['symbols' => []]);
        }

        $term = trim($validated['q']);
        if (mb_strlen($term) < 2) {
            return response()->json(['symbols' => []]);
        }

        $symbols = DB::table('stock_snapshots')
            ->whereNotNull('symbol')
            ->where('symbol', 'like', '%' . $term . '%')
            ->select('symbol')
            ->distinct()
            ->orderBy('symbol')
            ->limit(20)
            ->pluck('symbol');

        return response()->json(['symbols' => $symbols]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'symbol' => ['required', 'string', 'max:32'],
            'entry_date' => ['required', 'date'],
            'exit_date' => ['nullable', 'date', 'after_or_equal:entry_date'],
            'reason_of_entry' => ['nullable', 'string', 'max:10000'],
            'reason_of_exit' => ['nullable', 'string', 'max:10000'],
            'setup' => ['nullable', 'string', 'max:255'],
            'entry_price' => ['required', 'numeric', 'min:0'],
            'exit_price' => ['nullable', 'numeric', 'min:0'],
            'current_price' => ['nullable', 'numeric', 'min:0'],
            'buying_average' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'entry_image' => ['nullable', 'image', 'max:5120'],
            'exit_image' => ['nullable', 'image', 'max:5120'],
        ]);

        foreach (['entry_image', 'exit_image'] as $imageField) {
            if ($request->hasFile($imageField)) {
                $validated[$imageField] = $request->file($imageField)->store('trading-journals', 'public');
            }
        }

        $currentPrice = $validated['current_price'] ?? null;
        $buyingAverage = $validated['buying_average'] ?? null;
        if ($currentPrice !== null && $buyingAverage !== null && (float) $buyingAverage > 0) {
            $profitLossPerShare = (float) $currentPrice - (float) $buyingAverage;
            $validated['profit_loss'] = round($profitLossPerShare * (int) $validated['quantity'], 2);
            $validated['profit_loss_percentage'] = round(($profitLossPerShare / (float) $buyingAverage) * 100, 4);
        } else {
            $validated['profit_loss'] = null;
            $validated['profit_loss_percentage'] = null;
        }

        $validated['days_held'] = !empty($validated['exit_date'])
            ? \Illuminate\Support\Carbon::parse($validated['entry_date'])
                ->diffInDays(\Illuminate\Support\Carbon::parse($validated['exit_date']))
            : null;

        $validated['created_at'] = now();
        $validated['updated_at'] = now();
        DB::table('trading_journals')->insert($validated);

        return redirect()->route('trading-journals.index')->with('success', 'Trade journal entry saved.');
    }

    public function storeInvestmentStock(Request $request)
    {
        $validated = $request->validate([
            'symbol' => ['required', 'string', 'max:32'],
            'current_price' => ['required', 'numeric', 'min:0', 'max:99999999.9999'],
            'ema_name' => ['required', 'string', 'max:10000'],
        ]);

        DB::table('trading_journals')->insert([
            'symbol' => trim($validated['symbol']),
            'entry_date' => now()->toDateString(),
            'entry_price' => $validated['current_price'],
            'reason_of_entry' => $validated['ema_name'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('investment-stock.index')
            ->with('success', $validated['symbol'].' added to the trading journal.');
    }
}
