<?php

declare(strict_types=1);

namespace App\Filament\Resources\Accounts\Schemas;

use App\Models\Account;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

final class AccountInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('bankAccount.bank')
                    ->label('Bank account')
                    ->url(fn (Account $record) => $record->bankAccount
                        ? route('filament.finance.resources.bank-accounts.view', $record->bankAccount)
                        : null)
                    ->visible(fn (Account $record) => $record->bankAccount !== null),
                IconEntry::make('archived')
                    ->boolean(),
                TextEntry::make('type'),
                IconEntry::make('recurring')
                    ->boolean(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
                TextEntry::make('deleted_at')
                    ->dateTime(),
                TextEntry::make('interest_rate')
                    ->numeric(),
            ]);
    }
}
