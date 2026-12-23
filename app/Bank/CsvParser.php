<?php

declare(strict_types=1);

namespace App\Bank;

use App\Types\Currency;
use App\Types\Money;
use App\Types\Number;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

abstract readonly class CsvParser implements Parser
{
    public function __construct(protected int $bankAccountId, protected CsvParserOptions $options) {}

    public function parse(string $data): ParserResult
    {
        $lines = $this->lines($data);

        return new ParserResult(
            balance: $this->findBalance($lines),
            transactions: $this->transactions($lines),
        );
    }

    /**
     * @return Collection<int, string[]>
     */
    public function lines(string $csvContent): Collection
    {
        $csvContent = $this->normalizeEncoding($csvContent);
        $csvContent = str_replace(["\r\n", "\r"], "\n", $csvContent);

        return collect(explode($this->options->lineSeparator, $csvContent))
            ->map(function (string $line): array {
                if ($this->options->trimLine !== '') {
                    $line = mb_trim($line, $this->options->trimLine);
                }

                $cells = str_getcsv($line, $this->options->cellSeparator, '"', '\\');

                return Arr::map($cells, fn (string $cell): string => self::trimQuotes(mb_trim($cell)));
            })
            ->filter(fn (array $cells): bool => ! (count($cells) === 1 && mb_trim($cells[0]) === ''));
    }

    protected function normalizeEncoding(string $data): string
    {
        $encoding = $this->options->encoding;

        if ($encoding === '' || strcasecmp($encoding, 'utf-8') === 0 || strcasecmp($encoding, 'utf8') === 0) {
            return $data;
        }

        $converted = mb_convert_encoding($data, 'UTF-8', $encoding);

        return $converted !== false ? $converted : $data;
    }

    protected static function trimQuotes(string $string): string
    {
        return mb_trim($string, '"');
    }

    /**
     * @param  Collection<int, string[]>  $lines
     */
    public function findBalance(Collection $lines): ?Money
    {
        if ($this->options->balanceLine === null || $this->options->balanceCell === null || $this->options->balanceCurrencyCell === null) {
            return null;
        }

        $line = $lines->get($this->options->balanceLine);

        if ( ! is_array($line)) {
            return null;
        }

        $amount = $line[$this->options->balanceCell] ?? null;
        $currency = $line[$this->options->balanceCurrencyCell] ?? null;

        if ( ! is_string($amount) || ! is_string($currency) || $amount === '' || $currency === '') {
            return null;
        }

        return Money::new(
            Number::floatFromGerman($amount),
            Currency::new($currency),
        );
    }

    /**
     * @param  Collection<int, string[]>  $lines
     * @return Collection<int, BankTransactionDto>
     */
    public function transactions(Collection $lines): Collection
    {
        return $lines
            ->slice($this->options->transactionsStartAtLine)
            ->map(fn (array $transaction) => $this->arrayToTransaction($transaction))
            ->filter()
            ->filter(fn (BankTransactionDto $transaction) => ! $transaction->isAlreadySaved());
    }

    /**
     * @param  string[]  $transaction
     */
    abstract public function arrayToTransaction(array $transaction): ?BankTransactionDto;
}
