<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transactions\Tables;

use App\Models\Account;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

final class TransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->numeric(thousandsSeparator: '')
                    ->sortable(),
                TextColumn::make('debit.name')
                    ->getStateUsing(fn ($record) => $record->debit->shortname)
                    ->searchable()
                    ->url(fn ($record) => route('filament.finance.resources.accounts.view', $record->debit_id))
                    ->openUrlInNewTab(),
                TextColumn::make('credit.name')
                    ->getStateUsing(fn ($record) => $record->credit->shortname)
                    ->searchable()
                    ->url(fn ($record) => route('filament.finance.resources.accounts.view', $record->credit_id))
                    ->openUrlInNewTab(),
                TextColumn::make('value')
                    ->money(fn ($record) => $record->currency->code(), locale: 'de')
                    ->sortable(),
                TextColumn::make('timestamp')
                    ->getStateUsing(fn ($record) => $record->date->dashedDate())
                    ->sortable(),
                TextColumn::make('claim.id')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('text')
                    ->getStateUsing(fn ($record) => mb_strlen($record->text) > 30
                        ? mb_substr($record->text, 0, 29) . '…'
                        : $record->text)
                    ->searchable(),
                TextColumn::make('group_uid')
                    ->searchable(),
                TextColumn::make('person.name')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('currency')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
                RestoreBulkAction::make(),
                BulkAction::make('set-debit')
                    ->schema([
                        Select::make('debit-account')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn ($record) => $record->fullname)
                                ->pluck('fullname', 'id'))
                            ->required(),
                    ])
                    ->action(function (array $data, Collection $transactions): void {
                        $transactions->each->update([
                            'debit_id' => $data['debit-account'],
                        ]);
                    }),
                BulkAction::make('set-credit')
                    ->schema([
                        Select::make('credit-account')
                            ->options(Account::allNotArchived()
                                ->sortBy(fn ($record) => $record->fullname)
                                ->pluck('fullname', 'id'))
                            ->required(),
                    ])
                    ->action(function (array $data, Collection $transactions): void {
                        $transactions->each->update([
                            'credit_id' => $data['credit-account'],
                        ]);
                    }),
            ]);
    }
}
