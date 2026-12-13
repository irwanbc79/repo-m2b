<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\EmailAttachmentController;
use App\Livewire\Admin\EmailInbox;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class EmailInboxAndBankParserTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_email_body_strips_mandiri_smime_garbage_and_preserves_bca_body(): void
    {
        // 1. Simulasi residu biner S/MIME Mandiri sebelum "Dear Valued Customer,"
        $mandiriRaw = "?b???u: ?v?q?m?\"u ?z+?u??h8?f?????v*?r??? +???m?權???u?}w????? y???jy jwb?#ó?6?\n"
            . "TN0K7M4D ? ??E ?DDD=D?,?? =4? ?L#?53? M4D%CL?? $?D? ?N4M4?3? 0?\n"
            . "Dear Valued Customer,\n\n"
            . "We would like to inform you that your transaction for In-House Transfer to Third Party - Mandiri Cash Management is successfully executed.\n"
            . "Sender Name : MORA MULTI BERKAH";

        $cleanedMandiri = EmailAttachmentController::cleanEmailBody($mandiriRaw);
        $this->assertStringStartsWith('Dear Valued Customer,', $cleanedMandiri);
        $this->assertStringContainsString('MORA MULTI BERKAH', $cleanedMandiri);
        $this->assertStringNotContainsString('?b???u', $cleanedMandiri);

        // 1b. Simulasi residu biner PKCS7 tanpa newline sebelum "Dear Valued Customer," atau "<p>Dear"
        $mandiriInline = "?b???u: ?v?q?m?????äY??O??Dear Valued Customer,\nTransaction OK";
        $this->assertStringStartsWith('Dear Valued Customer,', EmailAttachmentController::cleanEmailBody($mandiriInline));

        $mandiriHtml = "?b???u: ?v?q?m?????äY??O??<div>Dear Valued Customer,</div>";
        $this->assertStringStartsWith('<div>Dear Valued Customer,</div>', EmailAttachmentController::cleanEmailBody($mandiriHtml));

        // 1c. Simulasi residu PKCS7 yang sudah terkonversi Windows-1252/UTF-8 (éb½êÞu:Šv§qé¶mÈ...)
        $mandiriWin1252 = "éb½êÞu:Šv§qé¶mÈ\"uœz+Þuúéšh=@f¢·¶§¹f§v*àrˆ\n"
            . "cDM4Ó-,Í¦ÓMX°ÌIbÁ,àŠ=4ÐTN0D5QQ8Í4ÐTN0Óf7M4DÒDÄE\n"
            . "Dear Valued Customer,\n"
            . "We would like to inform you that your transaction is executed.\n"
            . "éb½êÞu:Šv§qé¶mÈ\"uœz+Þuúéšh=@f¢·¶§¹f§v*àrˆ";
        $cleanedWin = EmailAttachmentController::cleanEmailBody($mandiriWin1252);
        $this->assertStringStartsWith('Dear Valued Customer,', $cleanedWin);
        $this->assertStringContainsString('transaction is executed', $cleanedWin);
        $this->assertStringNotContainsString('éb½êÞu', $cleanedWin);

        // 2. Simulasi body BCA yang mengandung baris "From:" / "To:" di tengah isi
        $bcaBody = "Beneficiary Information\n\nFrom: PT MORA MULTI BERKAH\nTo: PT MITRA\nAmount: IDR 15.000.000\nRemark: Biaya Handling";
        $cleanedBca = EmailAttachmentController::cleanEmailBody($bcaBody);
        $this->assertStringContainsString('Beneficiary Information', $cleanedBca);
        $this->assertStringContainsString('From: PT MORA MULTI BERKAH', $cleanedBca);
        $this->assertStringContainsString('IDR 15.000.000', $cleanedBca);
    }

    public function test_show_body_renders_cleaned_mandiri_email_without_garbage(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'roles' => ['admin'], 'is_active' => true]);

        $emailId = DB::table('emails')->insertGetId([
            'mailbox' => 'finance',
            'uid' => 9001,
            'message_id' => '<mandiri-9001@bankmandiri.co.id>',
            'subject' => 'In-House Transfer to Third Party',
            'from_email' => 'mcm@bankmandiri.co.id',
            'from_name' => 'mcm@bankmandiri.co.id',
            'body' => "?b???u: ?v?q?m?\"u ?z+?u??h8?f?????v*?r???\nDear Valued Customer,\nTransaction executed.",
            'is_read' => false,
            'email_date' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.inbox.body', $emailId))
            ->assertOk()
            ->assertSee('Dear Valued Customer,')
            ->assertSee('Transaction executed.')
            ->assertDontSee('?b???u');
    }

    public function test_email_inbox_loads_list_without_n_plus_one_customer_queries(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'roles' => ['admin'], 'is_active' => true]);
        $custUser = User::factory()->create(['role' => 'customer', 'email' => 'klien@example.com']);
        Customer::create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-EM-01',
            'company_name' => 'PT Klien Email',
        ]);

        for ($i = 1; $i <= 30; $i++) {
            DB::table('emails')->insert([
                'mailbox' => 'finance',
                'uid' => $i,
                'message_id' => "<msg-{$i}@example.com>",
                'subject' => "Notifikasi Bank #{$i}",
                'from_email' => $i % 2 === 0 ? 'klien@example.com' : "bank{$i}@bank.co.id",
                'from_name' => 'Pengirim',
                'body' => 'Isi email',
                'is_read' => false,
                'email_date' => now()->subMinutes($i),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $component = Livewire::actingAs($admin)
            ->test(EmailInbox::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $component->call('switchAccount', 'finance');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 30 email tidak boleh memicu 30+ query EXISTS ke tabel customers
        $this->assertLessThan(15, count($queries), 'Seharusnya tidak ada N+1 query di EmailInbox::loadEmails()');

        $firstId = $component->get('emails')[0]['db_id'];
        $component->call('selectEmail', $firstId)
            ->assertSet('selectedEmail.db_id', $firstId);

        $this->assertTrue((bool) DB::table('emails')->where('id', $firstId)->value('is_read'));
    }

    public function test_html_email_with_unicode_preheader_filler_is_not_truncated(): void
    {
        $filler = str_repeat("\u{200C}\u{00A0}\u{034F}", 200);
        $rawHtml = '<!DOCTYPE html><html><head><title>Hostinger</title></head><body>'
            . '<div style="display:none !important;">Perpanjang sekarang' . $filler . '</div>'
            . '<table><tr><td>Masa aktif domain m2b.co.id telah berakhir.</td></tr></table>'
            . '</body></html>';

        $cleaned = EmailAttachmentController::cleanEmailBody($rawHtml);

        $this->assertStringContainsString('Masa aktif domain m2b.co.id telah berakhir.', $cleaned);
        $this->assertStringContainsString('</html>', $cleaned);
    }

    public function test_send_reply_sets_visible_error_on_smtp_failure_and_records_replied_at_on_success(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $emailId = DB::table('emails')->insertGetId([
            'mailbox' => 'sales',
            'uid' => 101,
            'message_id' => '<orig-101@example.com>',
            'subject' => 'Permintaan Harga',
            'from_email' => 'client@example.com',
            'from_name' => 'Client',
            'body' => 'Mohon penawaran',
            'is_read' => true,
            'email_date' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Simulasi SMTP gagal (mis. 550 Mailbox does not exist)
        Mail::shouldReceive('html')
            ->once()
            ->andThrow(new \RuntimeException('Expected response code "250/251/252" but got code "550", with message "550 5.1.2 Mailbox does not exist.".'));

        config(['imap.accounts.sales.smtp' => null]);

        Livewire::actingAs($admin)
            ->test(EmailInbox::class)
            ->call('switchAccount', 'sales')
            ->call('selectEmail', $emailId)
            ->call('openReplyModal')
            ->set('replyTo', ' import@asiagrow.com ')
            ->set('replySubject', 'Re: Permintaan Harga')
            ->set('replyBody', 'Berikut penawaran kami.')
            ->call('sendReply')
            ->assertSet('showReplyModal', true)
            ->assertSee('550 Mailbox does not exist');

        $this->assertSame(0, DB::table('sent_emails')->count());

        // 2. Simulasi kirim sukses -> modal tertutup, sent_emails tercatat, replied_at terisi
        Mail::shouldReceive('html')->once()->andReturnNull();

        Livewire::actingAs($admin)
            ->test(EmailInbox::class)
            ->call('switchAccount', 'sales')
            ->call('selectEmail', $emailId)
            ->call('openReplyModal')
            ->set('replyTo', 'client@example.com')
            ->set('replySubject', 'Re: Permintaan Harga')
            ->set('replyBody', 'Berikut penawaran kami.')
            ->call('sendReply')
            ->assertSet('showReplyModal', false)
            ->assertSet('sendError', null)
            ->assertSet('selectedEmail.is_replied', true)
            ->assertSee('Sudah Dibalas')
            ->call('setFilter', 'replied')
            ->assertCount('emails', 1);

        $this->assertSame(1, DB::table('sent_emails')->count());
        $this->assertNotNull(DB::table('emails')->where('id', $emailId)->value('replied_at'));
    }
}
