<?php

namespace Tests\Feature;

use App\Livewire\Admin\Accounting\JournalEntry;
use App\Models\Account;
use App\Models\Journal;
use App\Models\JournalItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class JournalEntryDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $staffAccounting;
    private User $otherStaff;
    private Account $cashAccount;
    private Account $expenseAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staffAccounting = User::factory()->create([
            'role' => 'staff_accounting',
            'roles' => ['staff_accounting'],
        ]);

        $this->otherStaff = User::factory()->create([
            'role' => 'staff',
            'roles' => ['staff'],
        ]);

        $this->cashAccount = $this->makeAccount([
            'code' => '1101',
            'name' => 'Kas Operasional',
            'type' => 'kas_bank',
            'current_balance' => 1000000,
            'is_active' => true,
        ]);

        $this->expenseAccount = $this->makeAccount([
            'code' => '5101',
            'name' => 'Beban Operasional',
            'type' => 'beban_operasional',
            'current_balance' => 0,
            'is_active' => true,
        ]);
    }

    public function test_staff_accounting_can_create_and_delete_journal_entry(): void
    {
        $this->actingAs($this->staffAccounting);

        // 1. Create a journal entry
        Livewire::test(JournalEntry::class)
            ->set('transaction_date', '2026-08-26')
            ->set('description', 'Beli Perlengkapan Kantor')
            ->set('reference_no', 'MEMO-001')
            ->set('items', [
                ['account_id' => $this->expenseAccount->id, 'debit' => 250000, 'credit' => 0],
                ['account_id' => $this->cashAccount->id, 'debit' => 0, 'credit' => 250000],
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Jurnal berhasil disimpan');

        $journal = Journal::where('reference_no', 'MEMO-001')->first();
        $this->assertNotNull($journal);
        $this->assertEquals('posted', $journal->status);

        // Check balances after save
        $this->assertEquals(750000, $this->cashAccount->fresh()->current_balance);
        $this->assertEquals(250000, $this->expenseAccount->fresh()->current_balance);

        // 2. Staff accounting can delete the posted journal entry
        Livewire::test(JournalEntry::class)
            ->call('delete', $journal->id)
            ->assertSee('Jurnal Entry dan keterkaitan data berhasil dihapus');

        // Verify journal deleted from DB
        $this->assertDatabaseMissing('journals', ['id' => $journal->id]);
        $this->assertDatabaseMissing('journal_items', ['journal_id' => $journal->id]);

        // Verify account balances rolled back accurately
        $this->assertEquals(1000000, $this->cashAccount->fresh()->current_balance);
        $this->assertEquals(0, $this->expenseAccount->fresh()->current_balance);
    }

    public function test_accounting_can_delete_approved_cashier_journal_and_keep_cash_transaction_intact(): void
    {
        $journal = Journal::create([
            'journal_number' => 'JV-TEST-CAS-01',
            'transaction_date' => '2026-12-01',
            'description' => 'Pembayaran Kasir Terlanjur Terjurnal',
            'status' => 'posted',
            'created_by' => $this->staffAccounting->id,
        ]);

        JournalItem::create([
            'journal_id' => $journal->id,
            'account_id' => $this->expenseAccount->id,
            'debit' => 300000,
            'credit' => 0,
        ]);
        JournalItem::create([
            'journal_id' => $journal->id,
            'account_id' => $this->cashAccount->id,
            'debit' => 0,
            'credit' => 300000,
        ]);

        $this->expenseAccount->update(['current_balance' => 300000]);
        $this->cashAccount->update(['current_balance' => 700000]);

        $cashTx = \App\Models\CashTransaction::create([
            'transaction_date' => '2026-12-01',
            'type' => 'out',
            'amount' => 300000,
            'account_id' => $this->expenseAccount->id,
            'counter_account_id' => $this->cashAccount->id,
            'description' => 'Biaya operasional kasir',
            'journal_id' => $journal->id,
            'is_posted' => true,
            'posted_at' => now(),
            'approval_status' => \App\Models\CashTransaction::STATUS_APPROVED,
            'approved_by' => $this->staffAccounting->id,
            'approved_at' => now(),
            'created_by' => $this->otherStaff->id,
        ]);

        Livewire::actingAs($this->staffAccounting)
            ->test(JournalEntry::class)
            ->call('delete', $journal->id)
            ->assertSee('Jurnal Entry dan keterkaitan data berhasil dihapus');

        // Jurnal & items terhapus, saldo kembali
        $this->assertDatabaseMissing('journals', ['id' => $journal->id]);
        $this->assertDatabaseMissing('journal_items', ['journal_id' => $journal->id]);
        $this->assertEquals(1000000, $this->cashAccount->fresh()->current_balance);
        $this->assertEquals(0, $this->expenseAccount->fresh()->current_balance);

        // Opsi A: Transaksi di menu Kasir TETAP ADA & hanya dilepas link jurnalnya
        $cashTx->refresh();
        $this->assertNull($cashTx->journal_id);
        $this->assertFalse((bool) $cashTx->is_posted);
        $this->assertTrue($cashTx->isApproved());
    }
}
