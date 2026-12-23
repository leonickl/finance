<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\ExchangeRate;
use App\Models\Transaction;
use App\Types\AccountType;
use App\Types\Currency;
use App\Types\Date\Date;
use App\Types\Money;

function balAccount(string $name, AccountType $type = AccountType::BANK): Account
{
    $account = new Account;
    $account->name = $name;
    $account->archived = false;
    $account->recurring = false;
    $account->type = $type;
    $account->save();

    return $account;
}

function balTx(Account $debit, Account $credit, float $value, string $currency, string $date, string $text = 'tx'): Transaction
{
    return Transaction::create(
        debit: $debit,
        credit: $credit,
        value: Money::new($value, Currency::new($currency)),
        text: $text,
        date: Date::fromDashed($date),
    );
}

it('computes account balance from debit and credit transactions', function (): void {
    $bank = balAccount('Bank');
    $income = balAccount('Income', AccountType::INCOME);
    $food = balAccount('Food', AccountType::EXPENSES);

    balTx($bank, $income, 1000, 'EUR', '2026-04-01');
    balTx($food, $bank, 250, 'EUR', '2026-04-02');

    expect($bank->balance()->float())->toBe(750.0);
    expect($food->balance()->float())->toBe(250.0);
    expect($income->balance()->float())->toBe(-1000.0);
});

it('computes mixed-currency balance using fixed transaction-date rates', function (): void {
    ExchangeRate::query()->create([
        'date' => '2026-04-01',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.9,
    ]);
    ExchangeRate::query()->create([
        'date' => '2026-04-02',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.8,
    ]);

    $bank = balAccount('Bank');
    $income = balAccount('Income', AccountType::INCOME);

    balTx($bank, $income, 100, 'USD', '2026-04-01'); // 90 EUR
    balTx($bank, $income, 100, 'USD', '2026-04-02'); // 80 EUR

    expect($bank->balance()->float())->toBe(170.0);
});

it('computes transaction repaid/rest in claim currency', function (): void {
    $bank = balAccount('Bank');
    $claims = balAccount('Claims Anna', AccountType::CLAIM);

    $claim = balTx($claims, $bank, 50, 'EUR', '2026-04-01', 'Paid for Anna');
    balTx($bank, $claims, 20, 'EUR', '2026-04-05', 'Anna repaid');

    // attach repayment via claim_id
    $repayment = Transaction::query()->where('text', 'Anna repaid')->first();
    $repayment->claim_id = $claim->id;
    $repayment->save();

    $claim->refresh();

    expect($claim->repaid->float())->toBe(20.0);
    expect($claim->rest->float())->toBe(30.0);
});
