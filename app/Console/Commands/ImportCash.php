<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\CalDav;
use App\Models\Account;
use App\Models\CashImport;
use App\Models\Transaction;
use App\Types\Currency;
use App\Types\Date\Date;
use App\Types\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\search;
use function Laravel\Prompts\suggest;
use function Laravel\Prompts\text;

final class ImportCash extends Command
{
    protected $signature = 'cash:import {calendar_id} {--dry} {--cash-account-id=}';

    protected $description = 'Import cash transactions from a caldav calendar.';

    public function handle(): int
    {
        $todos = $this->todos();

        if ($this->option('dry')) {
            $this->table(['uid', 'date', 'value', 'currency', 'text'], $todos->map(fn (object $todo): array => [
                'uid' => mb_substr($todo->uid, 0, 10) . '...',
                'date' => $todo->date,
                'value' => $todo->value,
                'currency' => $todo->currency,
                'text' => $todo->text,
            ])->all());

            return self::SUCCESS;
        }

        $accounts = Account::allNotArchived();
        $cashAccount = $this->resolveCashAccount($accounts);

        if ( ! $cashAccount instanceof Account) {
            $this->error('Cash account not found.');

            return self::FAILURE;
        }

        $currencies = Transaction::pluck('currency')
            ->unique()
            ->map(fn (Currency $currency): string => $currency->code())
            ->values();

        $this->newLine(2);

        foreach ($todos as $todo) {
            if (CashImport::query()->where('uid', $todo->uid)->exists()) {
                $this->line("Skipped existing ({$todo->uid})");
                $this->newLine();

                continue;
            }

            $this->info($todo->raw);

            if ( ! confirm('Proceed with this record?')) {
                continue;
            }

            $value = text(
                label: 'Value',
                default: $todo->value,
                required: true,
                validate: fn (string $value): ?string => preg_match('/^-?\d+([.,]\d{1,2})?$/', $value)
                    ? null
                    : 'Please enter a valid number with up to 2 decimal places.'
            );

            $value = (float) number_format(
                (float) str_replace(',', '.', $value),
                2,
                '.',
                ''
            );

            $currency = suggest(
                label: 'Currency',
                options: $currencies,
                default: mb_strtoupper(str_replace('€', 'EUR', $todo->currency)),
                validate: fn (string $value): ?string => mb_strlen($value) === 3
                    ? null
                    : 'Please enter a valid currency code.',
            );

            $text = text('Text', default: $todo->text, required: true);

            $debit = $this->resolveAccount($accounts, $cashAccount, 'Debit Account');
            $credit = $this->resolveAccount($accounts, $cashAccount, 'Credit Account');

            $transaction = Transaction::make(
                debit: $debit,
                credit: $credit,
                value: Money::new($value, Currency::new($currency)),
                text: $text,
                date: Date::fromDashed($todo->date),
            );

            $cashImport = CashImport::create([
                'uid' => $todo->uid,
                'raw' => $todo->raw,
                'transaction_id' => $transaction->id,
            ]);

            $this->line("Created transaction {$transaction->id} and noted imported record {$cashImport->id}.");

            try {
                CalDav::make()->completeTodo($this->argument('calendar_id'), $todo->uid);
            } catch (Throwable $e) {
                $this->warn('Error completing todo: ' . $e->getMessage());
            }

            $this->newLine();
        }

        return self::SUCCESS;
    }

    private function resolveCashAccount(Collection $accounts): ?Account
    {
        $cashAccountId = $this->option('cash-account-id');

        if ($cashAccountId === null) {
            $cashAccountId = search(
                label: 'Target Account',
                options: fn (string $value): array => $this->accountOptions($accounts, $value),
            );
        }

        return Account::find((int) $cashAccountId);
    }

    private function resolveAccount(Collection $accounts, Account $cashAccount, string $label): Account
    {
        $id = search(
            label: $label,
            options: function (string $value) use ($accounts, $cashAccount): array {
                if (mb_strlen($value) > 0) {
                    return $this->accountOptions($accounts, $value);
                }

                return [$cashAccount->id => $cashAccount->fullname];
            },
        );

        $account = $accounts->firstWhere('id', (int) $id) ?? Account::find((int) $id);

        if ( ! $account instanceof Account) {
            throw new \RuntimeException("Selected account {$id} was not found.");
        }

        return $account;
    }

    /**
     * @return array<int|string, string>
     */
    private function accountOptions(Collection $accounts, string $value): array
    {
        $filtered = mb_strlen($value) > 0
            ? $accounts->filter(fn (Account $account): bool => str_contains(mb_strtolower($account->fullname), mb_strtolower($value)))
            : $accounts;

        return $filtered->pluck('fullname', 'id')->toArray();
    }

    private function todos(): Collection
    {
        $uids = CashImport::query()->pluck('uid');

        return CalDav::make()
            ->todos($this->argument('calendar_id'))
            ->filter(fn (array $todo): bool => ($todo['STATUS'] ?? null) !== 'COMPLETED'
                && ! in_array($todo['UID'] ?? null, $uids->toArray(), true))
            ->map(function (array $todo): ?object {
                $uid = $todo['UID'] ?? null;

                if ( ! is_string($uid) || $uid === '') {
                    $this->warn('Skipping todo without UID.');

                    return null;
                }

                $created = (string) ($todo['CREATED'] ?? '');
                $due = (string) ($todo['DUE'] ?? '');
                $date = $due !== '' ? $due : mb_substr($created, 0, 8);
                $date = mb_substr($date, 0, 4) . '-' . mb_substr($date, 4, 2) . '-' . mb_substr($date, 6, 2);

                $summary = (string) ($todo['SUMMARY'] ?? '');

                $value = '';
                $currency = '';
                $text = '';

                foreach (mb_str_split($summary) as $char) {
                    if ($text === '' && $char === '\\') {
                        continue;
                    }

                    if ($text === '' && str_contains('+-1234567890,.\\', $char)) {
                        $value .= $char;

                        continue;
                    }

                    if ($text === '' && $char === ' ') {
                        continue;
                    }

                    $text .= $char;

                    if (in_array(mb_strtolower($text), ['€', 'eur'], true)) {
                        $currency = $text;
                        $text = '';
                    }
                }

                $raw = "{$date} - {$summary}";

                return (object) compact('uid', 'date', 'value', 'currency', 'text', 'summary', 'raw');
            })
            ->filter()
            ->values();
    }
}
