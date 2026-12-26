<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shipment;
use App\Services\CeisaBridgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CeisaBridgeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_can_pull_ceisa_status_and_map_lane(): void
    {
        config([
            'services.ceisa_bridge.base_url' => 'https://ceisa.m2b.co.id',
            'services.ceisa_bridge.secret'   => 'test_bridge_secret_123',
        ]);

        $cust = Customer::create(['company_name' => 'PT Test Importir', 'customer_code' => 'TST-01']);
        $ship = Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'M2B-CEISA-001',
            'shipment_type' => 'import',
            'service_type'  => 'sea',
            'status'        => 'in_progress',
            'origin'        => 'Shanghai',
            'destination'   => 'Belawan',
        ]);

        Http::fake([
            'https://ceisa.m2b.co.id/api/bridge/documents/000020MOT83720261218000053*' => Http::response([
                'status' => 'ok',
                'data'   => [
                    'doc_type'     => 'BC20',
                    'nomor_aju'    => '000020MOT83720261218000053',
                    'nomor_daftar' => '039119',
                    'status'       => 'sppb',
                    'status_label' => 'SPPB',
                    'jalur'        => 'hijau',
                ],
            ], 200),
        ]);

        $res = app(CeisaBridgeService::class)->pullByNomorAju($ship, '000020MOT83720261218000053', true);
        $this->assertTrue($res['ok']);

        $ship->refresh();
        $this->assertSame('000020MOT83720261218000053', $ship->ceisa_nomor_aju);
        $this->assertSame('BC20', $ship->ceisa_doc_type);
        $this->assertSame('039119', $ship->ceisa_nomor_daftar);
        $this->assertSame('SPPB', $ship->ceisa_status);
        $this->assertSame('green', $ship->lane_status);
    }

    public function test_ceisa_webhook_push_verifies_hmac_and_updates_matching_shipment(): void
    {
        config(['services.ceisa_bridge.secret' => 'test_bridge_secret_123']);

        $cust = Customer::create(['company_name' => 'PT Test Importir 2', 'customer_code' => 'TST-02']);
        $ship = Shipment::create([
            'customer_id'     => $cust->id,
            'awb_number'      => 'M2B-CEISA-002',
            'shipment_type'   => 'import',
            'service_type'    => 'sea',
            'status'          => 'in_progress',
            'origin'          => 'Ningbo',
            'destination'     => 'Belawan',
            'ceisa_nomor_aju' => '000020MOT83720261218000099',
        ]);

        $body = json_encode([
            'doc_type'     => 'BC20',
            'nomor_aju'    => '000020MOT83720261218000099',
            'nomor_daftar' => '041200',
            'status'       => 'spjm',
            'status_label' => 'SPJM - Jalur Merah',
            'jalur'        => 'merah',
        ]);

        // Tanpa signature valid -> 403
        $this->call('POST', '/api/webhooks/ceisa-bridge', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(403);

        // Dengan HMAC-SHA256 valid -> 200 & update lane_status = red
        $sig = 'sha256=' . hash_hmac('sha256', $body, 'test_bridge_secret_123');
        $this->call('POST', '/api/webhooks/ceisa-bridge', [], [], [], [
            'CONTENT_TYPE'                 => 'application/json',
            'HTTP_X_M2B_BRIDGE_SIGNATURE'  => $sig,
        ], $body)->assertOk()->assertJson(['status' => 'ok', 'matched' => true, 'shipment_id' => $ship->id]);

        $ship->refresh();
        $this->assertSame('red', $ship->lane_status);
        $this->assertSame('041200', $ship->ceisa_nomor_daftar);
        $this->assertSame('SPJM - Jalur Merah', $ship->ceisa_status);
    }
}
