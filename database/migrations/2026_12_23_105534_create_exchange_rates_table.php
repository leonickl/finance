<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('base_currency', 3);
            $table->string('foreign_currency', 3);
            $table->decimal('rate', 20, 10)->nullable();
            $table->timestamps();

            $table->unique(['date', 'foreign_currency', 'base_currency']);
            $table->index(['foreign_currency', 'base_currency', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
