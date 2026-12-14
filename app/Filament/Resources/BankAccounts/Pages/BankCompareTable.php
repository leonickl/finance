<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankAccounts\Pages;

use App\Filament\Resources\BankAccounts\BankAccountResource;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankProposal;
use App\Models\BankTransaction;
use App\Models\Transaction;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

final class BankCompareTable extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = BankAccountResource::class;

    protected string $view = 'filament.resources.bank-accounts.pages.bank-compare-table';

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Compare – ' . $this->record->label();
    }

    public function table(Table $table): Table
    {
        $query = BankTransaction::query()
            ->where('bank_account_id', $this->record->id)
            ->whereNull('transaction_id')
            ->where('skipped', false);

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('id'),
                TextColumn::make('text')
                    ->getStateUsing(fn ($record) => mb_strlen($record->text) > 30
                        ? mb_substr($record->text, 0, 30) . '...' : $record->text),
                TextColumn::make('date')
                    ->sortable(),
                TextColumn::make('money')
                    ->alignEnd(),
                TextColumn::make('proposal')
                    ->getStateUsing(fn ($record) => BankProposal::findFor($record)?->label()),
            ])
            ->searchable()
            ->actions([
                Action::make('apply')
                    ->action(function (BankTransaction $record): void {
                        $transaction = BankProposal::applyFor($record);

                        Notification::make()
                            ->title("Created Transaction {$transaction->id}")
                            ->success()
                            ->send();
                    })
                    ->visible(fn ($record) => BankProposal::findFor($record) !== null),
                Action::make('make-proposal')
                    ->fillForm(fn (BankTransaction $record) => [
                        'text_contains' => $record->text,
                        'value_is_positive' => $record->value > 0,
                    ])
                    ->schema([
                        TextInput::make('text_contains')
                            ->required(),
                        Toggle::make('value_is_positive')
                            ->onColor('success')
                            ->offColor('danger'),
                        Select::make('account_proposal')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn ($record) => $record->fullname)
                                ->pluck('fullname', 'id'))
                            ->required(),
                        TextInput::make('text_proposal'),
                    ])
                    ->action(function (array $data): void {
                        BankProposal::create($data);

                        Notification::make()
                            ->title('Bank proposal created')
                            ->success()
                            ->send();
                    })
                    ->visible(fn ($record) => BankProposal::findFor($record) === null),
                Action::make('create-transaction')
                    ->fillForm(fn (BankTransaction $record) => [
                        'text' => $record->text,
                    ])
                    ->schema([
                        Select::make('other_account')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn ($record) => $record->fullname)
                                ->pluck('fullname', 'id'))
                            ->required(),
                        TextInput::make('text')
                            ->required(),
                    ])
                    ->action(function (array $data, BankTransaction $bankTransaction): void {
                        $account = $bankTransaction->bankAccount->account;
                        $other_account = Account::find($data['other_account']);

                        if ($bankTransaction->money->isPositive()) {
                            $debit = $account;
                            $credit = $other_account;
                        } else {
                            $debit = $other_account;
                            $credit = $account;
                        }

                        $transaction = Transaction::create(
                            debit: $debit,
                            credit: $credit,
                            value: $bankTransaction->money->abs(),
                            text: $data['text'],
                            date: $bankTransaction->date(),
                        );

                        $bankTransaction->update([
                            'transaction_id' => $transaction->id,
                        ]);

                        Notification::make()
                            ->title('Created a transaction')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                Action::make('apply-all')
                    ->action(function (BankAccount $bankAccount): void {
                        $counter = 0;

                        foreach ($bankAccount->bankTransactions as $bankTransaction) {
                            $counter += BankProposal::applyFor($bankTransaction) ? 1 : 0;
                        }

                        Notification::make()
                            ->title("Applied {$counter} proposals")
                            ->success()
                            ->send();
                    }),
                BulkAction::make('bulk-create-transaction')
                    ->requiresConfirmation()
                    ->schema([
                        Select::make('other_account')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn ($record) => $record->fullname)
                                ->pluck('fullname', 'id'))
                            ->required(),
                        TextInput::make('text'),
                    ])
                    ->action(function (array $data, Collection $bankTransactions): void {
                        foreach ($bankTransactions as $bankTransaction) {
                            $account = $bankTransaction->bankAccount->account;
                            $other_account = Account::find($data['other_account']);

                            if ($bankTransaction->money->isPositive()) {
                                $debit = $account;
                                $credit = $other_account;
                            } else {
                                $debit = $other_account;
                                $credit = $account;
                            }

                            $transaction = Transaction::create(
                                debit: $debit,
                                credit: $credit,
                                value: $bankTransaction->money->abs(),
                                text: $data['text'] ?? '',
                                date: $bankTransaction->date(),
                            );

                            $bankTransaction->update([
                                'transaction_id' => $transaction->id,
                            ]);
                        }

                        $bankTransactionsCount = $bankTransactions->count();

                        Notification::make()
                            ->title("Created a bulk of {$bankTransactionsCount}")
                            ->success()
                            ->send();
                    }),
            ])
            ->striped();
    }
}
