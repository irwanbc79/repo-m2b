<?php

namespace Tests\Feature;

use App\Livewire\Admin\Reports;
use App\Livewire\Admin\ShipmentManagement;
use App\Models\Customer;
use App\Models\Shipment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomsOfficerFilterAndReportTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminAndCustomer(): array
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'roles' => ['admin'],
            'is_active' => true,
        ]);

        $custUser = User::factory()->create([
            'role' => 'customer',
            'roles' => ['customer'],
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-OFF-01',
            'company_name' => 'PT M2B Uji Petugas',
        ]);

        return [$admin, $customer];
    }

    private function makeShipment(Customer $customer, array $overrides = []): Shipment
    {
        $createdAt = $overrides['created_at'] ?? Carbon::create(2026, 6, 15, 10, 0, 0);
        unset($overrides['created_at']);

        $shipment = Shipment::create(array_merge([
            'customer_id' => $customer->id,
            'awb_number' => 'IMP-' . uniqid(),
            'service_type' => 'import',
            'shipment_type' => 'sea',
            'origin' => 'Shanghai',
            'destination' => 'Belawan',
            'commodity' => 'Mesin Industri',
            'status' => 'in_progress',
            'lane_status' => 'green',
            'customs_doc_officer' => null,
            'customs_goods_officer' => null,
        ], $overrides));

        Shipment::where('id', $shipment->id)->update(['created_at' => $createdAt]);

        return $shipment->fresh();
    }

    public function test_shipment_management_filters_by_officer_name_role_and_assignment_status(): void
    {
        [$admin, $customer] = $this->createAdminAndCustomer();

        $sImpRed = $this->makeShipment($customer, [
            'awb_number' => 'IMP-RED-001',
            'service_type' => 'import',
            'lane_status' => 'red',
            'customs_doc_officer' => 'Budi Santoso',
            'customs_goods_officer' => 'Agus Salim',
        ]);

        $sExpGreen = $this->makeShipment($customer, [
            'awb_number' => 'EXP-GRN-002',
            'service_type' => 'export',
            'lane_status' => 'green',
            'customs_doc_officer' => 'Siti Rahma',
            'customs_goods_officer' => null,
        ]);

        $sUnassigned = $this->makeShipment($customer, [
            'awb_number' => 'IMP-UN-003',
            'service_type' => 'import',
            'lane_status' => 'green',
            'customs_doc_officer' => null,
            'customs_goods_officer' => null,
        ]);

        // Filter by specific officer name
        Livewire::actingAs($admin)
            ->test(ShipmentManagement::class)
            ->set('filterOfficer', 'Agus Salim')
            ->assertSee('RED-001')
            ->assertDontSee('GRN-002')
            ->assertDontSee('UN-003');

        // Filter by unassigned
        Livewire::actingAs($admin)
            ->test(ShipmentManagement::class)
            ->set('filterOfficer', '__unassigned__')
            ->assertSee('UN-003')
            ->assertDontSee('RED-001')
            ->assertDontSee('GRN-002');

        // Filter by role PPDE (Export document officer)
        Livewire::actingAs($admin)
            ->test(ShipmentManagement::class)
            ->set('filterOfficerRole', 'ppde')
            ->assertSee('GRN-002')
            ->assertDontSee('RED-001')
            ->assertDontSee('UN-003');

        // Reset filters clears officer filters
        Livewire::actingAs($admin)
            ->test(ShipmentManagement::class)
            ->set('filterOfficer', 'Budi Santoso')
            ->set('filterOfficerRole', 'pfpd')
            ->call('resetFilters')
            ->assertSet('filterOfficer', '')
            ->assertSet('filterOfficerRole', '');
    }

    public function test_reports_officers_tab_aggregates_counts_per_year_role_and_drilldown(): void
    {
        [$admin, $customer] = $this->createAdminAndCustomer();

        // 2026 shipments
        $this->makeShipment($customer, [
            'awb_number' => 'IMP-2026-A',
            'service_type' => 'import',
            'lane_status' => 'red',
            'customs_doc_officer' => 'Budi Santoso',
            'customs_goods_officer' => 'Agus Salim',
            'created_at' => Carbon::create(2026, 3, 10),
        ]);

        $this->makeShipment($customer, [
            'awb_number' => 'IMP-2026-B',
            'service_type' => 'import',
            'lane_status' => 'green',
            'customs_doc_officer' => 'budi santoso', // case-insensitive merge
            'created_at' => Carbon::create(2026, 5, 20),
        ]);

        $this->makeShipment($customer, [
            'awb_number' => 'EXP-2026-C',
            'service_type' => 'export',
            'lane_status' => 'green',
            'customs_doc_officer' => 'Siti Rahma',
            'created_at' => Carbon::create(2026, 7, 11),
        ]);

        // 2025 shipment (should NOT appear when officerYear = 2026)
        $this->makeShipment($customer, [
            'awb_number' => 'IMP-2025-OLD',
            'service_type' => 'import',
            'lane_status' => 'green',
            'customs_doc_officer' => 'Petugas Lama 2025',
            'created_at' => Carbon::create(2025, 8, 12),
        ]);

        $component = Livewire::actingAs($admin)
            ->test(Reports::class, ['activeTab' => 'officers'])
            ->set('officerYear', '2026')
            ->assertSee('Budi Santoso')
            ->assertSee('Siti Rahma')
            ->assertSee('Agus Salim')
            ->assertDontSee('Petugas Lama 2025')
            ->assertSee('2x');

        // Drill-down on Budi Santoso
        $component
            ->call('selectOfficer', 'Budi Santoso')
            ->assertSet('selectedOfficer', 'Budi Santoso')
            ->assertSee('Riwayat Dokumen M2B (2 shipment)')
            ->assertSee('IMP-2026-A')
            ->assertSee('IMP-2026-B');

        // Switch to 2025 -> Petugas Lama 2025 appears
        $component
            ->set('officerYear', '2025')
            ->assertSee('Petugas Lama 2025')
            ->assertDontSee('Budi Santoso');

        // CSV export on officers tab succeeds
        $component
            ->set('officerYear', '2026')
            ->call('exportCSV')
            ->assertFileDownloaded('Laporan_Petugas_BC_Tahun_2026.csv');
    }
}
