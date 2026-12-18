<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Kategori Biaya Kasir (Fase 1)
    |--------------------------------------------------------------------------
    |
    | Menggantikan keterangan ketik-bebas ("Pembayaran Lift On", "lift on",
    | "LO") dengan pilihan terstruktur, supaya biaya bisa dilaporkan per jenis
    | layanan dan tidak lagi bergantung pada ejaan orang yang menginput.
    |
    | CATATAN: kategori ini BELUM menentukan akun COA. Pemetaan ke akun masih
    | memakai jalur lama (config/accounting.php) sampai pemetaan COA-nya
    | dibereskan di Fase 4. Untuk sekarang kategori hanya direkam.
    |
    | 'talangan' = biaya yang ditalangi atas nama customer (bukan beban M2B).
    | Dipakai nanti untuk memisahkan piutang talangan dari beban sendiri.
    |
    */
    'expense_categories' => [
        'trucking'          => ['label' => 'Trucking & Angkutan Darat', 'talangan' => false],
        'thc'               => ['label' => 'THC / Terminal Handling', 'talangan' => false],
        'lift_on_off'       => ['label' => 'Lift On / Lift Off', 'talangan' => false],
        'storage_demurrage' => ['label' => 'Storage & Demurrage', 'talangan' => true],
        'sp2'               => ['label' => 'SP2 / Penebusan D.O', 'talangan' => true],
        'doc_fee'           => ['label' => 'Doc Fee & Administrasi Dokumen', 'talangan' => false],
        'coo'               => ['label' => 'COO / Sertifikat Asal', 'talangan' => true],
        'karantina'         => ['label' => 'Karantina & Perizinan', 'talangan' => true],
        'bea_masuk_pajak'   => ['label' => 'Bea Masuk & Pajak Impor', 'talangan' => true],
        'pnbp'              => ['label' => 'PNBP & Biaya Kepabeanan', 'talangan' => true],
        'ops_lapangan'      => ['label' => 'Operasional Lapangan', 'talangan' => false],
        'overhead_kantor'   => ['label' => 'Overhead Kantor', 'talangan' => false],
        'lainnya'           => ['label' => 'Lainnya', 'talangan' => false],
    ],

    /*
    |--------------------------------------------------------------------------
    | Deteksi Dugaan Duplikat (Fase 1)
    |--------------------------------------------------------------------------
    |
    | Transaksi dianggap kemungkinan duplikat bila shipment, lawan transaksi,
    | dan nominalnya sama dalam rentang hari berikut. Sifatnya PERINGATAN, bukan
    | larangan — pembayaran kembar yang sah memang ada.
    |
    */
    'duplicate_window_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Bukti Transaksi (Fase 1)
    |--------------------------------------------------------------------------
    |
    | Transaksi tanpa bukti tidak bisa diverifikasi. Accounting masih bisa
    | menyetujui secara pengecualian, tapi wajib menuliskan alasannya dan
    | alasan itu tercatat di jejak aktivitas.
    |
    */
    'require_proof_on_approval' => true,

    /*
    |--------------------------------------------------------------------------
    | Auto-Jurnal Saat Verifikasi Kasir
    |--------------------------------------------------------------------------
    |
    | Jika false, menu Kasir hanya mencatat mutasi kas internal (stay di Kasir)
    | tanpa otomatis membuat Jurnal Umum saat diverifikasi. Penjurnalan otomatis
    | tetap berjalan dari menu Invoicing (savePaymentNew -> processPayment).
    |
    */
    'auto_journal_on_approval' => env('CASHIER_AUTO_JOURNAL', false),

    /*
    |--------------------------------------------------------------------------
    | Wajib Verifikasi Accounting (Maker / Checker)
    |--------------------------------------------------------------------------
    |
    | Jika false, input dari menu Kasir langsung berstatus 'approved' (stay di
    | Kasir tanpa antrian ACC Accounting dan tanpa auto-jurnal). Cocok ketika
    | Accounting menjurnal langsung dari Rekening Koran dan Kasir berfungsi
    | sebagai buku catatan kas internal mandiri.
    |
    */
    'require_approval' => env('CASHIER_REQUIRE_APPROVAL', false),

    /*
    |--------------------------------------------------------------------------
    | Update Status Invoice Saat Input Langsung Kasir
    |--------------------------------------------------------------------------
    |
    | Saat require_approval = false, menjaga agar input kasir tidak otomatis
    | mengubah status Invoice menjadi 'paid' tanpa verifikasi Accounting.
    |
    */
    'update_invoice_on_direct_record' => env('CASHIER_UPDATE_INVOICE_ON_DIRECT', false),

    /*
    |--------------------------------------------------------------------------
    | Auto-Jurnal Jalur Sistem (Invoicing & Job Costing)
    |--------------------------------------------------------------------------
    |
    | Mengatur apakah CashierService::processPayment() yang dipanggil dari
    | InvoiceManager / JobCostingManager otomatis membentuk Jurnal Umum.
    | Default false agar seluruh Jurnal Umum bank bersumber tunggal dari
    | Rekonsiliasi Bank (Rekening Koran) yang dikerjakan Accounting.
    |
    */
    'auto_journal_on_system_payment' => env('CASHIER_SYSTEM_AUTO_JOURNAL', false),

    /*
    |--------------------------------------------------------------------------
    | Tampilkan Menu Kasir (Simple) di Sidebar
    |--------------------------------------------------------------------------
    |
    | Default false: operasional kas harian difokuskan ke menu Kas Kecil
    | (Petty Cash). Route & tabel cash_transactions tetap dipertahankan
    | untuk arsip histori audit, Dashboard, Reports, dan Job Costing.
    |
    */
    'show_in_sidebar' => env('CASHIER_SHOW_IN_SIDEBAR', false),
];
