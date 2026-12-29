<?php

namespace App\Livewire\Admin\Accounting;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Journal;
use App\Models\Account;
use App\Models\JournalItem;
use App\Support\MoneyFormat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class JournalEntry extends Component
{
    use WithPagination;

    public $search = '';
    public $dateFrom = '';
    public $dateTo = '';
    public $sortField = 'transaction_date';
    public $sortDirection = 'desc';

    public $isModalOpen = false;
    public $isEditing = false;
    public $editingId = null;

    // Form Data
    public $transaction_date;
    public $description;
    public $reference_no;
    
    // Dynamic Items
    public $items = []; 
    public $totalDebit = 0;
    public $totalCredit = 0;

    public function canAccess(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'staff_accounting', 'finance', 'auditor', 'konsultan_pajak']) ||
            $user->hasPermission('cashier.journal') ||
            $user->hasPermission('accounting.input') ||
            $user->hasPermission('accounting.view')
        );
    }

    public function canManage(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'staff_accounting', 'finance']) ||
            $user->hasPermission('cashier.journal') ||
            $user->hasPermission('accounting.input')
        );
    }

    public function mount()
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke jurnal umum.');

        $this->transaction_date = date('Y-m-d');
        $this->resetItems();
    }

    public function updatingSearch() { $this->resetPage(); }
    public function updatingDateFrom() { $this->resetPage(); }
    public function updatingDateTo() { $this->resetPage(); }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'desc';
        }
        $this->resetPage();
    }

    public function resetFilter()
    {
        $this->reset(['search', 'dateFrom', 'dateTo']);
        $this->sortField = 'transaction_date';
        $this->sortDirection = 'desc';
        $this->resetPage();
    }

    public function render()
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke jurnal umum.');

        $query = Journal::with(['items.account', 'creator']);

        if (!empty($this->search)) {
            $s = trim($this->search);
            $query->where(function ($q) use ($s) {
                $q->where('journal_number', 'like', '%' . $s . '%')
                  ->orWhere('description', 'like', '%' . $s . '%')
                  ->orWhere('reference_no', 'like', '%' . $s . '%');
            });
        }

        if (!empty($this->dateFrom)) {
            $query->whereDate('transaction_date', '>=', $this->dateFrom);
        }
        if (!empty($this->dateTo)) {
            $query->whereDate('transaction_date', '<=', $this->dateTo);
        }

        // Urutkan BERDASARKAN TANGGAL TRANSAKSI secara konsisten
        $journals = $query->orderBy($this->sortField, $this->sortDirection)
            ->orderBy('id', $this->sortDirection)
            ->paginate(25);

        // Hanya akun aktif yang bisa dipilih; laporan tetap menampilkan semua.
        $accounts = Account::aktif()->orderBy('code')->get();

        return view('livewire.admin.accounting.journal-entry', [
            'journals' => $journals,
            'accounts' => $accounts
        ])->layout('layouts.admin');
    }

    // --- LOGIC FORM ---

    public function create()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki hak untuk membuat jurnal umum.');
        $this->resetInput();
        $this->isEditing = false;
        $this->editingId = null;
        $this->isModalOpen = true;
    }

    public function edit($id)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki hak untuk mengubah jurnal umum.');

        $journal = Journal::with('items')->findOrFail($id);

        $user = Auth::user();
        $isAccountingOrAdmin = $user->hasRole(['admin', 'super_admin', 'director', 'manager', 'finance', 'staff_accounting'])
            || $user->hasPermission('cashier.*')
            || $user->hasPermission('cashier.journal');

        if (!$isAccountingOrAdmin && $journal->created_by !== $user->id) {
            session()->flash('error', 'Anda hanya bisa mengedit jurnal yang Anda buat sendiri.');
            return;
        }

        $this->editingId = $journal->id;
        $this->isEditing = true;
        $this->transaction_date = $journal->transaction_date ? $journal->transaction_date->format('Y-m-d') : date('Y-m-d');
        $this->description = $journal->description;
        $this->reference_no = $journal->reference_no;

        $this->items = [];
        foreach ($journal->items as $item) {
            $this->items[] = [
                'account_id' => $item->account_id,
                'debit' => MoneyFormat::formatInput($item->debit),
                'credit' => MoneyFormat::formatInput($item->credit),
            ];
        }

        if (count($this->items) < 2) {
            $this->items[] = ['account_id' => '', 'debit' => 0, 'credit' => 0];
        }

        $this->calculateTotal();
        $this->isModalOpen = true;
    }

    public function addItem()
    {
        $this->items[] = ['account_id' => '', 'debit' => 0, 'credit' => 0];
    }

    public function removeItem($index)
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->calculateTotal();
    }

    public function calculateTotal()
    {
        $this->totalDebit = 0.0;
        $this->totalCredit = 0.0;

        foreach ($this->items as $item) {
            $this->totalDebit += MoneyFormat::parse($item['debit'] ?? 0);
            $this->totalCredit += MoneyFormat::parse($item['credit'] ?? 0);
        }

        $this->totalDebit = round($this->totalDebit, 2);
        $this->totalCredit = round($this->totalCredit, 2);
    }

    public function updatedItems() { $this->calculateTotal(); }

    public function save()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki hak untuk menyimpan jurnal umum.');

        $this->validate([
            'transaction_date' => 'required|date',
            'description' => 'required|string',
            'items' => 'required|array|min:2',
            'items.*.account_id' => 'required',
        ], [
            'items.*.account_id.required' => 'Semua baris harus memiliki Akun yang dipilih.',
        ]);

        $this->calculateTotal();

        // Validasi Balance (presisi 2 desimal, toleransi pembulatan floating point 0.009)
        if (abs($this->totalDebit - $this->totalCredit) > 0.009) {
            $this->addError('balance', 'JURNAL TIDAK BALANCE! Selisih: Rp ' . MoneyFormat::format($this->totalDebit - $this->totalCredit));
            return;
        }

        if ($this->totalDebit <= 0) {
            $this->addError('balance', 'Nominal transaksi tidak boleh nol.');
            return;
        }

        DB::transaction(function () {
            // 1. Handle Edit Mode (Rollback Saldo Lama Dulu)
            if ($this->isEditing) {
                $journal = Journal::find($this->editingId);
                
                foreach($journal->items as $oldItem) {
                    $acc = Account::find($oldItem->account_id);
                    if($acc) {
                        $isDebitNormal = in_array($acc->type, ['kas_bank', 'piutang', 'persediaan', 'aset_lancar_lain', 'aset_tetap', 'beban_pokok', 'beban_operasional', 'beban_lain']);
                        if ($isDebitNormal) {
                             $acc->current_balance -= $oldItem->debit;
                             $acc->current_balance += $oldItem->credit;
                        } else {
                             $acc->current_balance += $oldItem->debit;
                             $acc->current_balance -= $oldItem->credit;
                        }
                        $acc->save();
                    }
                }

                $journal->update([
                    'transaction_date' => $this->transaction_date,
                    'description' => $this->description,
                    'reference_no' => $this->reference_no,
                ]);
                $journal->items()->delete();
                $journalId = $journal->id;
            } else {
                // 2. Create New Journal dengan nomor urut aman anti-duplikat
                $prefix = 'JR-' . date('ym') . '-';
                $lastJournal = Journal::where('journal_number', 'like', $prefix . '%')
                    ->orderByDesc('journal_number')
                    ->value('journal_number');

                $sequence = 1;
                if ($lastJournal && preg_match('/' . preg_quote($prefix, '/') . '(\d+)/', $lastJournal, $matches)) {
                    $sequence = (int) $matches[1] + 1;
                }

                $journalNumber = $prefix . str_pad($sequence, 4, '0', STR_PAD_LEFT);
                while (Journal::where('journal_number', $journalNumber)->exists()) {
                    $sequence++;
                    $journalNumber = $prefix . str_pad($sequence, 4, '0', STR_PAD_LEFT);
                }

                $journal = Journal::create([
                    'journal_number' => $journalNumber,
                    'transaction_date' => $this->transaction_date,
                    'description' => $this->description,
                    'reference_no' => $this->reference_no,
                    'created_by' => Auth::id(),
                    'status' => 'posted'
                ]);
                $journalId = $journal->id;
            }

            // 3. Simpan Detail Baru & Update Saldo Akun
            foreach ($this->items as $item) {
                $debitVal = MoneyFormat::parse($item['debit'] ?? 0);
                $creditVal = MoneyFormat::parse($item['credit'] ?? 0);

                JournalItem::create([
                    'journal_id' => $journalId,
                    'account_id' => $item['account_id'],
                    'debit' => $debitVal,
                    'credit' => $creditVal,
                ]);
                
                $acc = Account::find($item['account_id']);
                if($acc) {
                    $isDebitNormal = in_array($acc->type, ['kas_bank', 'piutang', 'persediaan', 'aset_lancar_lain', 'aset_tetap', 'beban_pokok', 'beban_operasional', 'beban_lain']);
                    
                    if ($isDebitNormal) {
                        $acc->current_balance = round((float) $acc->current_balance + $debitVal - $creditVal, 2);
                    } else {
                        $acc->current_balance = round((float) $acc->current_balance - $debitVal + $creditVal, 2);
                    }
                    $acc->save();
                }
            }
        });

        $logRef = $this->reference_no ?: ($this->isEditing ? (Journal::find($this->editingId)?->journal_number ?? 'JR-'.$this->editingId) : ($journalNumber ?? 'New Journal'));
        \App\Models\ActivityLog::record('Accounting', $this->isEditing ? 'UPDATE_JOURNAL' : 'CREATE_JOURNAL', $logRef, "Jurnal umum: {$this->description} (Total: Rp " . MoneyFormat::format($this->totalDebit) . ")");

        session()->flash('message', 'Jurnal berhasil disimpan & Saldo diperbarui!');
        $this->closeModal();
    }

    /**
     * FIX DELETE: Mendukung pengecekan status kasir dan rollback saldo.
     */
    public function delete($id)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki hak untuk menghapus jurnal umum.');

        try {
            DB::transaction(function () use ($id) {
                $journal = Journal::findOrFail($id);

                // === ROLE-BASED PERMISSION CHECK ===
                $user = Auth::user();
                $isAccountingOrAdmin = $user->hasRole(['admin', 'super_admin', 'director', 'manager', 'finance', 'staff_accounting'])
                    || $user->hasPermission('cashier.*')
                    || $user->hasPermission('cashier.journal');

                // Jika bukan admin / finance / accounting, hanya bisa menghapus jurnal yang dibuat sendiri
                if (!$isAccountingOrAdmin && $journal->created_by !== $user->id) {
                    throw new \Exception("Anda hanya bisa menghapus jurnal yang Anda buat sendiri.");
                }

                // 1. CEK RELASI KE KASIR (OPSI A — Aman untuk Audit)
                $detachedFromCashier = false;
                if (method_exists($journal, 'cashTransactions') && $journal->cashTransactions()->exists()) {
                    $linkedTransaction = $journal->cashTransactions()->first();

                    if ($linkedTransaction->isApproved() && !$isAccountingOrAdmin) {
                        throw new \Exception("Gagal Hapus: Jurnal ini milik transaksi Kasir yang sudah diverifikasi accounting. Hanya Accounting/Manager yang dapat menghapusnya.");
                    }

                    // Lepas keterkaitan jurnal dari transaksi kasir agar histori di menu Kasir
                    // tetap aman (tidak ikut terhapus) saat jurnal dibersihkan.
                    $journal->cashTransactions()->update([
                        'journal_id' => null,
                        'is_posted'  => false,
                        'posted_at'  => null,
                    ]);
                    $detachedFromCashier = true;
                }

                // 2. ROLLBACK SALDO AKUN
                // Sebelum jurnal dihapus, kita harus kembalikan saldo akun ke posisi awal
                foreach ($journal->items as $item) {
                    $acc = Account::find($item->account_id);
                    if ($acc) {
                        $isDebitNormal = in_array($acc->type, ['kas_bank', 'piutang', 'persediaan', 'aset_lancar_lain', 'aset_tetap', 'beban_pokok', 'beban_operasional', 'beban_lain']);
                        
                        if ($isDebitNormal) {
                            $acc->current_balance -= $item->debit;
                            $acc->current_balance += $item->credit;
                        } else {
                            $acc->current_balance += $item->debit;
                            $acc->current_balance -= $item->credit;
                        }
                        $acc->save();
                    }
                }

                // Log sebelum hapus
                $detachNote = $detachedFromCashier ? ' [Dilepas dari transaksi Kasir; catatan Kasir tetap dipertahankan]' : '';
                \App\Models\ActivityLog::record('Accounting', 'DELETE_JOURNAL', $journal->journal_number, "Hapus jurnal {$journal->journal_number}: {$journal->description} (Rp " . number_format($journal->items->sum('debit'), 0, ',', '.') . "){$detachNote}");

                // 3. HAPUS DATA JURNAL
                $journal->items()->delete(); 
                $journal->delete();
            });

            session()->flash('message', 'Jurnal Entry dan keterkaitan data berhasil dihapus. Saldo akun telah disesuaikan.');

        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == "23000") {
                session()->flash('error', 'Gagal Hapus: Data digunakan oleh modul lain yang tidak terdeteksi.');
            } else {
                session()->flash('error', 'Database Error: ' . $e->getMessage());
            }
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
        $this->isEditing = false;
        $this->editingId = null;
    }
    
    private function resetInput()
    {
        $this->transaction_date = date('Y-m-d');
        $this->description = '';
        $this->reference_no = '';
        $this->isEditing = false;
        $this->editingId = null;
        $this->resetItems();
    }

    private function resetItems()
    {
        $this->items = [
            ['account_id' => '', 'debit' => 0, 'credit' => 0],
            ['account_id' => '', 'debit' => 0, 'credit' => 0]
        ];
        $this->calculateTotal();
    }
}