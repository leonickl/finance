<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\TransactionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;

    public function sortTable(?string $column = null, ?string $direction = null): void
    {
        if ($column !== null && $column === $this->getTableSortColumn() && $direction === null) {
            $direction = $this->getTableSortDirection() === 'desc' ? 'asc' : 'desc';
        }

        parent::sortTable($column, $direction);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
