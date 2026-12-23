<?php

declare(strict_types=1);

use App\Types\Currency;
use App\Types\Money;

it('creates money from float value', function (): void {
    $money = Money::new(12.34, Currency::new('EUR'));

    expect($money->float())->toBe(12.34);
    expect($money->currency()->code())->toBe('EUR');
});

it('adds and subtracts money in same currency', function (): void {
    $a = Money::new(10.00, Currency::new('EUR'));
    $b = Money::new(2.50, Currency::new('EUR'));

    expect($a->plus($b)->float())->toBe(12.5);
    expect($a->minus($b)->float())->toBe(7.5);
});

it('throws when adding different currencies without conversion', function (): void {
    $eur = Money::new(10, Currency::new('EUR'));
    $usd = Money::new(10, Currency::new('USD'));

    $eur->plus($usd);
})->throws(RuntimeException::class);

it('supports zero, abs, negate and comparisons', function (): void {
    $money = Money::new(-5, Currency::new('EUR'));

    expect($money->isNegative())->toBeTrue();
    expect($money->isPositive())->toBeFalse();
    expect($money->isZero())->toBeFalse();
    expect($money->abs()->float())->toBe(5.0);
    expect($money->negate()->float())->toBe(5.0);
    expect(Money::zero(Currency::new('EUR'))->isZero())->toBeTrue();
});

it('multiplies and converts to string', function (): void {
    $money = Money::new(10, Currency::new('EUR'));

    expect($money->multiply(1.5)->float())->toBe(15.0);
    expect((string) $money)->toContain('EUR');
});
