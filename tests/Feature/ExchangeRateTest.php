<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\ExchangeRate;
use App\Models\Transaction;
use App\Services\ExchangeRateService;
use App\Types\AccountType;
use App\Types\Currency;
use App\Types\Date\Date;
use App\Types\Money;
use Illuminate\Support\Facades\Http;

function xrAccount(string $name, AccountType $type = AccountType::BANK): Account
{
    $account = new Account;
    $account->name = $name;
    $account->archived = false;
    $account->recurring = false;
    $account->type = $type;
    $account->save();

    return $account;
}

function xrTx(Account $debit, Account $credit, float $value, string $currency, string $date, string $text = 'tx'): Transaction
{
    return Transaction::create(
        debit: $debit,
        credit: $credit,
        value: Money::new($value, Currency::new($currency)),
        text: $text,
        date: Date::fromDashed($date),
    );
}

it('converts foreign currency to base using stored rate', function (): void {
    ExchangeRate::query()->create([
        'date' => '2026-04-10',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.92,
    ]);

    $usd = Money::new(100, Currency::new('USD'));
    $eur = $usd->convert(Currency::new('EUR'), Date::fromDashed('2026-04-10'));

    expect($eur->float())->toBe(92.0);
    expect($eur->currency()->code())->toBe('EUR');
});

it('converts base to foreign currency using stored rate', function (): void {
    ExchangeRate::query()->create([
        'date' => '2026-04-10',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.92,
    ]);

    $eur = Money::new(92, Currency::new('EUR'));
    $usd = $eur->convert(Currency::new('USD'), Date::fromDashed('2026-04-10'));

    expect($usd->float())->toBe(100.0);
    expect($usd->currency()->code())->toBe('USD');
});

it('fetches and stores missing rate from api', function (): void {
    Http::fake([
        'api.frankfurter.app/*' => Http::response([
            'amount' => 1.0,
            'base' => 'USD',
            'date' => '2026-04-10',
            'rates' => ['EUR' => 0.92],
        ], 200),
    ]);

    $rate = app(ExchangeRateService::class)->rate(
        Currency::new('USD'),
        Date::fromDashed('2026-04-10'),
        Currency::new('EUR'),
    );

    expect($rate)->toBe(0.92);
    expect(ExchangeRate::query()->where('date', '2026-04-10')->where('foreign_currency', 'USD')->where('base_currency', 'EUR')->count())->toBe(1);
});

it('stores null marker when api has no quote for date and uses previous rate', function (): void {
    Http::fake([
        'api.frankfurter.app/2026-04-12*' => Http::response([
            'amount' => 1.0,
            'base' => 'USD',
            'date' => '2026-04-10',
            'rates' => ['EUR' => 0.92],
        ], 200),
    ]);

    $rate = app(ExchangeRateService::class)->rate(
        Currency::new('USD'),
        Date::fromDashed('2026-04-12'),
        Currency::new('EUR'),
    );

    expect($rate)->toBe(0.92);

    $marker = ExchangeRate::query()->where('date', '2026-04-12')->where('foreign_currency', 'USD')->where('base_currency', 'EUR')->first();
    expect($marker)->not->toBeNull();
    expect($marker->rate)->toBeNull();

    $actual = ExchangeRate::query()->where('date', '2026-04-10')->where('foreign_currency', 'USD')->where('base_currency', 'EUR')->first();
    expect($actual)->not->toBeNull();
    expect((float) $actual->rate)->toBe(0.92);
});

it('does not overwrite an existing rate row', function (): void {
    ExchangeRate::query()->create([
        'date' => '2026-04-10',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.92,
    ]);

    Http::fake();

    $rate = app(ExchangeRateService::class)->rate(
        Currency::new('USD'),
        Date::fromDashed('2026-04-10'),
        Currency::new('EUR'),
    );

    expect($rate)->toBe(0.92);
    Http::assertNothingSent();
});

it('sums mixed-currency transactions by converting at transaction date', function (): void {
    ExchangeRate::query()->create([
        'date' => '2026-04-10',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.92,
    ]);

    $bank = xrAccount('Bank');
    $income = xrAccount('Income', AccountType::INCOME);

    xrTx($bank, $income, 100, 'USD', '2026-04-10', 'USD income');
    xrTx($bank, $income, 50, 'EUR', '2026-04-10', 'EUR income');

    $balance = $bank->balance();

    expect($balance->float())->toBe(142.0);
    expect($balance->currency()->code())->toBe('EUR');
});

it('keeps an archived zero-balance account at zero with immutable rates', function (): void {
    ExchangeRate::query()->create([
        'date' => '2026-04-10',
        'base_currency' => 'EUR',
        'foreign_currency' => 'USD',
        'rate' => 0.92,
    ]);

    $bank = xrAccount('Bank');
    $income = xrAccount('Income', AccountType::INCOME);
    $expense = xrAccount('Food', AccountType::EXPENSES);

    xrTx($bank, $income, 100, 'USD', '2026-04-10', 'USD in');
    xrTx($expense, $bank, 100, 'USD', '2026-04-10', 'USD out');

    $bank->archived = true;
    $bank->save();

    expect($bank->fresh()->balance()->isZero())->toBeTrue();
    expect($bank->fresh()->balance()->float())->toBe(0.0);
});
