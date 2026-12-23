<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankProposal;
use App\Models\BankTransaction;
use App\Types\AccountType;
use App\Types\Currency;

function bpAccount(string $name, AccountType $type = AccountType::BANK): Account
{
    $account = new Account;
    $account->name = $name;
    $account->archived = false;
    $account->recurring = false;
    $account->type = $type;
    $account->save();

    return $account;
}

function bpBankAccount(Account $account): BankAccount
{
    $bankAccount = new BankAccount;
    $bankAccount->bank = 'Test';
    $bankAccount->account_id = $account->id;
    $bankAccount->currency = Currency::new('EUR')->code();
    $bankAccount->save();

    return $bankAccount;
}

function bpBankTx(BankAccount $bankAccount, float $value, string $text, string $date = '2026-04-10'): BankTransaction
{
    $bt = new BankTransaction;
    $bt->bank_account_id = $bankAccount->id;
    $bt->date = $date;
    $bt->text = $text;
    $bt->value = $value;
    $bt->currency = Currency::new('EUR')->code();
    $bt->skipped = false;
    $bt->src = 'test';
    $bt->save();

    return $bt;
}

it('finds proposal by case-insensitive text and matching sign', function (): void {
    $expense = bpAccount('Groceries', AccountType::EXPENSES);
    BankProposal::create([
        'value_is_positive' => false,
        'text_contains' => 'rewe',
        'account_proposal' => $expense->id,
        'text_proposal' => 'Groceries',
    ]);

    $bank = bpAccount('Bank');
    $ba = bpBankAccount($bank);

    $match = bpBankTx($ba, -20.0, 'REWE MARKT 123');
    $wrongSign = bpBankTx($ba, 20.0, 'REWE MARKT 123');
    $noMatch = bpBankTx($ba, -20.0, 'LIDL');

    expect(BankProposal::findFor($match)?->text_proposal)->toBe('Groceries');
    expect(BankProposal::findFor($wrongSign))->toBeNull();
    expect(BankProposal::findFor($noMatch))->toBeNull();
});

it('applies a proposal and links the bank transaction', function (): void {
    $bank = bpAccount('Bank');
    $expense = bpAccount('Groceries', AccountType::EXPENSES);
    $ba = bpBankAccount($bank);

    BankProposal::create([
        'value_is_positive' => false,
        'text_contains' => 'REWE',
        'account_proposal' => $expense->id,
        'text_proposal' => 'Weekly groceries',
    ]);

    $bankTx = bpBankTx($ba, -42.50, 'REWE MARKT BERLIN');

    $transaction = BankProposal::applyFor($bankTx);

    expect($transaction)->not->toBeNull();
    expect($transaction->text)->toBe('Weekly groceries');
    expect($transaction->value)->toBe(42.50);
    expect($transaction->debit_id)->toBe($expense->id);
    expect($transaction->credit_id)->toBe($bank->id);
    expect($bankTx->fresh()->transaction_id)->toBe($transaction->id);
});

it('does not apply when no proposal matches', function (): void {
    $bank = bpAccount('Bank');
    $ba = bpBankAccount($bank);
    $bankTx = bpBankTx($ba, -10.0, 'UNKNOWN');

    expect(BankProposal::applyFor($bankTx))->toBeNull();
    expect($bankTx->fresh()->transaction_id)->toBeNull();
});
