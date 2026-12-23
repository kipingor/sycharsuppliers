<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Read-only view of a staff member's own Zoho mailbox. Zoho's free plan has no IMAP, so this uses the Zoho Mail API.
 */
class ZohoMail
{
    private const SCOPES = 'ZohoMail.accounts.READ,ZohoMail.folders.READ,ZohoMail.messages.READ';

    public function configured(): bool
    {
        return filled(config('services.zoho.client_id')) && filled(config('services.zoho.client_secret'));
    }

    public function authorizeUrl(string $state): string
    {
        return $this->accountsUrl('auth').'?'.http_build_query([
            'client_id' => config('services.zoho.client_id'),
            'response_type' => 'code',
            'redirect_uri' => route('zoho.callback'),
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function connect(User $user, string $code): void
    {
        $token = $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => route('zoho.callback'),
        ]);

        $account = collect($this->get($token['access_token'], 'accounts'))->firstWhere('type', 'ZOHO_ACCOUNT');
        $inbox = collect($this->get($token['access_token'], "accounts/{$account['accountId']}/folders"))
            ->firstWhere('folderType', 'Inbox');

        $user->forceFill(['zoho_mail' => [
            'refresh_token' => $token['refresh_token'],
            'account_id' => $account['accountId'],
            'inbox_id' => $inbox['folderId'],
            'email' => $account['primaryEmailAddress'],
        ]])->save();

        $this->forget($user);
    }

    public function disconnect(User $user): void
    {
        if (! $user->zoho_mail) {
            return;
        }

        try {
            Http::asForm()->timeout(5)
                ->post($this->accountsUrl('token/revoke'), ['token' => $user->zoho_mail['refresh_token']])
                ->throw();
        } catch (Throwable $e) {
            Log::warning('Zoho Mail token could not be revoked', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        $user->forceFill(['zoho_mail' => null])->save();
        $this->forget($user);
    }

    /**
     * Null when the user has not connected a mailbox. `failed` is true when Zoho could not be read.
     *
     * @return array{url: string, failed: bool, count: int, messages: array<int, array{id: string, from: string, subject: string}>}|null
     */
    public function unread(User $user): ?array
    {
        if (! $this->configured() || ! $user->zoho_mail) {
            return null;
        }

        // Every open tab polls each 30 seconds, so failures are cached too.
        return Cache::remember("zoho-mail:unread:{$user->id}", now()->addMinutes(2), function () use ($user) {
            $result = ['url' => 'https://mail.'.config('services.zoho.domain'), 'failed' => false, 'count' => 0, 'messages' => []];

            try {
                $mailbox = $user->zoho_mail;
                // shortcut: counts at most 100 unread, the badge shows 99+ from there.
                $unread = collect($this->get($this->accessToken($user), "accounts/{$mailbox['account_id']}/messages/view", [
                    'folderId' => $mailbox['inbox_id'],
                    'status' => 'unread',
                    'limit' => 100,
                ]));

                $result['count'] = $unread->count();
                $result['messages'] = $unread->sortByDesc('receivedTime')->take(5)->map(fn (array $message) => [
                    'id' => (string) $message['messageId'],
                    'from' => html_entity_decode($message['sender'] ?? $message['fromAddress'] ?? ''),
                    'subject' => html_entity_decode($message['subject'] ?? '') ?: '(no subject)',
                ])->values()->all();
            } catch (Throwable $e) {
                Log::warning('Zoho Mail could not be read', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                $result['failed'] = true;
            }

            return $result;
        });
    }

    private function accessToken(User $user): string
    {
        // Tokens last an hour, and Zoho allows only ten new ones per ten minutes.
        return Crypt::decryptString(Cache::remember("zoho-mail:token:{$user->id}", now()->addMinutes(50), fn () => Crypt::encryptString(
            $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $user->zoho_mail['refresh_token']])['access_token'],
        )));
    }

    private function token(array $params): array
    {
        $response = Http::asForm()->timeout(5)->post($this->accountsUrl('token'), [
            'client_id' => config('services.zoho.client_id'),
            'client_secret' => config('services.zoho.client_secret'),
            ...$params,
        ])->throw()->json();

        // Zoho reports a bad code or token with status 200.
        if (empty($response['access_token'])) {
            throw new RuntimeException('Zoho refused the sign-in: '.($response['error'] ?? 'no token returned'));
        }

        return $response;
    }

    private function get(string $accessToken, string $path, array $query = []): array
    {
        return Http::withHeaders(['Authorization' => "Zoho-oauthtoken {$accessToken}"])->timeout(5)
            ->get('https://mail.'.config('services.zoho.domain')."/api/{$path}", $query)
            ->throw()->json('data') ?? [];
    }

    private function accountsUrl(string $path): string
    {
        return 'https://accounts.'.config('services.zoho.domain')."/oauth/v2/{$path}";
    }

    private function forget(User $user): void
    {
        Cache::forget("zoho-mail:unread:{$user->id}");
        Cache::forget("zoho-mail:token:{$user->id}");
    }
}
