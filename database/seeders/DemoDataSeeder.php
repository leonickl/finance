<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankProposal;
use App\Models\BankTransaction;
use App\Models\CashImport;
use App\Models\ExchangeRate;
use App\Models\Iban;
use App\Models\Person;
use App\Models\Setting;
use App\Models\Streak;
use App\Models\Transaction;
use App\Models\User;
use App\Types\AccountType;
use App\Types\Currency;
use App\Types\Date\Date;
use App\Types\Date\Month;
use App\Types\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->prune();

        $user = User::factory()->create([
            'name' => 'Demo User',
            'email' => 'demo@example.com',
        ]);

        $eur = Currency::new('EUR');

        // --- Accounts ---
        $equity = $this->account('Opening Balance', AccountType::EQUITY);
        $giro = $this->account('Girokonto', AccountType::BANK);
        $savings = $this->account('Savings Account', AccountType::BANK, interestRate: 2.5);
        $wallet = $this->account('Wallet', AccountType::CASH);
        $broker = $this->account('Broker Depot', AccountType::INVESTMENT);
        $taxRefund = $this->account('Tax Refund', AccountType::FUTURE_INCOME);

        $creditCard = $this->account('Visa Credit Card', AccountType::COMPENSATION);
        $vacationFund = $this->account('Vacation Fund', AccountType::FUTURE_EXPENSES);

        $salary = $this->account('Salary', AccountType::INCOME, recurring: true);
        $freelance = $this->account('Freelance', AccountType::INCOME);
        $interestIncome = $this->account('Interest Income', AccountType::INCOME);

        $rent = $this->account('Rent', AccountType::EXPENSES, recurring: true);
        $groceries = $this->account('Groceries', AccountType::EXPENSES);
        $restaurants = $this->account('Restaurants & Cafes', AccountType::EXPENSES);
        $transport = $this->account('Transport', AccountType::EXPENSES);
        $subscriptions = $this->account('Subscriptions', AccountType::EXPENSES, recurring: true);
        $health = $this->account('Health', AccountType::EXPENSES);
        $travel = $this->account('Travel', AccountType::EXPENSES);

        $oldCash = $this->account('Old Cash Envelope', AccountType::CASH, archived: true);

        // --- Bank accounts ---
        $giroBank = $this->bankAccount($giro, 'Sparkasse', $eur, 3245.18);
        $savingsBank = $this->bankAccount($savings, 'ING', $eur, 8500.00);

        // --- People, IBANs & per-person claim accounts ---
        $anna = $this->person('Anna Müller');
        $ben = $this->person('Ben Schneider');
        $clara = $this->person('Clara Fischer');
        $david = $this->person('David König');

        $this->iban('DE12500105170648489890', $anna);
        $this->iban('DE89370400440532013000', $ben);
        $this->iban('DE75512108001245126199', $clara);
        $this->iban('DE68210501700012345678', $david);

        $claimsAnna = $this->account('Claims – Anna', AccountType::CLAIM);
        $claimsBen = $this->account('Claims – Ben', AccountType::CLAIM);
        $claimsClara = $this->account('Claims – Clara', AccountType::CLAIM);
        $claimsDavid = $this->account('Claims – David', AccountType::CLAIM);

        // --- Opening balances ---
        $this->tx($giro, $equity, 2500.00, $eur, 'Opening balance', '2026-01-01');
        $this->tx($savings, $equity, 8000.00, $eur, 'Opening balance', '2026-01-01');
        $this->tx($wallet, $equity, 120.00, $eur, 'Opening balance', '2026-01-01');
        $this->tx($broker, $equity, 3500.00, $eur, 'Opening balance depot', '2026-01-01');
        $this->tx($equity, $creditCard, 450.00, $eur, 'Opening credit card balance', '2026-01-01');

        // --- Monthly recurring activity (last 4 months) ---
        $months = ['2026-01', '2026-02', '2026-03', '2026-04'];

        foreach ($months as $index => $month) {
            $salaryTx = $this->tx($giro, $salary, 3200.00, $eur, "Salary {$month}", "{$month}-28", person: null);

            $this->tx($rent, $giro, 980.00, $eur, "Rent {$month}", "{$month}-01");
            $this->tx($subscriptions, $giro, 9.99, $eur, 'Spotify Premium', "{$month}-03");
            $this->tx($subscriptions, $giro, 12.99, $eur, 'Netflix', "{$month}-05");
            $this->tx($transport, $giro, 58.00, $eur, 'Deutschlandticket', "{$month}-02");

            $this->tx($groceries, $giro, 64.32, $eur, 'REWE Markt Einkauf', "{$month}-04");
            $this->tx($groceries, $giro, 28.75, $eur, 'NETTO Marken-Discount', "{$month}-11");
            $this->tx($groceries, $giro, 52.10, $eur, 'EDEKA weekly groceries', "{$month}-19");

            $this->tx($restaurants, $giro, 34.50, $eur, 'Lunch at Pasta Bar', "{$month}-07");
            $this->tx($health, $giro, 18.90, $eur, 'Pharmacy', "{$month}-14");

            // cash withdrawal + cash spending
            $this->tx($wallet, $giro, 100.00, $eur, 'ATM cash withdrawal', "{$month}-06");
            $this->tx($groceries, $wallet, 12.40, $eur, 'Bakery & snacks (cash)', "{$month}-08");
            $this->tx($restaurants, $wallet, 8.60, $eur, 'Coffee (cash)', "{$month}-09");

            // savings transfer
            $this->tx($savings, $giro, 300.00, $eur, "Monthly savings transfer {$month}", "{$month}-29");

            // interest on savings
            $this->tx($savings, $interestIncome, 12.50 + $index, $eur, "Savings interest {$month}", "{$month}-30");

            // credit card spending and partial payoff
            $this->tx($travel, $creditCard, 79.00 + ($index * 10), $eur, "Train tickets {$month}", "{$month}-16");
            $this->tx($creditCard, $giro, 100.00, $eur, "Credit card payment {$month}", "{$month}-20");
        }

        // --- Specific feature-rich transactions ---
        // Freelance income
        $freelanceTx = $this->tx($giro, $freelance, 850.00, $eur, 'Freelance website project invoice #2026-04', '2026-04-10');

        // --- Claims (per person, each with own claim account) ---
        // Anna: fully repaid
        $annaClaim = $this->tx($claimsAnna, $giro, 72.00, $eur, 'Concert tickets paid for Anna', '2026-03-12', person: $anna);
        $this->tx($giro, $claimsAnna, 72.00, $eur, 'Anna repaid concert tickets', '2026-03-20', person: $anna, claim: $annaClaim);

        // Ben: open claim
        $benClaim = $this->tx($claimsBen, $giro, 45.00, $eur, 'Shared taxi with Ben', '2026-04-09', person: $ben);

        // Clara: partially repaid
        $claraClaim = $this->tx($claimsClara, $giro, 120.00, $eur, 'Hotel booked for Clara (weekend trip)', '2026-02-14', person: $clara);
        $this->tx($giro, $claimsClara, 60.00, $eur, 'Clara partial repayment (hotel)', '2026-02-28', person: $clara, claim: $claraClaim);

        // David: open claim (restaurant)
        $davidClaim = $this->tx($claimsDavid, $wallet, 38.50, $eur, 'Dinner paid for David (cash)', '2026-04-06', person: $david);

        // Anna: second open claim
        $annaClaim2 = $this->tx($claimsAnna, $creditCard, 29.99, $eur, 'Book ordered for Anna', '2026-04-13', person: $anna);

        // Grouped transactions (shared trip booking)
        $groupUid = 'trip-berlin-2026';
        $this->tx($travel, $creditCard, 189.00, $eur, 'Berlin hotel (booking)', '2026-04-02', groupUid: $groupUid);
        $this->tx($travel, $creditCard, 64.00, $eur, 'Berlin hotel (city tax & breakfast)', '2026-04-02', groupUid: $groupUid);

        // Future expense funding / tax refund expectation
        $this->tx($vacationFund, $giro, 150.00, $eur, 'Set aside for summer vacation', '2026-04-05');
        $this->tx($taxRefund, $equity, 380.00, $eur, 'Expected tax refund', '2026-04-01');

        // A cash import example (cash transaction with import record)
        $cashCoffee = $this->tx($restaurants, $wallet, 4.80, $eur, 'Cappuccino (imported cash)', '2026-04-11');
        CashImport::create([
            'uid' => 'cash-import-2026-04-11-cappuccino',
            'raw' => '2026-04-11;Cappuccino;-4.80 EUR;Wallet',
            'transaction_id' => $cashCoffee->id,
        ]);

        // --- Bank transactions (Girokonto) ---
        // Linked to existing transactions
        $this->bankTx($giroBank, '2026-04-28', 'SALARY ACME GmbH April', 3200.00, $eur, transaction: $this->findTransaction($giro, $salary, 3200.00, '2026-04-28'));
        $this->bankTx($giroBank, '2026-04-01', 'MIETE Wohnung April', -980.00, $eur, transaction: $this->findTransaction($rent, $giro, 980.00, '2026-04-01'));
        $this->bankTx($giroBank, '2026-04-03', 'Spotify AB Premium', -9.99, $eur, transaction: $this->findTransaction($subscriptions, $giro, 9.99, '2026-04-03'));

        // Unlinked but proposal-matchable
        $this->bankTx($giroBank, '2026-04-12', 'REWE Markt 1234 BERLIN', -46.27, $eur);
        $this->bankTx($giroBank, '2026-04-13', 'NETTO MARKEN-DISCOUNT 456', -21.99, $eur);
        $this->bankTx($giroBank, '2026-04-14', 'Deutsche Bahn AG Ticket', -24.90, $eur);
        $this->bankTx($giroBank, '2026-04-15', 'SPOTIFY P12345 Stockholm', -9.99, $eur);
        $this->bankTx($giroBank, '2026-04-16', 'AMAZON PRIME MEMBERSHIP', -8.99, $eur); // no proposal on purpose

        // Unlinked positive (could become income)
        $this->bankTx($giroBank, '2026-04-18', 'Refund from Online Shop', 35.00, $eur);

        // Skipped bank transaction
        $this->bankTx($giroBank, '2026-04-10', 'INTERNAL TRANSFER FEE REVERSAL', 0.01, $eur, skipped: true);

        // Bank transactions for savings
        $this->bankTx($savingsBank, '2026-04-29', 'Transfer from Girokonto', 300.00, $eur, transaction: $this->findTransaction($savings, $giro, 300.00, '2026-04-29'));
        $this->bankTx($savingsBank, '2026-04-30', 'Interest credit', 15.50, $eur, transaction: $this->findTransaction($savings, $interestIncome, 15.50, '2026-04-30'));

        // --- Compare-table demo scenarios (linking/matching) ---
        $paypal = $this->account('PayPal', AccountType::BANK);
        $paypalBank = $this->bankAccount($paypal, 'PayPal', $eur, 0.00);

        // Multiple matches: one bank tx matches two existing transactions
        $coffeeA = $this->tx($restaurants, $giro, 42.00, $eur, 'Coffee Shop Downtown', '2026-04-09');
        $coffeeB = $this->tx($restaurants, $giro, 42.00, $eur, 'Coffee Shop Mall', '2026-04-11');
        $this->bankTx($giroBank, '2026-04-10', 'COFFEE SHOP CARD PAYMENT', -42.00, $eur);

        // Cross-bank transfer: same transaction matchable from both sides
        $transferTx = $this->tx($savings, $giro, 200.00, $eur, 'Transfer Giro to Savings', '2026-04-08');
        $this->bankTx($giroBank, '2026-04-08', 'TRANSFER TO SAVINGS', -200.00, $eur);
        $this->bankTx($savingsBank, '2026-04-09', 'TRANSFER FROM GIRO', 200.00, $eur);

        // Single match on PayPal
        $trainTx = $this->tx($transport, $paypal, 15.50, $eur, 'Train ticket', '2026-04-07');
        $this->bankTx($paypalBank, '2026-04-08', 'DB TRAIN TICKET', -15.50, $eur);

        // No match (create only)
        $this->bankTx($paypalBank, '2026-04-12', 'UNKNOWN SHOP 123', -9.99, $eur);

        // Positive/incoming match on PayPal
        $refundTx = $this->tx($paypal, $groceries, 30.00, $eur, 'Refund groceries', '2026-04-11');
        $this->bankTx($paypalBank, '2026-04-12', 'REFUND GROCERY STORE', 30.00, $eur);

        // --- Foreign currency transactions (mixed-currency demo) ---
        $usd = Currency::new('USD');
        $chf = Currency::new('CHF');

        $this->exchangeRate('2026-03-15', 'USD', 'EUR', 0.92);
        $this->exchangeRate('2026-04-20', 'USD', 'EUR', 0.93);
        $this->exchangeRate('2026-03-10', 'CHF', 'EUR', 1.06);

        $this->tx($giro, $freelance, 1200.00, $usd, 'US freelance invoice #42 (USD)', '2026-03-15');
        $this->tx($travel, $giro, 180.00, $chf, 'Hotel Zurich (CHF)', '2026-03-10');
        $this->tx($giro, $freelance, 500.00, $usd, 'US freelance invoice #43 (USD)', '2026-04-20');

        // --- Bank proposals ---
        $this->proposal(true, 'SALARY', $salary, 'Salary');
        $this->proposal(false, 'REWE', $groceries, 'Groceries (REWE)');
        $this->proposal(false, 'NETTO', $groceries, 'Groceries (NETTO)');
        $this->proposal(false, 'EDEKA', $groceries, 'Groceries (EDEKA)');
        $this->proposal(false, 'Deutsche Bahn', $transport, 'Train ticket');
        $this->proposal(false, 'SPOTIFY', $subscriptions, 'Spotify Premium');
        $this->proposal(false, 'Netflix', $subscriptions, 'Netflix');
        $this->proposal(false, 'MIETE', $rent, 'Rent');

        // --- Streaks (recurring transaction templates) ---
        $this->streak(1, '2026-01', null, 'Rent', 980.00, $eur, $rent, $giro);
        $this->streak(28, '2026-01', null, 'Salary', 3200.00, $eur, $giro, $salary);
        $this->streak(3, '2026-01', null, 'Spotify Premium', 9.99, $eur, $subscriptions, $giro);
        $this->streak(5, '2026-01', null, 'Netflix', 12.99, $eur, $subscriptions, $giro);
        $this->streak(2, '2026-01', null, 'Deutschlandticket', 58.00, $eur, $transport, $giro);
        $this->streak(29, '2026-01', null, 'Monthly savings transfer', 300.00, $eur, $savings, $giro);
        $this->streak(15, '2026-01', '2026-03', 'Gym membership (ended)', 39.90, $eur, $health, $giro);

        // --- Settings ---
        Setting::findByName('demo_seeded_at', now()->toDateTimeString())->set(now()->toDateTimeString());

        // keep a reference to avoid "unused variable" in strict minds; user is useful for login
        $this->command?->info("Demo data seeded. Login: {$user->email} / password");
    }

    private function prune(): void
    {
        Schema::disableForeignKeyConstraints();

        $tables = [
            'cash_imports',
            'bank_transactions',
            'bank_proposals',
            'ibans',
            'transactions',
            'bank_accounts',
            'people',
            'settings',
            'streaks',
            'recurring',
            'accounts',
            'sessions',
            'password_reset_tokens',
            'users',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }

        // Reset sqlite autoincrement counters where present
        if (Schema::hasTable('sqlite_sequence')) {
            DB::table('sqlite_sequence')->delete();
        }

        Schema::enableForeignKeyConstraints();
    }

    private function account(
        string $name,
        AccountType $type,
        bool $archived = false,
        bool $recurring = false,
        ?float $interestRate = null,
    ): Account {
        $account = new Account;
        $account->name = $name;
        $account->type = $type;
        $account->archived = $archived;
        $account->recurring = $recurring;
        $account->interest_rate = $interestRate;
        $account->save();

        return $account;
    }

    private function bankAccount(Account $account, string $bank, Currency $currency, float $balance): BankAccount
    {
        $bankAccount = new BankAccount;
        $bankAccount->bank = $bank;
        $bankAccount->account_id = $account->id;
        $bankAccount->currency = $currency;
        $bankAccount->balance = $balance;
        $bankAccount->save();

        return $bankAccount;
    }

    private function person(string $name): Person
    {
        $person = new Person;
        $person->name = $name;
        $person->save();

        return $person;
    }

    private function iban(string $iban, Person $person): Iban
    {
        $record = new Iban;
        $record->iban = $iban;
        $record->person_id = $person->id;
        $record->save();

        return $record;
    }

    private function tx(
        Account $debit,
        Account $credit,
        float $value,
        Currency $currency,
        string $text,
        string $date,
        ?Person $person = null,
        ?string $groupUid = null,
        ?Transaction $claim = null,
    ): Transaction {
        return Transaction::make(
            debit: $debit,
            credit: $credit,
            value: Money::new($value, $currency),
            text: $text,
            date: Date::of(Carbon::parse($date)),
            groupUid: $groupUid,
            claim: $claim,
            person: $person,
        );
    }

    private function bankTx(
        BankAccount $bankAccount,
        string $date,
        string $text,
        float $value,
        Currency $currency,
        ?Transaction $transaction = null,
        bool $skipped = false,
    ): BankTransaction {
        $bt = new BankTransaction;
        $bt->bank_account_id = $bankAccount->id;
        $bt->date = Carbon::parse($date)->format('Y-m-d');
        $bt->text = $text;
        $bt->value = $value;
        $bt->currency = $currency;
        $bt->transaction_id = $transaction?->id;
        $bt->skipped = $skipped;
        $bt->src = 'demo-seed';
        $bt->iban = null;
        $bt->save();

        return $bt;
    }

    private function proposal(bool $valueIsPositive, string $textContains, Account $account, string $textProposal): BankProposal
    {
        $proposal = new BankProposal;
        $proposal->value_is_positive = $valueIsPositive;
        $proposal->text_contains = $textContains;
        $proposal->account_proposal = $account->id;
        $proposal->text_proposal = $textProposal;
        $proposal->save();

        return $proposal;
    }

    private function exchangeRate(string $date, string $foreign, string $base, float $rate): void
    {
        ExchangeRate::query()->updateOrCreate(
            ['date' => $date, 'foreign_currency' => $foreign, 'base_currency' => $base],
            ['rate' => $rate],
        );
    }

    private function streak(
        int $day,
        string $first,
        ?string $last,
        string $name,
        float $value,
        Currency $currency,
        Account $debit,
        Account $credit,
    ): Streak {
        $streak = new Streak;
        $streak->day = $day;
        $streak->first = Month::fromString($first);
        $streak->last = $last ? Month::fromString($last) : null;
        $streak->name = $name;
        $streak->value = $value;
        $streak->currency = $currency;
        $streak->debit_id = $debit->id;
        $streak->credit_id = $credit->id;
        $streak->save();

        return $streak;
    }

    private function findTransaction(Account $debit, Account $credit, float $value, string $date): ?Transaction
    {
        return Transaction::query()
            ->where('debit_id', $debit->id)
            ->where('credit_id', $credit->id)
            ->where('value', $value)
            ->whereDate('timestamp', Carbon::parse($date)->format('Y-m-d'))
            ->first();
    }
}
