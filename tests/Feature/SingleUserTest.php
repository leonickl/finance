<?php

declare(strict_types=1);

use App\Models\User;

it('allows creating the first user', function (): void {
    $user = User::factory()->create();

    expect($user->exists)->toBeTrue();
    expect(User::query()->count())->toBe(1);
});

it('rejects creating a second user', function (): void {
    User::factory()->create();

    expect(fn () => User::factory()->create())->toThrow(RuntimeException::class, 'Only a single user is supported.');
    expect(User::query()->count())->toBe(1);
});
