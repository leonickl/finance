<?php

declare(strict_types=1);

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Transaction;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class AccountTransactionsTable extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = AccountResource::class;

    protected string $view = 'filament.resources.accounts.pages.account-transactions-table';

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Transactions – ' . $this->record->fullname;
    }

    public function table(Table $table): Table
    {
        $query = Transaction::query()
            ->where(fn (Builder $query) => $query
                ->where('debit_id', $this->record->id)
                ->orWhere('credit_id', $this->record->id));

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('id')
                    ->url(fn ($record) => route('filament.finance.resources.transactions.view', $record)),
                TextColumn::make('other_account')
                    ->getStateUsing(fn ($record) => $this->record->id === $record->debit_id
                        ? $record->credit->fullname
                        : $record->debit->fullname)
                    ->url(fn ($record) => route('filament.finance.resources.accounts.view',
                        $this->record->id === $record->debit_id ? $record->credit_id : $record->debit_id)),
                TextColumn::make('value')
                    ->getStateUsing(fn ($record) => $this->record->id === $record->debit_id
                        ? $record->value()
                        : $record->value()->negate())
                    ->numeric()
                    ->sortable(),
                TextColumn::make('timestamp')
                    ->date()
                    ->sortable(),
                TextColumn::make('text')
                    ->getStateUsing(fn ($record) => mb_strlen($record->text) > 40
                        ? mb_substr($record->text, 0, 37) . '…'
                        : $record->text),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label('Year')
                    ->options(fn (): array => Transaction::query()
                        ->where(fn (Builder $query) => $query
                            ->where('debit_id', $this->record->id)
                            ->orWhere('credit_id', $this->record->id))
                        ->get(['timestamp'])
                        ->map(fn (Transaction $transaction): int => $transaction->timestamp->year)
                        ->unique()
                        ->sortDesc()
                        ->mapWithKeys(fn (int $year): array => [$year => (string) $year])
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['value'] ?? null,
                            fn (Builder $query, mixed $year): Builder => $query->whereYear('timestamp', (int) $year),
                        )),
            ])
            ->defaultSort('timestamp', direction: 'desc')
            ->headerActions([
                Action::make('exportCsv')
                    ->label('Export CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function () {
                        $year = $this->tableFilters['year']['value'] ?? null;
                        $name = str($this->record->fullname)->slug();
                        $filename = "transactions-{$name}" . ($year ? "-{$year}" : '') . '.csv';

                        return response()->streamDownload(function (): void {
                            $handle = fopen('php://output', 'w');
                            fwrite($handle, "\xEF\xBB\xBF");
                            fputcsv($handle, ['ID', 'Date', 'Other Account', 'Value', 'Currency', 'Text']);

                            $this->getFilteredTableQuery()
                                ->with(['debit', 'credit'])
                                ->chunk(200, function ($transactions) use ($handle): void {
                                    foreach ($transactions as $transaction) {
                                        $isDebit = $this->record->id === $transaction->debit_id;
                                        $other = $isDebit ? $transaction->credit->fullname : $transaction->debit->fullname;
                                        $value = $isDebit ? $transaction->value() : $transaction->value()->negate();

                                        fputcsv($handle, [
                                            $transaction->id,
                                            $transaction->timestamp->format('Y-m-d'),
                                            $other,
                                            $value->float(),
                                            $value->currency()->code(),
                                            $transaction->text,
                                        ]);
                                    }
                                });

                            fclose($handle);
                        }, $filename, [
                            'Content-Type' => 'text/csv; charset=UTF-8',
                        ]);
                    }),
                Action::make('back')
                    ->url(fn () => route('filament.finance.resources.accounts.index', $this->record)),
            ])
            ->recordClasses(function (Transaction $record): string {
                $isDebit = $this->record->id === $record->debit_id;
                $positive = $this->record->type->isPassive() ? ! $isDebit : $isDebit;

                return $positive
                    ? 'dark:bg-green-700 bg-green-300'
                    : 'dark:bg-red-500 bg-red-400';
            });
    }
}
