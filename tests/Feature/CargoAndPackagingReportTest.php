<?php

namespace Tests\Feature;

use App\Livewire\Admin\Reports;
use App\Models\Customer;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CargoAndPackagingReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Kolom produksi yang belum ada di migration awal SQLite test
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'container_mode')) {
                $table->string('container_mode')->nullable();
            }
            if (!Schema::hasColumn('shipments', 'container_info')) {
                $table->string('container_info')->nullable();
            }
            if (!Schema::hasColumn('shipments', 'package_type')) {
                $table->string('package_type')->nullable();
            }
        });
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_normalisasi_jenis_kemasan_menggabungkan_variasi_ejaan(): void
    {
        $this->assertSame('Carton', Reports::normalizePackageType('ctn'));
        $this->assertSame('Carton', Reports::normalizePackageType('CTNS'));
        $this->assertSame('Carton', Reports::normalizePackageType('Kardus'));
        $this->assertSame('Pallet', Reports::normalizePackageType('plt'));
        $this->assertSame('Bag / Karung', Reports::normalizePackageType('karung'));
        $this->assertSame('Belum Diisi', Reports::normalizePackageType(''));
        $this->assertSame('Belum Diisi', Reports::normalizePackageType(null));
    }

    public function test_tab_barang_dan_kemasan_menghitung_kpi_komoditas_kemasan_dan_drilldown(): void
    {
        $admin = $this->admin();
        $customer = Customer::create([
            'company_name' => 'PT Rempah Nusantara',
            'customer_code' => 'CUST-CG-01',
        ]);

        Shipment::create([
            'customer_id' => $customer->id,
            'awb_number' => 'BL-CG-001',
            'service_type' => 'export',
            'shipment_type' => 'sea',
            'container_mode' => 'FCL',
            'container_info' => '2x40HC',
            'status' => 'completed',
            'lane_status' => 'green',
            'origin' => 'Belawan',
            'destination' => 'Port Klang',
            'commodity' => 'Kopi Arabika',
            'hs_code' => '0901.11.10',
            'package_type' => 'ctn',
            'pieces' => 200,
            'weight' => 4000,
            'volume' => 12.5,
        ]);

        Shipment::create([
            'customer_id' => $customer->id,
            'awb_number' => 'BL-CG-002',
            'service_type' => 'import',
            'shipment_type' => 'sea',
            'container_mode' => 'LCL',
            'status' => 'in_progress',
            'lane_status' => 'red',
            'origin' => 'Shanghai',
            'destination' => 'Belawan',
            'commodity' => 'Mesin Pengemas',
            'hs_code' => '8422.40.00',
            'package_type' => 'Cartons',
            'pieces' => 10,
            'weight' => 1500,
            'volume' => 6.0,
        ]);

        // Shipment batal tidak boleh ikut terhitung
        Shipment::create([
            'customer_id' => $customer->id,
            'awb_number' => 'BL-CG-CANCEL',
            'service_type' => 'import',
            'shipment_type' => 'sea',
            'status' => 'cancelled',
            'origin' => 'Singapore',
            'destination' => 'Belawan',
            'commodity' => 'Barang Batal',
            'hs_code' => '9999.00.00',
            'package_type' => 'Drum',
            'pieces' => 999,
            'weight' => 9999,
            'volume' => 99,
        ]);

        Livewire::actingAs($admin)
            ->test(Reports::class)
            ->call('setTab', 'cargo')
            ->assertOk()
            ->assertSee('Kopi Arabika')
            ->assertSee('Mesin Pengemas')
            ->assertDontSee('Barang Batal')
            ->assertSee('Bab 09')
            ->assertSee('Bab 84')
            ->assertSee('40HC: 2 unit')
            ->assertSee('Carton')
            ->assertSee('2 shipment (100%)')
            ->set('cargoLane', 'red')
            ->assertSee('Mesin Pengemas')
            ->assertDontSee('Kopi Arabika')
            ->call('resetCargoFilters')
            ->call('selectCargoDrilldown', 'commodity', 'kopi arabika')
            ->assertSee('BL-CG-001')
            ->assertDontSee('BL-CG-002');
    }

    public function test_export_csv_tab_cargo_berhasil(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(Reports::class)
            ->call('setTab', 'cargo')
            ->call('exportCSV')
            ->assertFileDownloaded();
    }
}
