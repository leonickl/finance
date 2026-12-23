<?php

declare(strict_types=1);

use App\Filament\Resources\BankAccounts\Pages\BankCompareTable;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\User;
use App\Types\AccountType;
use App\Types\Currency;
use Livewire\Livewire;

it('renders the bank compare page', function (): void {
    $user = User::factory()->create();

    $account = new Account;
    $account->name = 'Giro';
    $account->archived = false;
    $account->recurring = false;
    $account->type = AccountType::BANK;
    $account->save();

    $bankAccount = new BankAccount;
    $bankAccount->bank = 'Test Bank';
    $bankAccount->account_id = $account->id;
    $bankAccount->currency = Currency::new('EUR')->code();
    $bankAccount->save();

    $this->actingAs($user);

    Livewire::test(BankCompareTable::class, ['record' => $bankAccount->id])
        ->assertOk();
});
