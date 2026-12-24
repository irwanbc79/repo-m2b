<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobilePwaAndPushAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_vapid_key_generation_encryption_and_jwt_signing(): void
    {
        $keys = WebPushService::generateVapidKeys();
        $this->assertNotEmpty($keys['public']);
        $this->assertNotEmpty($keys['private']);

        $rawPub = WebPushService::base64UrlDecode($keys['public']);
        $this->assertSame(65, strlen($rawPub));
        $this->assertSame(0x04, ord($rawPub[0]));

        config([
            'services.webpush.vapid_public_key'  => $keys['public'],
            'services.webpush.vapid_private_key' => $keys['private'],
            'services.webpush.vapid_subject'     => 'mailto:sales@m2b.co.id',
        ]);

        $service = app(WebPushService::class);
        $this->assertTrue($service->isConfigured());

        // Client P-256 keypair + 16-byte auth secret
        $clientKeys = WebPushService::generateVapidKeys();
        $authSecret = WebPushService::base64UrlEncode(random_bytes(16));

        $encrypted = $service->encryptPayload(
            json_encode(['title' => 'Tes M2B', 'body' => 'Halo']),
            $clientKeys['public'],
            $authSecret
        );

        // RFC 8291 header: 16 salt + 4 rs + 1 idlen(65) + 65 pubkey = 86 bytes + ciphertext + 16 tag
        $this->assertGreaterThan(102, strlen($encrypted));
        $this->assertSame(65, ord($encrypted[20]));

        $authHeader = $service->buildVapidAuthorizationHeader('https://web.push.apple.com/QBS123456');
        $this->assertStringStartsWith('vapid t=', $authHeader);
        $this->assertStringContainsString(', k=' . $keys['public'], $authHeader);
    }

    public function test_admin_can_subscribe_and_unsubscribe_push_notification(): void
    {
        $vapid = WebPushService::generateVapidKeys();
        config([
            'services.webpush.vapid_public_key'  => $vapid['public'],
            'services.webpush.vapid_private_key' => $vapid['private'],
        ]);

        $staff = User::factory()->create(['role' => 'admin']);
        $clientKeys = WebPushService::generateVapidKeys();
        $authSecret = WebPushService::base64UrlEncode(random_bytes(16));

        $this->actingAs($staff)
            ->getJson('/admin/push/config')
            ->assertOk()
            ->assertJson([
                'enabled'    => true,
                'public_key' => $vapid['public'],
                'count'      => 0,
            ]);

        $endpoint = 'https://web.push.apple.com/test-endpoint-iphone-nurul';

        $this->actingAs($staff)
            ->postJson('/admin/push/subscribe', [
                'endpoint' => $endpoint,
                'keys'     => [
                    'p256dh' => $clientKeys['public'],
                    'auth'   => $authSecret,
                ],
            ])
            ->assertOk()
            ->assertJson(['status' => 'subscribed']);

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id'       => $staff->id,
            'endpoint_hash' => hash('sha256', $endpoint),
        ]);

        $this->actingAs($staff)
            ->postJson('/admin/push/unsubscribe', ['endpoint' => $endpoint])
            ->assertOk()
            ->assertJson(['status' => 'unsubscribed']);

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_inbound_whatsapp_webhook_dispatches_webpush_and_telegram_alerts(): void
    {
        $vapid = WebPushService::generateVapidKeys();
        $clientKeys = WebPushService::generateVapidKeys();
        $authSecret = WebPushService::base64UrlEncode(random_bytes(16));

        config([
            'whatsapp.enabled'                   => true,
            'whatsapp.provider'                  => 'apicoid',
            'whatsapp.app_secret'                => '',
            'services.webpush.vapid_public_key'  => $vapid['public'],
            'services.webpush.vapid_private_key' => $vapid['private'],
            'services.telegram.bot_token'        => '123456:TEST_BOT_TOKEN',
            'services.telegram.chat_id'          => '-100999888777',
        ]);

        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Nurul']);
        $auditor = User::factory()->create(['role' => 'auditor', 'name' => 'Auditor']);

        PushSubscription::create([
            'user_id'       => $staff->id,
            'endpoint'      => 'https://web.push.apple.com/iphone-nurul',
            'endpoint_hash' => hash('sha256', 'https://web.push.apple.com/iphone-nurul'),
            'public_key'    => $clientKeys['public'],
            'auth_token'    => $authSecret,
        ]);

        PushSubscription::create([
            'user_id'       => $auditor->id,
            'endpoint'      => 'https://web.push.apple.com/iphone-auditor',
            'endpoint_hash' => hash('sha256', 'https://web.push.apple.com/iphone-auditor'),
            'public_key'    => $clientKeys['public'],
            'auth_token'    => $authSecret,
        ]);

        Http::fake([
            'https://web.push.apple.com/*' => Http::response('', 201),
            'https://api.telegram.org/*'   => Http::response(['ok' => true], 200),
            '*'                            => Http::response([], 200),
        ]);

        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'message.received',
            'data'  => [
                'channel'      => 'whatsapp',
                'direction'    => 'inbound',
                'wa_message_id' => 'wamid.push.test.001',
                'from'         => '628116189779',
                'sender_name'  => 'Budi Importir',
                'message_type' => 'text',
                'content'      => 'Halo M2B, mau tanya tarif impor 20ft dari Shanghai',
                'timestamp'    => now()->timestamp,
            ],
        ])->assertOk()->assertJson(['status' => 'ok', 'processed' => 1]);

        // Web Push terkirim ke iPhone staf (Nurul), TIDAK ke Auditor
        Http::assertSent(fn ($req) => $req->url() === 'https://web.push.apple.com/iphone-nurul'
            && $req->hasHeader('Authorization')
            && $req->hasHeader('Content-Encoding', 'aes128gcm'));
        Http::assertNotSent(fn ($req) => $req->url() === 'https://web.push.apple.com/iphone-auditor');

        // Telegram Alert terkirim ke Grup M2B dengan link langsung ke lead
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/bot123456:TEST_BOT_TOKEN/sendMessage')
            && $req['chat_id'] === '-100999888777'
            && str_contains($req['text'], 'Budi Importir')
            && str_contains($req['text'], '/admin/mora-leads?lead='));
    }
}
