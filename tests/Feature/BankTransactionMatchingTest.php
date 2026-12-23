<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankProposal;
use App\Models\BankTransaction;
use App\Models\Transaction;
use App\Types\AccountType;
use App\Types\Currency;
use App\Types\Date\Date;
use App\Types\Money;

function makeAccount(string $name): Account
{
    $account = new Account;
    $account->name = $name;
    $account->archived = false;
    $account->recurring = false;
    $account->type = AccountType::BANK;

    if (in_array('currency', $account->getFillable(), true)) {
        $account->currency = Currency::new('EUR')->code();
    }

    $account->save();

    return $account;
}

function makeBankAccount(Account $account): BankAccount
{
    $bankAccount = new BankAccount;
    $bankAccount->bank = 'Test';
    $bankAccount->account_id = $account->id;
    $bankAccount->currency = Currency::new('EUR')->code();
    $bankAccount->save();

    return $bankAccount;
}

function makeBankTransaction(BankAccount $bankAccount, float $value, string $date): BankTransaction
{
    $bt = new BankTransaction;
    $bt->bank_account_id = $bankAccount->id;
    $bt->date = $date;
    $bt->text = 'Test bank tx';
    $bt->value = $value;
    $bt->currency = Currency::new('EUR')->code();
    $bt->skipped = false;
    $bt->src = 'test';
    $bt->save();

    return $bt;
}

function makeTransaction(Account $debit, Account $credit, float $value, string $date, string $text = 'tx'): Transaction
{
    return Transaction::create(
        debit: $debit,
        credit: $credit,
        value: Money::new($value, Currency::new('EUR')),
        text: $text,
        date: Date::fromDashed($date),
    );
}

it('matches transactions within date tolerance on the same side', function (): void {
    $bank = makeAccount('Bank');
    $other = makeAccount('Other');
    $bankAccount = makeBankAccount($bank);

    $bankTx = makeBankTransaction($bankAccount, -50.0, '2026-04-10');

    $match = makeTransaction($other, $bank, 50.0, '2026-04-08');
    $tooFar = makeTransaction($other, $bank, 50.0, '2026-04-01');
    $wrongSide = makeTransaction($bank, $other, 50.0, '2026-04-10');

    $matches = Transaction::findForBankTransaction($bankTx, 4);

    expect($matches->pluck('id')->all())
        ->toContain($match->id)
        ->not->toContain($tooFar->id)
        ->not->toContain($wrongSide->id);
});

it('respects date tolerance boundary', function (): void {
    $bank = makeAccount('Bank');
    $other = makeAccount('Other');
    $bankAccount = makeBankAccount($bank);

    $bankTx = makeBankTransaction($bankAccount, 25.0, '2026-04-10');

    $inside = makeTransaction($bank, $other, 25.0, '2026-04-14');
    $outside = makeTransaction($bank, $other, 25.0, '2026-04-15');

    $matches = Transaction::findForBankTransaction($bankTx, 4);

    expect($matches->pluck('id')->all())
        ->toContain($inside->id)
        ->not->toContain($outside->id);
});

it('excludes transactions already linked on the same sign side', function (): void {
    $bank = makeAccount('Bank');
    $other = makeAccount('Other');
    $bankAccount = makeBankAccount($bank);

    $existingBankTx = makeBankTransaction($bankAccount, -20.0, '2026-04-10');
    $newBankTx = makeBankTransaction($bankAccount, -20.0, '2026-04-10');

    $transaction = makeTransaction($other, $bank, 20.0, '2026-04-10');
    $existingBankTx->update(['transaction_id' => $transaction->id]);

    $matches = Transaction::findForBankTransaction($newBankTx, 4);

    expect($matches->pluck('id')->all())->not->toContain($transaction->id);
});

it('allows linking opposite-sign bank transactions to the same transaction', function (): void {
    $bankA = makeAccount('Bank A');
    $bankB = makeAccount('Bank B');
    $bankAccountA = makeBankAccount($bankA);
    $bankAccountB = makeBankAccount($bankB);

    $outflow = makeBankTransaction($bankAccountA, -100.0, '2026-04-10');
    $inflow = makeBankTransaction($bankAccountB, 100.0, '2026-04-11');

    $transfer = makeTransaction($bankB, $bankA, 100.0, '2026-04-10');
    $outflow->update(['transaction_id' => $transfer->id]);

    $matches = Transaction::findForBankTransaction($inflow, 4);

    expect($matches->pluck('id')->all())->toContain($transfer->id);
});

it('matches bank proposal by text and sign', function (): void {
    $bank = makeAccount('Bank');
    $other = makeAccount('Other');
    $bankAccount = makeBankAccount($bank);

    $positive = makeBankTransaction($bankAccount, 10.0, '2026-04-10');
    $positive->text = 'Salary payment';
    $positive->save();

    $negative = makeBankTransaction($bankAccount, -10.0, '2026-04-10');
    $negative->text = 'Salary payment';
    $negative->save();

    BankProposal::create([
        'value_is_positive' => true,
        'text_contains' => 'Salary',
        'account_proposal' => $other->id,
        'text_proposal' => 'Salary',
    ]);

    expect(BankProposal::findFor($positive))->not->toBeNull();
    expect(BankProposal::findFor($negative))->toBeNull();
});
