# Finance

Personal finance tracker built with Laravel and Filament.

It supports accounts/transactions, bank account imports, bank-transaction matching, proposals for recurring categorization, cash imports, streaks, and a small MCP server for finance tooling.

## Stack

- PHP 8.2+ / Laravel 12
- Filament 4
- Livewire / Volt / Flux
- Pest for tests
- SQLite by default (see `.env.example`)

## Local setup

```bash
cp .env.example .env
composer install
npm install
php artisan key:generate
touch database/database.sqlite
php artisan migrate
```

Run the app:

```bash
composer dev
```

Or with Docker/Sail:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```

## Demo data

To seed a demo dataset (this resets the relevant tables):

```bash
php artisan db:seed --class=DemoDataSeeder
```

Demo login: `demo@example.com` / `password`.

## Development

```bash
php artisan test --compact
vendor/bin/pint --dirty
```
