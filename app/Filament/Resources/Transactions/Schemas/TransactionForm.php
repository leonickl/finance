<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transactions\Schemas;

use App\Models\Account;
use App\Models\Transaction;
use App\Types\Currency;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

final class TransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('debit_id')
                    ->relationship('debit')
                    ->getOptionLabelFromRecordUsing(fn (Account $account) => $account->fullname)
                    ->required(),
                Select::make('credit_id')
                    ->relationship('credit')
                    ->getOptionLabelFromRecordUsing(fn (Account $account) => $account->fullname)
                    ->required()
                    ->reactive(),
                TextInput::make('value')
                    ->required()
                    ->numeric(),
                Select::make('currency')
                    ->options(fn (): array => collect([
                        'EUR', 'USD', 'GBP', 'CHF', 'JPY', 'PLN', 'CZK', 'SEK', 'NOK', 'DKK',
                        'HUF', 'RON', 'BGN', 'HRK', 'ISK', 'CAD', 'AUD', 'NZD', 'CNY', 'TRY',
                        'BRL', 'INR', 'KRW', 'ZAR', 'MXN', 'SGD', 'HKD', 'THB', 'IDR', 'MYR',
                        'PHP', 'ILS',
                    ])->mapWithKeys(fn (string $code): array => [$code => $code])->all())
                    ->formatStateUsing(fn ($state): ?string => $state instanceof Currency ? $state->code() : $state)
                    ->default(Currency::default()->code())
                    ->searchable()
                    ->required(),
                DatePicker::make('timestamp')
                    ->required()
                    ->default(now()),
                TextInput::make('text')
                    ->required(),
                Select::make('claim_id')
                    ->relationship('claim')
                    ->options(function (callable $get) {
                        $selectedCredit = $get('credit_id');

                        if ( ! $selectedCredit) {
                            return [];
                        }

                        return Transaction::where('debit_id', $selectedCredit)
                            ->get()
                            ->filter(fn ($claim) => $claim->rest?->isPositive() ?? false)
                            ->mapWithKeys(fn ($claim) => [
                                $claim->id => "({$claim->id}) {$claim->date} {$claim->text} {$claim->rest} / {$claim->value}",
                            ])
                            ->toArray();
                    })
                    ->visible(fn (callable $get) => Account::find($get('credit_id'))?->type->isClaimType() ?? false)
                    ->columnSpanFull(),
            ]);
    }
}
