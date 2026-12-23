<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZohoMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.zoho' => ['client_id' => 'id', 'client_secret' => 'secret', 'domain' => 'zoho.com']]);
    }

    public function test_staff_connect_their_mailbox_and_see_unread_mail(): void
    {
        config(['audit.console' => true]);
        $user = User::factory()->create();
        Http::fake([
            'accounts.zoho.com/oauth/v2/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'refresh-secret']),
            'mail.zoho.com/api/accounts' => Http::response(['data' => [
                ['type' => 'IMAP_ACCOUNT', 'accountId' => '1', 'primaryEmailAddress' => 'other@example.com'],
                ['type' => 'ZOHO_ACCOUNT', 'accountId' => '2', 'primaryEmailAddress' => 'jane@sycharsuppliers.com'],
            ]]),
            'mail.zoho.com/api/accounts/2/folders' => Http::response(['data' => [
                ['folderType' => 'Spam', 'folderId' => '8'],
                ['folderType' => 'Inbox', 'folderId' => '9'],
            ]]),
            'mail.zoho.com/api/accounts/2/messages/view*' => Http::response(['data' => [
                ['messageId' => '10', 'sender' => 'Old', 'subject' => 'First', 'receivedTime' => '1000'],
                ['messageId' => '11', 'sender' => 'Tom &amp; Co', 'subject' => 'Second', 'receivedTime' => '2000'],
            ]]),
        ]);

        $location = $this->actingAs($user)->get(route('zoho.connect'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.zoho.com/oauth/v2/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        $this->get(route('zoho.callback', ['code' => 'abc', 'state' => $query['state']]))->assertSessionHas('success');

        $summary = $this->getJson(route('communications.summary'))
            ->assertJsonPath('zoho.failed', false)
            ->assertJsonPath('zoho.count', 2)
            ->assertJsonPath('zoho.messages.0.from', 'Tom & Co');
        $this->getJson(route('communications.summary'));

        $views = Http::recorded(fn ($request) => str_contains($request->url(), 'messages/view'));
        $this->assertCount(1, $views, 'Polling must use the cached result.');
        $this->assertStringContainsString('folderId=9', $views->first()[0]->url());

        $this->assertStringNotContainsString('refresh-secret', DB::table('users')->where('id', $user->id)->value('zoho_mail'));
        $this->assertDatabaseHas('audits', ['auditable_id' => $user->id]);
        $this->assertStringNotContainsString('zoho_mail', DB::table('audits')->get()->toJson());
        $this->get(route('profile.edit'))->assertDontSee('refresh-secret')->assertSee('jane@sycharsuppliers.com');
        $this->assertStringNotContainsString('refresh-secret', $summary->getContent());
    }

    public function test_callback_with_a_wrong_state_is_refused(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create())
            ->withSession(['zoho_state' => 'right'])
            ->get(route('zoho.callback', ['code' => 'abc', 'state' => 'wrong']))
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_revoked_access_is_reported_without_breaking_notifications(): void
    {
        Http::fake(['accounts.zoho.com/*' => Http::response(['error' => 'invalid_code'])]);

        $this->actingAs($this->connectedUser())->getJson(route('communications.summary'))
            ->assertOk()
            ->assertJsonPath('zoho.failed', true);
    }

    public function test_disconnect_forgets_the_mailbox_even_when_zoho_is_down(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $user = $this->connectedUser();

        $this->actingAs($user)->delete(route('zoho.disconnect'))->assertSessionHas('success');

        $this->assertNull($user->fresh()->zoho_mail);
        $this->getJson(route('communications.summary'))->assertJsonPath('zoho', null);
    }

    private function connectedUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['zoho_mail' => [
            'refresh_token' => 'refresh', 'account_id' => '2', 'inbox_id' => '9', 'email' => 'jane@sycharsuppliers.com',
        ]])->save();

        return $user;
    }
}
