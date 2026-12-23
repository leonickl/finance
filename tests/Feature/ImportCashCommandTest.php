<?php

declare(strict_types=1);

use App\CalDav;
use Illuminate\Support\Collection;

it('shows dry-run output for pending caldav todos', function (): void {
    $fake = new class extends CalDav
    {
        public function __construct() {}

        public function todos(string $calendarId): Collection
        {
            return collect([
                [
                    'UID' => 'uid-1',
                    'CREATED' => '20260320T120000Z',
                    'DUE' => '',
                    'SUMMARY' => '12,34 € Lunch',
                    'STATUS' => 'NEEDS-ACTION',
                ],
                [
                    'UID' => 'uid-2',
                    'CREATED' => '20260321T120000Z',
                    'DUE' => '',
                    'SUMMARY' => 'done',
                    'STATUS' => 'COMPLETED',
                ],
            ]);
        }
    };

    app()->instance(CalDav::class, $fake);

    $this->artisan('cash:import', ['calendar_id' => 'cal-1', '--dry' => true])
        ->expectsTable(['uid', 'date', 'value', 'currency', 'text'], [[
            'uid' => 'uid-1...',
            'date' => '2026-03-20',
            'value' => '12,34',
            'currency' => '€',
            'text' => 'Lunch',
        ]])
        ->assertSuccessful();
});

it('skips todos without uid during dry-run', function (): void {
    $fake = new class extends CalDav
    {
        public function __construct() {}

        public function todos(string $calendarId): Collection
        {
            return collect([
                [
                    'CREATED' => '20260320T120000Z',
                    'SUMMARY' => '1,00 € Broken',
                    'STATUS' => 'NEEDS-ACTION',
                ],
            ]);
        }
    };

    app()->instance(CalDav::class, $fake);

    $this->artisan('cash:import', ['calendar_id' => 'cal-1', '--dry' => true])
        ->expectsOutputToContain('Skipping todo without UID.')
        ->assertSuccessful();
});
