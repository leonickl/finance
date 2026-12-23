<?php

declare(strict_types=1);

namespace App;

use Illuminate\Support\Collection;

interface CalDavService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function todos(string $calendarId): Collection;

    public function completeTodo(string $calendarId, string $taskUid): void;
}
