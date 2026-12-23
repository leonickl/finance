<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankAccounts\Pages;

use App\Filament\Resources\BankAccounts\BankAccountResource;
use App\Filament\Resources\Transactions\TransactionResource;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankProposal;
use App\Models\BankTransaction;
use App\Models\Transaction;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Placeholder;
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
use Illuminate\Support\HtmlString;

final class BankCompareTable extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = BankAccountResource::class;

    protected string $view = 'filament.resources.bank-accounts.pages.bank-compare-table';

    public int | string $dateTolerance = 4;

    /** @var array<int, Collection<int, Transaction>> */
    private array $matchCache = [];

    /** @var array<int, BankProposal|null> */
    private array $proposalCache = [];

    public function updatedDateTolerance(mixed $value): void
    {
        $this->dateTolerance = max(0, (int) $value);
        $this->matchCache = [];
    }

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
                TextColumn::make('text')
                    ->limit(25)
                    ->tooltip(fn (BankTransaction $record): string => $record->text)
                    ->action(
                        Action::make('show_text')
                            ->modalHeading('Bank transaction text')
                            ->modalContent(fn (BankTransaction $record): HtmlString => new HtmlString(
                                '<div class="whitespace-pre-wrap text-sm">' . e($record->text) . '</div>',
                            ))
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Close'),
                    ),
                TextColumn::make('date')
                    ->sortable(),
                TextColumn::make('money')
                    ->alignEnd(),
                TextColumn::make('proposal')
                    ->label('Proposal')
                    ->getStateUsing(fn (BankTransaction $record): string => $this->proposalFor($record)?->label() ?? '---')
                    ->limit(30)
                    ->tooltip(fn (BankTransaction $record): ?string => $this->proposalFor($record)?->label())
                    ->action(
                        Action::make('show_proposal')
                            ->modalHeading('Proposal')
                            ->modalContent(fn (BankTransaction $record): HtmlString => new HtmlString(
                                '<div class="whitespace-pre-wrap text-sm">' . e($this->proposalFor($record)?->label() ?? 'No proposal') . '</div>',
                            ))
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Close'),
                    ),
                TextColumn::make('transaction_match')
                    ->label('Matches')
                    ->getStateUsing(function (BankTransaction $record): ?string {
                        $matches = $this->matchingTransactions($record);

                        if ($matches->isEmpty()) {
                            return null;
                        }

                        return $matches->map(fn (Transaction $transaction): string => sprintf(
                            '#%d %s %s %s',
                            $transaction->id,
                            $transaction->date->dashedDate(),
                            (string) $transaction->value(),
                            $transaction->text,
                        ))->implode("\n");
                    })
                    ->placeholder('None')
                    ->wrap(),
            ])
            ->defaultSort('date', 'desc')
            ->searchable()
            ->recordActions([
                Action::make('apply')
                    ->label('Apply')
                    ->icon('heroicon-m-check')
                    ->color('success')
                    ->action(function (BankTransaction $record): void {
                        $transaction = BankProposal::applyFor($record);

                        Notification::make()
                            ->title("Created Transaction {$transaction->id}")
                            ->success()
                            ->send();
                    })
                    ->visible(fn (BankTransaction $record): bool => $this->proposalFor($record) !== null),
                Action::make('make-proposal')
                    ->label('Propose')
                    ->icon('heroicon-m-light-bulb')
                    ->fillForm(fn (BankTransaction $record): array => [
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
                                ->sortBy(fn (Account $account): string => $account->fullname)
                                ->pluck('fullname', 'id'))
                            ->searchable()
                            ->required(),
                        TextInput::make('text_proposal')
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        BankProposal::create($data);

                        Notification::make()
                            ->title('Bank proposal created')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (BankTransaction $record): bool => $this->proposalFor($record) === null),
                Action::make('link-transaction')
                    ->label('Link')
                    ->icon('heroicon-m-link')
                    ->color('info')
                    ->visible(fn (BankTransaction $record): bool => $this->matchingTransactions($record)->isNotEmpty())
                    ->schema(function (BankTransaction $record): array {
                        $matches = $this->matchingTransactions($record);

                        return [
                            Select::make('transaction_id')
                                ->label('Matching transaction')
                                ->options($this->matchOptions($matches))
                                ->default($matches->first()?->id)
                                ->required()
                                ->searchable(),
                            Placeholder::make('matches')
                                ->label('Open transactions')
                                ->content(new HtmlString($this->matchLinks($matches))),
                        ];
                    })
                    ->action(function (array $data, BankTransaction $record): void {
                        $record->update([
                            'transaction_id' => $data['transaction_id'],
                        ]);

                        Notification::make()
                            ->title('Linked bank transaction to transaction #' . $data['transaction_id'])
                            ->success()
                            ->send();
                    }),
                Action::make('create-transaction')
                    ->label('Transaction')
                    ->icon('heroicon-m-plus')
                    ->fillForm(fn (BankTransaction $record): array => [
                        'text' => $record->text,
                    ])
                    ->schema([
                        Select::make('other_account')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn (Account $account): string => $account->fullname)
                                ->pluck('fullname', 'id'))
                            ->searchable()
                            ->required(),
                        TextInput::make('text')
                            ->required(),
                    ])
                    ->action(function (array $data, BankTransaction $record): void {
                        $account = $record->bankAccount->account;
                        $other_account = Account::find($data['other_account']);

                        if ($record->money->isPositive()) {
                            $debit = $account;
                            $credit = $other_account;
                        } else {
                            $debit = $other_account;
                            $credit = $account;
                        }

                        $transaction = Transaction::make(
                            debit: $debit,
                            credit: $credit,
                            value: $record->money->abs(),
                            text: $data['text'],
                            date: $record->date(),
                        );

                        $record->update([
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
                BulkAction::make('bulk-link-transaction')
                    ->label('Link matched transactions')
                    ->icon('heroicon-m-link')
                    ->color('info')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $bankTransactions): void {
                        $linked = 0;
                        $skipped = 0;

                        foreach ($bankTransactions as $bankTransaction) {
                            $matches = $this->matchingTransactions($bankTransaction);

                            if ($matches->count() !== 1) {
                                $skipped++;

                                continue;
                            }

                            $bankTransaction->update([
                                'transaction_id' => $matches->first()->id,
                            ]);
                            $linked++;
                        }

                        Notification::make()
                            ->title("Linked {$linked} bank transactions" . ($skipped > 0 ? ", skipped {$skipped} (no unique match)" : ''))
                            ->success()
                            ->send();
                    }),
                BulkAction::make('bulk-create-transaction')
                    ->requiresConfirmation()
                    ->schema([
                        Select::make('other_account')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn (Account $account): string => $account->fullname)
                                ->pluck('fullname', 'id'))
                            ->searchable()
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

                            $transaction = Transaction::make(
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

    private function proposalFor(BankTransaction $record): ?BankProposal
    {
        return $this->proposalCache[$record->id] ??= BankProposal::findFor($record);
    }

    /**
     * @return Collection<int, Transaction>
     */
    private function matchingTransactions(BankTransaction $record): Collection
    {
        return $this->matchCache[$record->id] ??= Transaction::findForBankTransaction(
            $record,
            max(0, (int) $this->dateTolerance),
        )->values();
    }

    /**
     * @param  Collection<int, Transaction>  $matches
     * @return array<int, string>
     */
    private function matchOptions(Collection $matches): array
    {
        return $matches->mapWithKeys(fn (Transaction $transaction): array => [
            $transaction->id => sprintf(
                '#%d | %s | %s | %s -> %s | %s',
                $transaction->id,
                $transaction->date->dashedDate(),
                (string) $transaction->value(),
                $transaction->debit->name,
                $transaction->credit->name,
                $transaction->text,
            ),
        ])->all();
    }

    /**
     * @param  Collection<int, Transaction>  $matches
     */
    private function matchLinks(Collection $matches): string
    {
        return $matches->map(function (Transaction $transaction): string {
            $url = TransactionResource::getUrl('view', ['record' => $transaction]);

            return sprintf(
                '<div><a href="%s" target="_blank" class="text-primary-600 underline">#%d %s (%s)</a></div>',
                e($url),
                $transaction->id,
                e($transaction->text),
                e($transaction->date->dashedDate()),
            );
        })->implode('');
    }
}
