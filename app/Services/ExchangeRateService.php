<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ExchangeRate;
use App\Types\Currency;
use App\Types\Date\Date;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class ExchangeRateService
{
    /**
     * Returns rate = base per 1 unit of foreign currency.
     */
    public function rate(Currency $foreign, Date $date, ?Currency $base = null): float
    {
        $base ??= Currency::default();

        if ($foreign->equals($base)) {
            return 1.0;
        }

        $dateString = $date->dashedDate();

        if ($date->carbon()->isFuture()) {
            throw new RuntimeException("Cannot resolve exchange rate for future date {$dateString}.");
        }

        $record = $this->findRecord($dateString, $foreign, $base);

        if ($record === null) {
            $record = $this->fetchAndStore($dateString, $foreign, $base);
        }

        if ($record->rate !== null) {
            return (float) $record->rate;
        }

        return $this->previousRate($dateString, $foreign, $base);
    }

    private function findRecord(string $date, Currency $foreign, Currency $base): ?ExchangeRate
    {
        return ExchangeRate::query()
            ->where('date', $date)
            ->where('foreign_currency', $foreign->code())
            ->where('base_currency', $base->code())
            ->first();
    }

    private function fetchAndStore(string $date, Currency $foreign, Currency $base): ExchangeRate
    {
        $resolved = $this->fetchFromApi($date, $foreign, $base);

        if ($resolved['date'] === $date && $resolved['rate'] !== null) {
            return $this->storeIfMissing($date, $foreign, $base, $resolved['rate']);
        }

        // No quote for the requested date: store a null marker (checked, use previous).
        $this->storeIfMissing($date, $foreign, $base, null);

        // Store the actual quoted rate for the date returned by the API, if any.
        if ($resolved['rate'] !== null && $resolved['date'] !== null && $resolved['date'] !== $date) {
            $this->storeIfMissing($resolved['date'], $foreign, $base, $resolved['rate']);
        }

        $record = $this->findRecord($date, $foreign, $base);

        if ($record === null) {
            throw new RuntimeException("Could not store exchange rate for {$foreign->code()}/{$base->code()} on {$date}.");
        }

        return $record;
    }

    /**
     * @return array{date: string|null, rate: float|null}
     */
    private function fetchFromApi(string $date, Currency $foreign, Currency $base): array
    {
        $response = Http::timeout(10)
            ->acceptJson()
            ->get("https://api.frankfurter.app/{$date}", [
                'from' => $foreign->code(),
                'to' => $base->code(),
            ]);

        if ( ! $response->successful()) {
            throw new RuntimeException(
                "Exchange rate API request failed for {$foreign->code()}/{$base->code()} on {$date}: HTTP {$response->status()}"
            );
        }

        $data = $response->json();
        $rate = $data['rates'][$base->code()] ?? null;
        $responseDate = $data['date'] ?? null;

        return [
            'date' => is_string($responseDate) ? $responseDate : null,
            'rate' => is_numeric($rate) ? (float) $rate : null,
        ];
    }

    private function previousRate(string $date, Currency $foreign, Currency $base): float
    {
        $record = ExchangeRate::query()
            ->where('foreign_currency', $foreign->code())
            ->where('base_currency', $base->code())
            ->where('date', '<', $date)
            ->whereNotNull('rate')
            ->orderByDesc('date')
            ->first();

        if ($record === null) {
            throw new RuntimeException(
                "No exchange rate available for {$foreign->code()}/{$base->code()} on or before {$date}."
            );
        }

        return (float) $record->rate;
    }

    private function storeIfMissing(string $date, Currency $foreign, Currency $base, ?float $rate): ExchangeRate
    {
        $existing = $this->findRecord($date, $foreign, $base);

        if ($existing !== null) {
            return $existing; // immutable
        }

        try {
            return ExchangeRate::query()->create([
                'date' => $date,
                'foreign_currency' => $foreign->code(),
                'base_currency' => $base->code(),
                'rate' => $rate,
            ]);
        } catch (Throwable $e) {
            $existing = $this->findRecord($date, $foreign, $base);

            if ($existing !== null) {
                return $existing;
            }

            throw $e;
        }
    }
}
