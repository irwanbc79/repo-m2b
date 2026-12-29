<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
| Laravel 12 – Semua command & scheduler didefinisikan di sini
*/

// Command default Laravel
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// =====================
// SCHEDULER PRODUCTION
// =====================

// 1. Fetch Kurs Pajak – Setiap hari jam 08:00 WIB
Schedule::command('kurs:fetch-pajak')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta');

// 2. Backup ke Backblaze – Setiap hari jam 02:00 WIB
Schedule::command('backup:drive')
    ->dailyAt('02:00')
    ->timezone('Asia/Jakarta');

// 2b. Backup database lokal – Setiap hari jam 02:15 WIB (tanpa ganggu flow)
Schedule::command('backup:database')
    ->dailyAt('02:15')
    ->timezone('Asia/Jakarta');

// 3. Clear cache – Seminggu sekali (opsional)
Schedule::command('cache:clear')
    ->weekly()
    ->timezone('Asia/Jakarta');

// 4. Cleanup Email Attachment (TTL) – Setiap hari jam 02:30 WIB
Schedule::command('email:cleanup')
    ->dailyAt('02:30')
    ->timezone('Asia/Jakarta');

// 5. Integritas pembukuan – Setiap hari jam 07:00 WIB
// Deteksi dini payment/job cost yang gagal buat CashTransaction+jurnal
// (bug seperti enum cost_category tidak boleh senyap berminggu-minggu lagi).
Schedule::command('finance:check-integrity --notify')
    ->dailyAt('07:00')
    ->timezone('Asia/Jakarta');

// Heartbeat mingguan: kirim ringkasan "semua aman" ke finance tiap Senin 07:05
// (membangun kebiasaan cek tanpa email harian yang melelahkan). Pindah ke
// harian cukup ganti weeklyOn → dailyAt bila Direktur menghendaki.
Schedule::command('finance:check-integrity --notify --digest')
    ->weeklyOn(1, '07:05')
    ->timezone('Asia/Jakarta');

// 6. Robot Accountant – briefing accounting harian ke owner, tiap 07:15 WIB.
// Co-pilot selama belum ada staf accounting: rangkum kas, piutang, item
// belum terbukukan, red-flag. Terpisah dari finance:check-integrity (→ finance@).
Schedule::command('finance:daily-briefing --send')
    ->dailyAt('07:15')
    ->timezone('Asia/Jakarta');

// 7. Tarik riwayat pengiriman email dari Kirim Email tiap 15 menit.
// Ini MEKANISME UTAMA pelacakan, bukan cadangan: webhook mereka terbukti
// tidak menyala untuk peristiwa nyata (diuji 29 Juli 2026 — log mencatat
// delivered & opened dengan normal, tapi tidak ada satu pun permintaan masuk
// ke portal). Aman diulang: tiap peristiwa punya ID sendiri dan hanya
// dicatat sekali. withoutOverlapping supaya tidak menumpuk bila API lambat.
Schedule::command('email:sync-delivery-logs')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->timezone('Asia/Jakarta');

// 8. Bersihkan chat internal yang lewat 90 hari, tiap hari 02:45 WIB.
// Dijadwalkan sejak fitur chat lahir — tabel `emails` sudah membuktikan apa
// yang terjadi kalau pembersihan baru dipikirkan setelah data menggunung.
Schedule::command('chat:cleanup')
    ->dailyAt('02:45')
    ->timezone('Asia/Jakarta');

// 9. Sinkronisasi IMAP Email Masuk otomatis tiap 5 menit di background.
// Memastikan pesan masuk dari customer, pelayaran, dan pabean langsung
// tersinkron tanpa staf harus bergantung pada klik tombol "Sync Now".
// withoutOverlapping dan runInBackground mencegah request freeze di shared hosting.
Schedule::command('email:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->timezone('Asia/Jakarta');

// 10. Auto-sync status CEISA 4.0 tiap 15 menit untuk shipment berjalan yang sudah
// tertaut Nomor Aju (jaring pengaman otomatis di samping push webhook dari ceisa.m2b.co.id).
Schedule::command('ceisa:sync-active-shipments')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->timezone('Asia/Jakarta');

// 11. Alarm harian anti-demurrage tiap 08:15 WIB (0 kredit API — baca dari DB lokal).
Schedule::command('tracking:check-demurrage-alerts')
    ->dailyAt('08:15')
    ->withoutOverlapping()
    ->timezone('Asia/Jakarta');

// 12. Bank Rate Freight: perbarui Kurs Jual BI & pindai email rate baru tiap pagi 08:25 WIB.
Schedule::command('freight:scan-rates --limit=15 --days=30 --refresh-bi')
    ->dailyAt('08:25')
    ->withoutOverlapping()
    ->runInBackground()
    ->timezone('Asia/Jakarta');

// 13. Auto-polling BC 1.1 Manifest DJBC tiap 30 menit untuk shipment impor yang menunggu BC 1.1.
Schedule::command('ceisa:sync-bc11 --limit=20')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->timezone('Asia/Jakarta');

