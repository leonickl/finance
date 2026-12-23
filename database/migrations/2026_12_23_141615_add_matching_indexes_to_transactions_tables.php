<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->index('timestamp');
        });

        Schema::table('bank_transactions', function (Blueprint $table): void {
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex(['timestamp']);
        });

        Schema::table('bank_transactions', function (Blueprint $table): void {
            $table->dropIndex(['date']);
        });
    }
};
