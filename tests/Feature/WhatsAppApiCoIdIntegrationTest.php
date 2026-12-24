<?php

namespace Tests\Feature;

use App\Livewire\Admin\MoraLeadManager;
use App\Models\MoraLeadNotification;
use App\Models\User;
use App\Models\WaMessage;
use App\Services\WhatsAppCloudService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppApiCoIdIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_text_via_apicoid_driver_calls_chat_api_co_id_endpoint(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.provider' => 'apicoid',
            'whatsapp.apicoid_base_url' => 'https://chat.api.co.id',
            'whatsapp.access_token' => 'apicoid_live_test_token',
            'whatsapp.phone_number_id' => 'pn_m2b_001',
        ]);

        Http::fake([
            'https://chat.api.co.id/api/v1/public/messages/send' => Http::response([
                'success' => true,
                'data' => [
                    'message_id' => 'wamid.apicoid.12345',
                ],
            ], 200),
        ]);

        $service = app(WhatsAppCloudService::class);
        $this->assertTrue($service->isConfigured());

        $msg = $service->sendText('08116189779', 'Halo Pak Irwan, tes dari Portal M2B!');

        $this->assertSame('sent', $msg->status);
        $this->assertSame('wamid.apicoid.12345', $msg->wa_message_id);
        $this->assertSame('628116189779', $msg->wa_phone);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://chat.api.co.id/api/v1/public/messages/send'
                && $request->hasHeader('Authorization', 'Bearer apicoid_live_test_token')
                && $request['phone_number'] === '628116189779'
                && $request['channel'] === 'whatsapp'
                && $request['message_type'] === 'text'
                && $request['content'] === 'Halo Pak Irwan, tes dari Portal M2B!'
                && $request['whatsapp_phone_number_id'] === 'pn_m2b_001';
        });
    }

    public function test_webhook_ingests_apicoid_inbound_echo_and_status_with_hmac_signature(): void
    {
        $secret = 'm2b_webhook_secret_2026';
        config([
            'whatsapp.enabled' => true,
            'whatsapp.provider' => 'apicoid',
            'whatsapp.app_secret' => $secret,
        ]);

        // 1. Inbound message from customer
        $inboundPayload = [
            'event' => 'message.received',
            'data' => [
                'channel' => 'whatsapp',
                'wa_message_id' => 'wamid.in.001',
                'phone_number' => '628116189779',
                'sender_name' => 'PT Klien M2B',
                'message_type' => 'text',
                'content' => 'Halo M2B, mau tanya tarif impor dari China',
                'timestamp' => now()->timestamp,
            ],
        ];
        $rawInbound = json_encode($inboundPayload);
        $sigInbound = hash_hmac('sha256', $rawInbound, $secret);

        $this->postJson('/api/webhooks/whatsapp', $inboundPayload, [
            'X-Webhook-Signature' => $sigInbound,
        ])->assertOk()->assertJson(['status' => 'ok', 'processed' => 1]);

        $lead = MoraLeadNotification::where('phone', '628116189779')->first();
        $this->assertNotNull($lead);
        $this->assertSame('PT Klien M2B', $lead->name);
        $this->assertSame(1, WaMessage::where('wa_message_id', 'wamid.in.001')->where('direction', WaMessage::DIRECTION_INBOUND)->count());

        // 2. Coexistence outbound echo from HP Samsung A22
        $echoPayload = [
            'event' => 'message.sent',
            'data' => [
                'channel' => 'whatsapp',
                'direction' => 'outbound',
                'wa_message_id' => 'wamid.out.002',
                'phone_number' => '628116189779',
                'message_type' => 'text',
                'content' => 'Baik Pak, kami bantu hitungkan sekarang.',
                'timestamp' => now()->timestamp,
            ],
        ];
        $rawEcho = json_encode($echoPayload);
        $sigEcho = 'sha256=' . hash_hmac('sha256', $rawEcho, $secret);

        $this->postJson('/api/webhooks/whatsapp', $echoPayload, [
            'X-Hub-Signature-256' => $sigEcho,
        ])->assertOk()->assertJson(['status' => 'ok', 'processed' => 1]);

        $this->assertSame(1, WaMessage::where('wa_message_id', 'wamid.out.002')->where('direction', WaMessage::DIRECTION_OUTBOUND)->count());

        // 3. Status update delivered/read
        $statusPayload = [
            'event' => 'message.status',
            'data' => [
                'channel' => 'whatsapp',
                'wa_message_id' => 'wamid.out.002',
                'status' => 'read',
            ],
        ];
        $rawStatus = json_encode($statusPayload);
        $sigStatus = hash_hmac('sha256', $rawStatus, $secret);

        $this->postJson('/api/webhooks/whatsapp', $statusPayload, [
            'X-Webhook-Signature' => $sigStatus,
        ])->assertOk()->assertJson(['status' => 'ok', 'processed' => 1]);

        $this->assertSame('read', WaMessage::where('wa_message_id', 'wamid.out.002')->value('status'));

        // 4. Invalid signature rejected with 403
        $this->postJson('/api/webhooks/whatsapp', $statusPayload, [
            'X-Webhook-Signature' => 'invalid_sig',
        ])->assertStatus(403);
    }

    public function test_sticker_webhook_send_media_and_import_whatsapp_txt(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.provider' => 'apicoid',
            'whatsapp.apicoid_base_url' => 'https://chat.api.co.id',
            'whatsapp.access_token' => 'apicoid_live_test_token',
            'whatsapp.phone_number_id' => '410807526898719',
            'whatsapp.app_secret' => '',
        ]);

        // 1. Sticker inbound webhook stores media_url
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'message.received',
            'data' => [
                'channel' => 'whatsapp',
                'wa_message_id' => 'wamid.sticker.001',
                'phone_number' => '628116189779',
                'sender_name' => 'Irwan',
                'message_type' => 'sticker',
                'media_url' => 'https://cdn.example.com/ok-sip.webp',
                'mime_type' => 'image/webp',
            ],
        ])->assertOk();

        $sticker = WaMessage::where('wa_message_id', 'wamid.sticker.001')->first();
        $this->assertNotNull($sticker);
        $this->assertSame('sticker', $sticker->message_type);
        $this->assertSame('https://cdn.example.com/ok-sip.webp', $sticker->media_url);

        // 2. Send outbound PDF document via sendMedia()
        Http::fake([
            'https://chat.api.co.id/api/v1/public/messages/send' => Http::response([
                'success' => true,
                'data' => ['message_id' => 'wamid.doc.002'],
            ], 200),
        ]);

        $lead = MoraLeadNotification::where('phone', '628116189779')->firstOrFail();
        $svc = app(WhatsAppCloudService::class);
        $docMsg = $svc->sendMedia(
            '628116189779',
            'document',
            'https://portal.m2b.co.id/storage/wa-attachments/quotation.pdf',
            'Berikut penawaran kami Pak',
            'quotation.pdf',
            'application/pdf',
            $lead
        );
        $this->assertSame('sent', $docMsg->status);
        $this->assertSame('document', $docMsg->message_type);
        $this->assertSame('https://portal.m2b.co.id/storage/wa-attachments/quotation.pdf', $docMsg->media_url);

        // 3. Import Export Chat .txt (Android + iOS formats + idempotent re-import)
        $txt = "24/12/26 15.50 - Pesan dan panggilan terenkripsi secara menyeluruh.\n"
            . "24/12/26 15.51 - Pak Budi: Halo M2B, mau tanya biaya impor LCL China\n"
            . "Lanjut baris kedua\n"
            . "24/12/26 15.52 - M2B Medan: Siap Pak Budi, boleh kirim packing list-nya?\n";

        $importedFirst = $svc->importWhatsAppTxt($lead, $txt);
        $this->assertSame(2, $importedFirst);

        // Re-import file yang sama tidak boleh membuat duplikat
        $importedSecond = $svc->importWhatsAppTxt($lead, $txt);
        $this->assertSame(0, $importedSecond);
    }

    public function test_sales_kpi_leaderboard_scores_active_agents_and_flags_inactive_agents(): void
    {
        $director = User::factory()->create(['name' => 'Mayang', 'role' => 'director']);
        $nurul = User::factory()->create(['name' => 'Nurul', 'role' => 'staff']);
        $tasya = User::factory()->create(['name' => 'Tasya', 'role' => 'staff']);

        // Nurul: 1 Won Deal Rp 10.000.000 dengan respon cepat 5 menit
        MoraLeadNotification::create([
            'name'               => 'PT Importir Maju',
            'phone'              => '628111111111',
            'source'             => 'whatsapp_direct',
            'score'              => 'hot',
            'status'             => 'won',
            'deal_value'         => 10000000,
            'assigned_to'        => $nurul->id,
            'first_responded_at' => now()->addMinutes(5),
        ]);

        // Tasya: 0 leads, 0 balasan -> harus masuk daftar inactive_agents
        Livewire::actingAs($director)
            ->test(MoraLeadManager::class)
            ->call('setActiveView', 'kpi')
            ->assertSet('activeView', 'kpi')
            ->assertSee('Leaderboard Kinerja')
            ->assertSee('Nurul')
            ->assertSee('Tasya')
            ->assertSee('0 Respon');

        // Staf (termasuk yang punya secondary role 'manager') TIDAK boleh melihat tab KPI & Bonus
        $staffManager = User::factory()->create([
            'name' => 'Nadila',
            'role' => 'staff',
            'roles' => ['staff', 'manager'],
        ]);
        Livewire::actingAs($staffManager)
            ->test(MoraLeadManager::class)
            ->assertDontSee('KPI & Bonus Sales')
            ->call('setActiveView', 'kpi')
            ->assertSet('activeView', 'inbox');
    }
}
