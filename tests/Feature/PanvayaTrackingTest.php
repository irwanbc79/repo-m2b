<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shipment;
use App\Services\PanvayaTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PanvayaTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_panvaya_tracks_ocean_container_and_extracts_vessels_route_and_discharge(): void
    {
        config([
            'services.panvaya.base_url' => 'https://api.panvaya.com',
            'services.panvaya.api_key'  => 'pv_test_dummy_123',
        ]);

        $cust = Customer::create(['company_name' => 'PT Jaya Elektrikal Pratama', 'customer_code' => 'JEP-01']);
        $ship = Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'IMP-261218-226',
            'shipment_type' => 'sea',
            'service_type'  => 'import',
            'status'        => 'in_progress',
            'origin'        => 'Shekou',
            'destination'   => 'Belawan',
            'notes'         => 'BL NO. OOLU23436110160 - 1*20"FL / TEXU0023788',
        ]);

        $this->assertSame('TEXU0023788', PanvayaTrackingService::detectContainerFromShipment($ship));
        $this->assertSame('OOLU', PanvayaTrackingService::detectScacFromShipment($ship));

        Http::fake([
            'https://api.panvaya.com/api/v1/track/ocean' => Http::response([
                'data' => [
                    'reference'     => ['number' => 'TEXU0023788', 'type' => 'container'],
                    'shipping_line' => ['scac' => 'OOLU', 'name' => 'Orient Overseas Container Line (OOCL)'],
                    'status'        => 'in_transit',
                    'journey'       => [
                        'port_of_lading'    => ['location_id' => 1, 'actual_departure_at' => '2026-12-05T00:05:00'],
                        'port_of_discharge' => ['location_id' => 3, 'actual_arrival_at' => '2026-12-24T17:51:00'],
                    ],
                    'locations' => [
                        ['id' => 1, 'name' => 'Shekou Pt', 'locode' => 'CNSHK', 'latitude' => 22.476, 'longitude' => 113.886],
                        ['id' => 2, 'name' => 'PSA Corporation Limited, Singapore', 'locode' => null, 'latitude' => null, 'longitude' => null],
                        ['id' => 3, 'name' => 'Belawan, Sumatra', 'locode' => 'IDBLW', 'latitude' => 3.784, 'longitude' => 98.692],
                    ],
                    'transports' => [
                        ['id' => 2, 'mode' => 'vessel', 'name' => 'YM EXCELLENCE', 'imo' => 9496616, 'voyage_number' => '159W', 'flag' => 'LR'],
                        ['id' => 3, 'mode' => 'vessel', 'name' => 'INTEGRA', 'imo' => 9730854, 'voyage_number' => '197W', 'flag' => 'MH'],
                    ],
                    'containers' => [[
                        'number'    => 'TEXU0023788',
                        'equipment' => ['iso_code' => '20FL'],
                        'status'    => 'in_transit',
                        'events'    => [
                            ['id' => 1, 'location_id' => 1, 'event_code' => 'DEPA', 'event_name' => 'Vessel departed', 'event_time' => '2026-12-05T01:02:00', 'actual' => true, 'transport_id' => 2],
                            ['id' => 2, 'location_id' => 3, 'event_code' => 'DISC', 'event_name' => 'Discharged from vessel', 'event_time' => '2026-12-24T17:51:00', 'actual' => true, 'transport_id' => 3],
                        ],
                    ]],
                ],
            ], 200),
        ]);

        $res = app(PanvayaTrackingService::class)->trackOceanContainer($ship, 'TEXU0023788', 'OOLU');
        $this->assertTrue($res['ok']);

        $ship->refresh();
        $this->assertSame('TEXU0023788', $ship->tracking_container_no);
        $this->assertSame('OOLU', $ship->tracking_carrier_scac);
        $this->assertSame('20FL', $ship->tracking_equipment);
        $this->assertSame('INTEGRA', $ship->tracking_vessel_name);
        $this->assertSame('197W', $ship->tracking_voyage_no);
        $this->assertNotNull($ship->tracking_discharged_at);
        $this->assertStringContainsString('DISCHARGED', $ship->tracking_status);
        $this->assertCount(3, $ship->tracking_payload['map_points']);
        $this->assertCount(2, $ship->tracking_payload['events']);
        $this->assertSame('discharged', $ship->tracking_payload['_alert']['kind'] ?? null);
    }

    public function test_panvaya_guardrails_block_duplicates_mismatched_container_cooldown_and_completed(): void
    {
        $cust = Customer::create(['company_name' => 'PT Uji Guardrail', 'customer_code' => 'GRD-01']);
        Shipment::create([
            'customer_id'           => $cust->id,
            'awb_number'            => 'IMP-OWNER-001',
            'shipment_type'         => 'sea',
            'service_type'          => 'import',
            'status'                => 'in_progress',
            'origin'                => 'Shekou',
            'destination'           => 'Belawan',
            'tracking_container_no' => 'TEXU0023788',
        ]);

        $other = Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'IMP-OTHER-002',
            'shipment_type' => 'sea',
            'service_type'  => 'import',
            'status'        => 'in_progress',
            'origin'        => 'Shanghai',
            'destination'   => 'Belawan',
            'notes'         => 'Container: MSKU1234567',
        ]);

        $svc = app(PanvayaTrackingService::class);

        // 1. Duplikat kontainer dari shipment lain -> ditolak
        $dup = $svc->validateBeforeTrack($other, 'TEXU0023788', false);
        $this->assertFalse($dup['ok']);
        $this->assertStringContainsString('IMP-OWNER-001', $dup['message']);

        // 2. Kontainer tidak cocok dengan catatan shipment -> ditolak untuk staf biasa
        $mismatch = $svc->validateBeforeTrack($other, 'OOLU9999999', false);
        $this->assertFalse($mismatch['ok']);
        $this->assertStringContainsString('MSKU1234567', $mismatch['message']);

        // 3. Cooldown 6 jam aktif -> ditolak untuk staf biasa, boleh untuk Admin/Direktur
        $other->update(['tracking_last_synced_at' => now()->subHour()]);
        $cool = $svc->validateBeforeTrack($other, 'MSKU1234567', false);
        $this->assertFalse($cool['ok']);
        $this->assertTrue($svc->validateBeforeTrack($other, 'MSKU1234567', true)['ok']);

        // 4. Shipment completed -> selalu ditolak (auto-stop)
        $other->update(['status' => 'completed']);
        $done = $svc->validateBeforeTrack($other, 'MSKU1234567', true);
        $this->assertFalse($done['ok']);
    }

    public function test_panvaya_tracks_air_mawb_and_detects_arrival_at_kualanamu(): void
    {
        config([
            'services.panvaya.base_url' => 'https://api.panvaya.com',
            'services.panvaya.api_key'  => 'pv_test_air_123',
        ]);

        $cust = Customer::create(['company_name' => 'PT Dira Baraka Mulia', 'customer_code' => 'DBM-01']);
        $air = Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'IMP-261209-294',
            'shipment_type' => 'air',
            'service_type'  => 'import',
            'status'        => 'in_progress',
            'origin'        => 'Malaysia',
            'destination'   => 'Kualanamu',
            'notes'         => 'MAWB 232-84910234',
        ]);

        $this->assertSame('232-84910234', PanvayaTrackingService::detectMawbFromShipment($air));

        Http::fake([
            'https://api.panvaya.com/api/v1/track/air' => Http::response([
                'data' => [
                    'airline'     => ['iata' => 'MH', 'name' => 'Malaysia Airlines Cargo'],
                    'status'      => 'arrived',
                    'origin'      => ['iata' => 'KUL'],
                    'destination' => ['iata' => 'KNO'],
                    'pieces'      => 14,
                    'weight'      => 420,
                    'flights'     => [['flight_number' => 'MH 860', 'origin' => 'KUL -> KNO']],
                    'events'      => [
                        ['event_code' => 'DEP', 'event_name' => 'Flight Departed', 'airport_code' => 'KUL', 'event_time' => '2026-12-09T13:30:00', 'actual' => true],
                        ['event_code' => 'ARR', 'event_name' => 'Flight Arrived', 'airport_code' => 'KNO', 'event_time' => '2026-12-09T14:25:00', 'actual' => true],
                    ],
                ],
            ], 200),
        ]);

        $res = app(PanvayaTrackingService::class)->trackAirWaybill($air, '23284910234', false);
        $this->assertTrue($res['ok']);

        $air->refresh();
        $this->assertSame('232-84910234', $air->tracking_container_no);
        $this->assertSame('air', $air->tracking_payload['mode']);
        $this->assertSame('14 Koli · 420 kg', $air->tracking_equipment);
        $this->assertCount(2, $air->tracking_payload['map_points']);
        $this->assertSame('arrived', $air->tracking_payload['_alert']['kind'] ?? null);
    }
}
