<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\SharedMailbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EmailInboxService
{
    private ?array $sharedAddressCache = null;

    /**
     * @return Collection<int, SharedMailbox>
     */
    public function accessibleMailboxes(User $user): Collection
    {
        return SharedMailbox::forUser($user)->orderBy('email')->get();
    }

    public function canAccess(User $user, EmailLog $emailLog): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        $from = strtolower((string) $emailLog->from_email);
        $recipient = strtolower((string) $emailLog->recipient_email);
        if ($this->isSharedAddress($from) || $this->isSharedAddress($recipient)) {
            $accessible = $this->accessibleMailboxes($user)->pluck('email')->all();

            return in_array($from, $accessible, true) || in_array($recipient, $accessible, true);
        }

        return $emailLog->sender_user_id === $user->id
            || ($user->company_email !== null && in_array(
                strtolower($user->company_email),
                [$from, $recipient],
                true,
            ));
    }

    public function isReadBy(User $user, EmailLog $emailLog): bool
    {
        if (!$emailLog->isInbound() || $emailLog->read_at) {
            return true;
        }

        if (!$this->isShared($emailLog)) {
            return false;
        }

        if ($emailLog->relationLoaded('readReceipts')) {
            return $emailLog->readReceipts->contains('user_id', $user->id);
        }

        return $emailLog->readReceipts()->where('user_id', $user->id)->exists();
    }

    public function markRead(User $user, EmailLog $emailLog): void
    {
        if (!$emailLog->isInbound() || $this->isReadBy($user, $emailLog)) {
            return;
        }

        if ($this->isShared($emailLog)) {
            $emailLog->readReceipts()->firstOrCreate(
                ['user_id' => $user->id],
                ['read_at' => now()],
            );

            return;
        }

        $emailLog->markAsRead();
    }

    public function unreadCount(User $user): int
    {
        $query = EmailLog::inbound()->whereNull('read_at');
        $sharedAddresses = $user->hasRole('admin')
            ? $this->sharedAddresses()
            : $this->accessibleMailboxes($user)->pluck('email')->all();
        $knownSharedAddresses = $this->sharedAddresses();

        if (!$user->hasRole('admin')) {
            $personal = $this->personalAddresses($user, $sharedAddresses);
            if ($personal === [] && $sharedAddresses === []) {
                return 0;
            }

            $query->where(function (Builder $visible) use ($personal, $sharedAddresses, $knownSharedAddresses) {
                if ($sharedAddresses !== []) {
                    $visible->whereIn('recipient_email', $sharedAddresses)
                        ->orWhereIn('from_email', $sharedAddresses);
                }

                if ($personal !== []) {
                    $visible->orWhere(function (Builder $personalInbox) use ($personal, $knownSharedAddresses) {
                        $personalInbox->whereIn('recipient_email', $personal)
                            ->whereNotIn('recipient_email', $knownSharedAddresses)
                            ->whereNotIn('from_email', $knownSharedAddresses);
                    });
                }
            });
        }

        if ($knownSharedAddresses !== []) {
            $query->where(function (Builder $query) use ($knownSharedAddresses, $user) {
                $query->where(function (Builder $personal) use ($knownSharedAddresses) {
                    $personal->whereNotIn('recipient_email', $knownSharedAddresses)
                        ->whereNotIn('from_email', $knownSharedAddresses);
                })->orWhere(function (Builder $shared) use ($knownSharedAddresses, $user) {
                    $shared->where(function (Builder $touchesShared) use ($knownSharedAddresses) {
                        $touchesShared->whereIn('recipient_email', $knownSharedAddresses)
                            ->orWhereIn('from_email', $knownSharedAddresses);
                    })->whereDoesntHave('readReceipts', fn (Builder $receipts) => $receipts
                        ->where('user_id', $user->id));
                });
            });
        }

        return $query->count();
    }

    public function visibleEmails(User $user, string $tab): Builder
    {
        $query = $tab === 'inbox' ? EmailLog::inbound() : EmailLog::outbound();
        if ($user->hasRole('admin')) {
            return $query;
        }

        $shared = $this->accessibleMailboxes($user)->pluck('email')->all();
        $allShared = $this->sharedAddresses();
        $personal = $this->personalAddresses($user, $shared);

        if ($tab === 'inbox') {
            if ($personal === [] && $shared === []) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where(function (Builder $visible) use ($personal, $shared, $allShared) {
                if ($shared !== []) {
                    $visible->whereIn('recipient_email', $shared)
                        ->orWhereIn('from_email', $shared);
                }

                if ($personal !== []) {
                    $visible->orWhere(function (Builder $personalInbox) use ($personal, $allShared) {
                        $personalInbox->whereIn('recipient_email', $personal)
                            ->whereNotIn('recipient_email', $allShared)
                            ->whereNotIn('from_email', $allShared);
                    });
                }
            });
        }

        return $query->where(function (Builder $visible) use ($user, $personal, $shared, $allShared) {
            if ($shared !== []) {
                $visible->whereIn('from_email', $shared);
            }

            $visible->orWhere(function (Builder $sent) use ($user, $allShared) {
                $sent->where('sender_user_id', $user->id)
                    ->whereNotIn('from_email', $allShared);
            });

            if ($personal !== []) {
                $visible->orWhere(function (Builder $personalSent) use ($personal, $allShared) {
                    $personalSent->whereIn('from_email', $personal)
                        ->whereNotIn('from_email', $allShared);
                });
            }
        });
    }

    /**
     * @return array<int, string>
     */
    public function allowedAddresses(User $user): array
    {
        if ($user->hasRole('admin')) {
            return array_values(array_unique([
                ...$this->sharedAddresses(),
                ...array_filter([strtolower((string) $user->company_email)]),
            ]));
        }

        $shared = $this->accessibleMailboxes($user)->pluck('email')->all();

        return array_values(array_unique([
            ...$this->personalAddresses($user, $shared),
            ...$shared,
        ]));
    }

    public function isShared(EmailLog $emailLog): bool
    {
        return $this->isSharedAddress((string) $emailLog->from_email)
            || $this->isSharedAddress((string) $emailLog->recipient_email);
    }

    /**
     * @return array<int, string>
     */
    private function sharedAddresses(): array
    {
        return $this->sharedAddressCache ??= array_values(array_unique([
            ...array_map('strtolower', config('mail.shared_addresses', [])),
            ...SharedMailbox::query()->pluck('email')->map(fn ($email) => strtolower($email))->all(),
        ]));
    }

    private function isSharedAddress(string $address): bool
    {
        return in_array(strtolower($address), $this->sharedAddresses(), true);
    }

    /**
     * @param array<int, string> $accessibleShared
     * @return array<int, string>
     */
    private function personalAddresses(User $user, array $accessibleShared): array
    {
        $address = strtolower((string) $user->company_email);
        if ($address === '') {
            return [];
        }

        return !$this->isSharedAddress($address) || in_array($address, $accessibleShared, true)
            ? [$address]
            : [];
    }
}
