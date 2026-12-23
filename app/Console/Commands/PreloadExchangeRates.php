<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\ExchangeRateService;
use App\Types\Currency;
use App\Types\Date\Date;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

final class PreloadExchangeRates extends Command
{
    protected $signature = 'exchange-rates:preload
        {--from= : Only preload rates for transactions on/after this date (Y-m-d)}
        {--to= : Only preload rates for transactions on/before this date (Y-m-d)}
        {--dry-run : Show what would be preloaded without calling the API}';

    protected $description = 'Preload missing exchange rates for foreign-currency transactions.';

    public function handle(ExchangeRateService $exchangeRates): int
    {
        $base = Currency::default();
        $from = $this->option('from');
        $to = $this->option('to');

        $query = Transaction::query()
            ->where('currency', '!=', $base->code())
            ->select(['timestamp', 'currency'])
            ->orderBy('timestamp');

        if (is_string($from) && $from !== '') {
            $query->whereDate('timestamp', '>=', $from);
        }

        if (is_string($to) && $to !== '') {
            $query->whereDate('timestamp', '<=', $to);
        }

        $pairs = $query->get()
            ->map(fn (Transaction $transaction): array => [
                'date' => Date::of($transaction->timestamp)->dashedDate(),
                'currency' => $transaction->currency->code(),
            ])
            ->unique(fn (array $pair): string => $pair['date'] . '|' . $pair['currency'])
            ->values();

        if ($pairs->isEmpty()) {
            $this->info('No foreign-currency transactions found.');

            return self::SUCCESS;
        }

        $this->info("Found {$pairs->count()} currency/date pair(s) to check.");

        $loaded = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($pairs as $pair) {
            $currency = Currency::new($pair['currency']);
            $date = Date::of(Carbon::parse($pair['date']));

            if ($date->carbon()->isFuture()) {
                $this->line("Skipping future date {$pair['date']} {$pair['currency']}");
                $skipped++;

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("Would preload {$pair['currency']} on {$pair['date']}");

                continue;
            }

            try {
                $rate = $exchangeRates->rate($currency, $date, $base);
                $this->line("OK {$pair['currency']}/{$base->code()} {$pair['date']} = {$rate}");
                $loaded++;
            } catch (Throwable $e) {
                $this->error("Failed {$pair['currency']} {$pair['date']}: {$e->getMessage()}");
                $failed++;
            }
        }

        if ( ! $this->option('dry-run')) {
            $this->newLine();
            $this->info("Done. Loaded: {$loaded}, skipped: {$skipped}, failed: {$failed}.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
