<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\HasBills;
use App\Traits\HasPayments;
use App\Traits\HasNotifications;
use Laravel\Sanctum\HasApiTokens;

class Resident extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\ResidentFactory> */
    use HasApiTokens, HasFactory, HasBills, HasPayments, HasNotifications;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'account_number',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean', // Active (1) or Inactive (0)
    ];

    /**
     * A resident can have multiple meters.
     */
    public function meters(): HasMany
    {
        return $this->hasMany(Meter::class);
    }

    /**
     * Activate the resident.
     */
    public function activate(): void
    {
        $this->update(['status' => true]);
    }

    /**
     * Deactivate the resident.
     */
    public function deactivate(): void
    {
        $this->update(['status' => false]);
    }

    /**
     * Accounts this resident may see: those of their meters, and their own closed account after a handover.
     *
     * @return array<int, int>
     */
    public function accountIds(): array
    {
        return $this->meters()->whereNotNull('account_id')->pluck('account_id')
            ->merge(Account::where('account_number', $this->account_number)->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * App login for an account holder. Null when there is no complete contact to sign in with,
     * or when the phone or email already belongs to someone else.
     */
    public static function forAccount(Account $account): ?self
    {
        $existing = static::where('account_number', $account->account_number)->first();
        if ($existing || !$account->email || !$account->phone) {
            return $existing;
        }

        $matches = static::where('email', $account->email)->orWhere('phone', $account->phone)->get();
        if ($matches->isNotEmpty()) {
            $match = $matches->first();

            return $matches->count() === 1 && $match->email === $account->email && $match->phone === $account->phone
                ? $match
                : null;
        }

        return static::create([
            ...$account->only(['name', 'email', 'phone', 'address', 'account_number']),
            'status' => true,
        ]);
    }

    /**
     * Get account for this resident
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
