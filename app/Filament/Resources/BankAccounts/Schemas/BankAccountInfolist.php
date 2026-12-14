<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankAccounts\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

final class BankAccountInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('bank'),
                TextEntry::make('account.name')
                    ->url(fn ($record) => route('filament.finance.resources.accounts.view', $record->account_id)),
                TextEntry::make('balance')
                    ->numeric(),
                TextEntry::make('currency'),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
                TextEntry::make('deleted_at')
                    ->dateTime(),
            ]);
    }
}
