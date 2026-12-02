<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'fcm-token-seller-aaaaaaaaaaaaaaaaaaaaaaaa';
    private const BUYER_TOKEN = 'fcm-token-buyer-bbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        config(['flipit.push.firebase_credentials' => json_encode(['project_id' => 'flipit-test', 'client_email' => 'push@flipit-test.iam.gserviceaccount.com', 'private_key' => $pem])]);
        Cache::flush();
    }

    private function fakeFcm(array $override = []): void
    {
        Http::fake(array_merge([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok-oauth']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'ok']),
        ], $override));
    }

    private function pair(): array
    {
        $seller = User::factory()->create(['full_name' => 'Kouamé Yao']);
        $buyer = User::factory()->create(['full_name' => 'Awa Koné']);
        $item = Item::factory()->create(['seller_id' => $seller->id, 'price' => 10000, 'title' => 'Veste en jean']);

        return [$seller, $buyer, $item];
    }

    public function test_devices_require_authentication_and_a_valid_token(): void
    {
        $this->postJson('/api/devices', ['token' => self::TOKEN])->assertUnauthorized();

        $this->actingAs(User::factory()->create())->postJson('/api/devices', ['token' => 'court'])
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'Le jeton de notification est invalide.');
    }

    public function test_registering_twice_keeps_one_row_and_moves_the_phone_to_the_new_account(): void
    {
        [$seller, $buyer] = $this->pair();

        $this->actingAs($seller)->postJson('/api/devices', ['token' => self::TOKEN, 'platform' => 'android'])->assertCreated();
        $this->actingAs($seller)->postJson('/api/devices', ['token' => self::TOKEN, 'platform' => 'android'])->assertCreated();
        $this->assertSame(1, DeviceToken::count());

        // Même téléphone, autre compte : les notifications du premier compte n'y arrivent plus
        $this->actingAs($buyer)->postJson('/api/devices', ['token' => self::TOKEN])->assertCreated();
        $this->assertSame($buyer->id, DeviceToken::first()->user_id);
    }

    public function test_unregistering_only_removes_own_token(): void
    {
        [$seller, $buyer] = $this->pair();
        DeviceToken::create(['user_id' => $seller->id, 'token' => self::TOKEN]);

        $this->actingAs($buyer)->deleteJson('/api/devices', ['token' => self::TOKEN])->assertOk();
        $this->assertSame(1, DeviceToken::count());

        $this->actingAs($seller)->deleteJson('/api/devices', ['token' => self::TOKEN])->assertOk();
        $this->assertSame(0, DeviceToken::count());
    }

    private function sentToFcm(): \Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com'))->map(fn (Request $r) => $r->data()['message']);
    }

    public function test_a_message_notifies_the_other_participant_only(): void
    {
        $this->fakeFcm();
        [$seller, $buyer, $item] = $this->pair();
        DeviceToken::create(['user_id' => $seller->id, 'token' => self::TOKEN]);
        DeviceToken::create(['user_id' => $buyer->id, 'token' => self::BUYER_TOKEN]);

        $conversation = $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])->json('data.id');
        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['content' => 'Bonjour, encore disponible ?'])->assertCreated();

        $sent = $this->sentToFcm();
        $this->assertCount(1, $sent);
        $m = $sent->first();
        $this->assertSame(self::TOKEN, $m['token']);
        $this->assertSame('Awa Koné', $m['notification']['title']);
        $this->assertSame('Bonjour, encore disponible ?', $m['notification']['body']);
        $this->assertSame($conversation, $m['data']['conversation_id']);
        // Authentification OAuth : jeton demandé au service Google, puis envoyé en Bearer
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'flipit-test/messages:send') && $r->hasHeader('Authorization', 'Bearer tok-oauth'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2.googleapis.com') && ($r->data()['grant_type'] ?? '') === 'urn:ietf:params:oauth:grant-type:jwt-bearer');
    }

    public function test_offer_and_its_answer_notify_the_right_person(): void
    {
        $this->fakeFcm();
        [$seller, $buyer, $item] = $this->pair();
        DeviceToken::create(['user_id' => $seller->id, 'token' => self::TOKEN]);
        DeviceToken::create(['user_id' => $buyer->id, 'token' => self::BUYER_TOKEN]);

        $conversation = $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])->json('data.id');
        $offer = $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['type' => 'offer', 'offer_amount' => 7000])->json('data.id');

        $first = $this->sentToFcm()->last();
        $this->assertSame(self::TOKEN, $first['token']);
        $this->assertStringContainsString('7 000 FCFA', $first['notification']['body']);
        $this->assertStringContainsString('Veste en jean', $first['notification']['body']);

        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'accepted'])->assertOk();

        $last = $this->sentToFcm()->last();
        $this->assertSame(self::BUYER_TOKEN, $last['token']);
        $this->assertSame('Offre acceptée.', $last['notification']['body']);
    }

    public function test_dead_tokens_are_removed_and_fcm_outages_never_break_the_action(): void
    {
        [$seller, $buyer, $item] = $this->pair();
        DeviceToken::create(['user_id' => $seller->id, 'token' => self::TOKEN]);

        // Réponses successives de FCM : jeton révoqué, panne 500, puis coupure réseau
        $this->fakeFcm(['fcm.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
            ->push('boom', 500)
            ->pushFailedConnection()]);
        $conversation = $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])->json('data.id');
        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['content' => 'Salut'])->assertCreated();
        $this->assertSame(0, DeviceToken::count());

        DeviceToken::create(['user_id' => $seller->id, 'token' => self::TOKEN]);
        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['content' => 'Toujours là ?'])->assertCreated();
        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['content' => 'Allô ?'])->assertCreated();
        $this->assertSame(1, DeviceToken::count());
    }

    public function test_nothing_is_sent_without_device_or_without_firebase_credentials(): void
    {
        Http::fake();
        [$seller, $buyer, $item] = $this->pair();
        $conversation = $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])->json('data.id');
        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['content' => 'Salut'])->assertCreated();
        Http::assertNothingSent();

        DeviceToken::create(['user_id' => $seller->id, 'token' => self::TOKEN]);
        config(['flipit.push.firebase_credentials' => null]);
        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation}/messages", ['content' => 'Re'])->assertCreated();
        Http::assertNothingSent();
    }
}
