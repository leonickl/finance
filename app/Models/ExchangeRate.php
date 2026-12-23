<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $date
 * @property string $base_currency
 * @property string $foreign_currency
 * @property float|null $rate
 */
final class ExchangeRate extends Model
{
    protected $fillable = [
        'date',
        'base_currency',
        'foreign_currency',
        'rate',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'float',
        ];
    }
}
