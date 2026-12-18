<?php

namespace Tests\Feature;

use App\Livewire\Admin\SimpleCashier;
use App\Models\Account;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CashierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CashierStandaloneModeTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kasir = User::factory()->create(['role' => 'cashier']);

        foreach ([
            ['code' => '1103', 'name' => 'Bank Mandiri', 'type' => 'kas_bank'],
            ['code' => '1201', 'name' => 'Piutang Usaha', 'type' => 'piutang'],
            ['code' => '4101', 'name' => 'Pendapatan Jasa', 'type' => 'pendapatan'],
            ['code' => '5101', 'name' => 'Biaya Operasional', 'type' => 'beban_operasional'],
            ['code' => '5199', 'name' => 'Biaya Lain-lain', 'type' => 'beban_lain'],
        ] as $account) {
            Account::firstOrCreate(
                ['code' => $account['code']],
                $account + ['opening_balance' => 0, 'current_balance' => 0]
            );
        }
    }

    public function test_input_kasir_langsung_approved_tanpa_acc_dan_tanpa_auto_jurnal_saat_require_approval_false(): void
    {
        config(['cashier.require_approval' => false]);

        $vendor = Vendor::create([
            'name' => 'PT Vendor Operasional',
            'code' => 'VND-001',
        ]);

        Livewire::actingAs($this->kasir)
            ->test(SimpleCashier::class)
            ->set('transaction_date', '2026-12-15')
            ->set('transaction_type', 'cash_out')
            ->set('counterpart_type', 'vendor')
            ->set('counterpart_id', $vendor->id)
            ->set('cost_category', 'overhead')
            ->set('expense_category', 'overhead_kantor')
            ->set('amount', 350000)
            ->set('description', 'Beli ATK kantor')
            ->call('save')
            ->assertHasNoErrors();

        $tx = CashTransaction::first();
        $this->assertNotNull($tx);
        $this->assertSame(CashTransaction::STATUS_APPROVED, $tx->approval_status);
        $this->assertNull($tx->journal_id);
        $this->assertFalse($tx->is_posted);
        $this->assertSame(0, Journal::count());
    }

    public function test_input_kasir_langsung_tidak_otomatis_melunaskan_invoice_ketika_proteksi_aktif(): void
    {
        config([
            'cashier.require_approval' => false,
            'cashier.update_invoice_on_direct_record' => false,
        ]);

        $customer = Customer::create([
            'company_name' => 'PT Pelanggan Test',
            'customer_code' => 'CUST-002',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-TEST-001',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-12-10',
            'due_date' => '2026-12-20',
            'status' => 'unpaid',
            'subtotal' => 1000000,
            'grand_total' => 1000000,
        ]);

        Livewire::actingAs($this->kasir)
            ->test(SimpleCashier::class)
            ->set('transaction_date', '2026-12-15')
            ->set('transaction_type', 'cash_in')
            ->set('counterpart_type', 'customer')
            ->set('counterpart_id', $customer->id)
            ->set('invoice_id', $invoice->id)
            ->set('amount', 1000000)
            ->set('description', 'Catatan kasir terima transfer')
            ->call('save')
            ->assertHasNoErrors();

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(0, Journal::count());
    }

    public function test_input_kasir_masuk_antrian_pending_jika_require_approval_true(): void
    {
        config(['cashier.require_approval' => true]);

        $vendor = Vendor::create([
            'name' => 'PT Kurir Ekspres',
            'code' => 'VND-002',
        ]);

        Livewire::actingAs($this->kasir)
            ->test(SimpleCashier::class)
            ->set('transaction_date', '2026-12-15')
            ->set('transaction_type', 'cash_out')
            ->set('counterpart_type', 'vendor')
            ->set('counterpart_id', $vendor->id)
            ->set('cost_category', 'overhead')
            ->set('expense_category', 'overhead_kantor')
            ->set('amount', 150000)
            ->set('description', 'Bayar kurir')
            ->call('save')
            ->assertHasNoErrors();

        $tx = CashTransaction::first();
        $this->assertNotNull($tx);
        $this->assertSame(CashTransaction::STATUS_PENDING, $tx->approval_status);
        $this->assertNull($tx->journal_id);
        $this->assertSame(0, Journal::count());
    }

    public function test_process_payment_menghormati_toggle_auto_journal_on_system_payment(): void
    {
        config(['cashier.auto_journal_on_system_payment' => false]);

        $tx = app(CashierService::class)->processPayment([
            'type' => 'out',
            'category' => 'operational_expense',
            'cost_category' => 'overhead',
            'amount' => 500000,
            'transaction_date' => '2026-12-15',
            'description' => 'System payment tanpa auto jurnal',
            'created_by' => $this->kasir->id,
        ]);

        $this->assertSame(CashTransaction::STATUS_APPROVED, $tx->approval_status);
        $this->assertNull($tx->journal_id);
        $this->assertFalse($tx->is_posted);
        $this->assertSame(0, Journal::count());
    }

    public function test_menu_kasir_simple_tersembunyi_di_sidebar_secara_default(): void
    {
        $accounting = User::factory()->create(['role' => 'staff_accounting']);

        $this->actingAs($accounting)
            ->get(route('accounting.journal'))
            ->assertOk()
            ->assertDontSee('Kasir (Simple)');

        config(['cashier.show_in_sidebar' => true]);

        $this->actingAs($accounting)
            ->get(route('accounting.journal'))
            ->assertOk()
            ->assertSee('Kasir (Simple)');
    }
}
