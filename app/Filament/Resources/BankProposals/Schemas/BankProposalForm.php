<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankProposals\Schemas;

use App\Models\Account;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

final class BankProposalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Toggle::make('value_is_positive')
                    ->required(),
                TextInput::make('text_contains')
                    ->required(),
                Select::make('account_proposal')
                    ->label('Account proposal')
                    ->options(
                        Account::allNotArchived()
                            ->sortBy(fn (Account $account): string => $account->fullname)
                            ->pluck('fullname', 'id'),
                    )
                    ->searchable()
                    ->required(),
                TextInput::make('text_proposal')
                    ->required(),
            ]);
    }
}
