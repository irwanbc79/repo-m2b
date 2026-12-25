<?php

namespace Tests\Feature;

use App\Livewire\Admin\MoraAiCopilot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MoraAiCopilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_chat_with_mora_ai_and_history_is_persisted(): void
    {
        config([
            'services.apicoid.api_key'  => 'test_apicoid_key',
            'services.apicoid.base_url' => 'https://use.api.co.id',
        ]);

        Http::fake([
            'https://use.api.co.id/ai/v1/chat/completions' => Http::response([
                'model'   => 'netra-deepseek-v4.1-flash',
                'choices' => [
                    [
                        'message' => [
                            'role'    => 'assistant',
                            'content' => 'Baik, berikut checklist dokumen impor untuk Belawan...',
                        ],
                    ],
                ],
                'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 120],
            ], 200),
        ]);

        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Nadila']);
        $this->actingAs($staff);

        Livewire::test(MoraAiCopilot::class)
            ->call('toggleOpen')
            ->call('setMode', 'operational')
            ->set('prompt', 'Buatkan checklist dokumen impor FCL Belawan')
            ->call('send')
            ->assertSee('checklist dokumen impor untuk Belawan');

        $this->assertDatabaseHas('mora_ai_conversations', [
            'user_id' => $staff->id,
            'mode'    => 'operational',
        ]);
        $this->assertDatabaseHas('mora_ai_messages', [
            'role' => 'assistant',
        ]);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'use.api.co.id/ai/v1/chat/completions')
            && $req->hasHeader('Authorization', 'Bearer test_apicoid_key')
            && str_contains($req['messages'][0]['content'], 'M2B AI Expert System')
            && str_contains($req['messages'][0]['content'], 'Operational'));
    }

    public function test_insufficient_balance_shows_friendly_message(): void
    {
        config(['services.apicoid.api_key' => 'test_apicoid_key']);

        Http::fake([
            'https://use.api.co.id/ai/v1/chat/completions' => Http::response([
                'error' => [
                    'code'    => 'insufficient_quota',
                    'message' => 'Your AI balance is insufficient.',
                ],
            ], 402),
        ]);

        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Nurul']);
        $this->actingAs($staff);

        Livewire::test(MoraAiCopilot::class)
            ->call('toggleOpen')
            ->set('prompt', 'Tes saldo')
            ->call('send')
            ->assertSee('Saldo AI Api.co.id masih Rp 0');
    }

    public function test_director_can_update_skill_prompt_and_auditor_is_blocked(): void
    {
        $director = User::factory()->create(['role' => 'director', 'name' => 'Mayang']);
        $this->actingAs($director);

        Livewire::test(MoraAiCopilot::class)
            ->call('openSkillEditor')
            ->set('editDefaultModel', 'deepseek-v4-pro')
            ->set('editDailyLimit', 80)
            ->set('editSystemPrompt', str_repeat('M2B Custom Skill Prompt Updated. ', 4))
            ->call('saveSkillSettings')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('mora_ai_settings', [
            'default_model'        => 'deepseek-v4-pro',
            'daily_limit_per_user' => 80,
        ]);

        $auditor = User::factory()->create(['role' => 'auditor', 'name' => 'Auditor']);
        $this->actingAs($auditor);
        Livewire::test(MoraAiCopilot::class)
            ->assertDontSee('MORA AI — Expert System M2B');
    }

    public function test_live_erp_context_injects_customer_shipments_count_on_question(): void
    {
        config(['services.apicoid.api_key' => 'test_apicoid_key']);

        $cust = \App\Models\Customer::create([
            'company_name'  => 'PT. Dira Baraka Mulia',
            'customer_code' => 'DBM-001',
        ]);
        \App\Models\Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'M2B-2026-901',
            'shipment_type' => 'import',
            'service_type'  => 'sea',
            'status'        => 'completed',
            'origin'        => 'Shanghai',
            'destination'   => 'Belawan',
        ]);
        \App\Models\Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'M2B-2026-902',
            'shipment_type' => 'import',
            'service_type'  => 'sea',
            'status'        => 'in_progress',
            'origin'        => 'Ningbo',
            'destination'   => 'Belawan',
        ]);

        Http::fake([
            'https://use.api.co.id/ai/v1/chat/completions' => Http::response([
                'model'   => 'netra-deepseek-v4.1-flash',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Terdapat **2 shipment** an. PT. Dira Baraka Mulia.']]],
            ], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Irwan']);
        $this->actingAs($admin);

        Livewire::test(MoraAiCopilot::class)
            ->call('toggleOpen')
            ->set('prompt', 'ada berapa shipment an. PT. Dira Baraka Mulia?')
            ->call('send')
            ->assertSeeHtml('<strong>2 shipment</strong>');

        Http::assertSent(fn ($req) => str_contains($req['messages'][0]['content'], 'PT. Dira Baraka Mulia')
            && str_contains($req['messages'][0]['content'], 'Total Shipment: **2**')
            && str_contains($req['messages'][0]['content'], 'M2B-2026-901'));
    }

    public function test_rbac_blocks_director_mode_and_invoice_data_for_operations_staff(): void
    {
        config(['services.apicoid.api_key' => 'test_apicoid_key']);

        $opsStaff = User::factory()->create(['role' => 'staff_operations', 'name' => 'Tasya']);
        $this->actingAs($opsStaff);

        $service = app(\App\Services\MoraAiCopilotService::class);
        $allowed = $service->allowedModesFor($opsStaff);
        $this->assertArrayNotHasKey('director', $allowed);

        Http::fake([
            'https://use.api.co.id/ai/v1/chat/completions' => Http::response([
                'model'   => 'netra-deepseek-v4.1-flash',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Baik, saya bantu operasionalnya.']]],
            ], 200),
        ]);

        // Even if ops staff tries to force director mode & ask about invoices, mode downgrades to expert and invoice data is NOT injected
        Livewire::test(MoraAiCopilot::class)
            ->call('toggleOpen')
            ->call('setMode', 'director')
            ->set('prompt', 'Sebutkan semua invoice belum lunas dan piutang')
            ->call('send')
            ->assertSet('mode', 'expert');

        Http::assertSent(fn ($req) => !str_contains($req['messages'][0]['content'], 'Invoice Belum Lunas:'));
    }

    public function test_staff_model_is_locked_and_pasted_image_and_exports_work(): void
    {
        config(['services.apicoid.api_key' => 'test_apicoid_key']);

        Http::fake([
            'https://use.api.co.id/ai/v1/chat/completions' => Http::response([
                'model'   => 'netra-deepseek-v4.1-flash',
                'choices' => [[
                    'message' => [
                        'role'    => 'assistant',
                        'content' => "| Komponen | Nilai |\n|---|---|\n| Bea Masuk | Rp 1.000.000 |\n| PPN Impor | Rp 1.100.000 |",
                    ],
                ]],
            ], 200),
        ]);

        $staff = User::factory()->create(['role' => 'staff_operations', 'name' => 'Tasya']);
        $otherStaff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Nurul']);
        $this->actingAs($staff);

        Livewire::test(MoraAiCopilot::class)
            ->call('toggleOpen')
            ->set('model', 'kimi-k3') // Staf coba paksa model mahal -> harus tetap dikunci ke flash!
            ->set('pastedImageData', 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
            ->set('pastedImageName', 'BL_Scan.png')
            ->set('prompt', 'Cek dokumen ini')
            ->call('send')
            ->assertHasNoErrors();

        Http::assertSent(fn ($req) => $req['model'] === 'netra-deepseek-v4.1-flash'
            && is_array($req['messages'][1]['content'])
            && ($req['messages'][1]['content'][1]['type'] ?? '') === 'image_url');

        $assistantMsg = \App\Models\MoraAiMessage::where('role', 'assistant')->latest('id')->firstOrFail();

        // Pemilik percakapan bisa export PDF, Word, Excel
        $this->actingAs($staff)->get("/admin/mora-ai/export/{$assistantMsg->id}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($staff)->get("/admin/mora-ai/export/{$assistantMsg->id}/word")
            ->assertOk()
            ->assertHeader('content-type', 'application/msword; charset=UTF-8');
        $this->actingAs($staff)->get("/admin/mora-ai/export/{$assistantMsg->id}/excel")
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Staf lain tidak boleh download riwayat AI milik Tasya (403)
        $this->actingAs($otherStaff)->get("/admin/mora-ai/export/{$assistantMsg->id}/pdf")
            ->assertStatus(403);
    }

    public function test_multi_turn_history_sends_latest_user_message_last(): void
    {
        config(['services.apicoid.api_key' => 'test_apicoid_key']);

        Http::fake([
            'https://use.api.co.id/ai/v1/chat/completions' => Http::response([
                'model'   => 'netra-deepseek-v4.1-flash',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Siap, silakan klik tombol PDF di bawah.']]],
            ], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Irwan']);
        $this->actingAs($admin);

        Livewire::test(MoraAiCopilot::class)
            ->call('toggleOpen')
            ->set('prompt', 'Pertanyaan pertama tentang Dira')
            ->call('send')
            ->set('prompt', 'Pertanyaan kedua tentang file PDF penawaran')
            ->call('send');

        // Pastikan pada request ke-2, pesan terakhir yang dikirim ke AI adalah pertanyaan kedua (BUKAN terbalik!)
        $recorded = Http::recorded();
        $secondReqMessages = $recorded[1][0]['messages'];
        $lastMessage = end($secondReqMessages);
        $this->assertSame('user', $lastMessage['role']);
        $this->assertSame('Pertanyaan kedua tentang file PDF penawaran', $lastMessage['content']);
    }
}
