<?php

declare(strict_types=1);

namespace App\Models;

use Exception;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property bool $value_is_positive
 * @property string $text_contains
 * @property int $account_proposal
 * @property string $text_proposal
 * @property-read Account $accountProposal
 */
final class BankProposal extends Model
{
    protected $attributes = [
        'text_proposal' => '',
    ];

    protected $fillable = [
        'value_is_positive',
        'text_contains',
        'account_proposal',
        'text_proposal',
    ];

    protected function casts(): array
    {
        return ['value_is_positive' => 'boolean'];
    }

    public static function findFor(BankTransaction $transaction): ?self
    {
        $text = mb_strtolower(str_replace(["\r\n", "\n"], [' ', ' '], $transaction->text));

        return self::query()
            ->where('value_is_positive', $transaction->value > 0)
            ->get()
            ->filter(fn (self $proposal): bool => filled(mb_trim($proposal->text_contains)))
            ->sortByDesc(fn (self $proposal): int => mb_strlen($proposal->text_contains))
            ->first(fn (self $proposal): bool => str_contains(
                $text,
                mb_strtolower(str_replace(["\r\n", "\n"], [' ', ' '], $proposal->text_contains)),
            ));
    }

    public static function applyFor(BankTransaction $record): ?Transaction
    {
        if ($record->transaction_id) {
            return null;
        }

        $proposal = BankProposal::findFor($record);

        if ($proposal === null) {
            return null;
        }

        if ($record->value > 0) {
            $debit = $record->bankAccount->account;
            $credit = $proposal->accountProposal;
        } else {
            $debit = $proposal->accountProposal;
            $credit = $record->bankAccount->account;
        }

        if ($debit === null || $credit === null) {
            throw new Exception('Proposal account not found');
        }

        $transaction = Transaction::make(
            debit: $debit,
            credit: $credit,
            value: $record->money->abs(),
            text: $proposal->text_proposal ?: $record->text,
            date: $record->date(),
        );

        $record->transaction_id = $transaction->id;
        $record->save();

        return $transaction;
    }

    public function label(): string
    {
        $accountName = $this->accountProposal?->fullname ?? '(deleted account)';

        return mb_trim($this->text_proposal . ' ' . $accountName);
    }

    public function accountProposal(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_proposal');
    }

    public function toArray(): array
    {
        $account = $this->accountProposal;

        return [
            'id' => $this->id,
            'value_is_positive' => $this->value_is_positive,
            'text_contains' => $this->text_contains,
            'text_proposal' => $this->text_proposal,
            'accountProposal' => $account ? [
                'id' => $account->id,
                'fullname' => $account->fullname,
            ] : null,
        ];
    }
}
