<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Streak;
use App\Models\Transaction;
use App\Types\AccountType;
use App\Types\Date\Month;

function streakAccount(string $name): Account
{
    return Account::create([
        'name' => $name,
        'type' => AccountType::BANK,
        'opening_date' => '2026-01-01',
        'currency' => 'EUR',
    ]);
}

it('creates missing streak transactions and marks them with streak id', function (): void {
    $debit = streakAccount('Debit');
    $credit = streakAccount('Credit');

    $streak = new Streak([
        'day' => 31,
        'name' => 'Rent',
        'value' => 100,
        'currency' => 'EUR',
        'debit_id' => $debit->id,
        'credit_id' => $credit->id,
    ]);
    $streak->first = Month::make(2026, 2);
    $streak->last = Month::make(2026, 2);
    $streak->save();

    $streak->createMissing();
    $streak->createMissing();

    $transactions = Transaction::query()->where('text', 'Rent')->get();

    expect($transactions)->toHaveCount(1);
    expect($transactions->first()->streak_id)->toBe($streak->id);
    expect($transactions->first()->timestamp->day)->toBe(28);
});
