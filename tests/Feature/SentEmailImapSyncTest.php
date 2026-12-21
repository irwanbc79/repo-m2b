<?php

namespace Tests\Feature;

use App\Console\Commands\SyncEmailInbox;
use App\Livewire\Admin\SentEmails;
use App\Models\SentEmail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SentEmailImapSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_ingest_sent_message_menyimpan_email_dari_webmail_browser(): void
    {
        $sync = new SyncEmailInbox();
        $sentAt = Carbon::parse('2026-12-21 10:15:00');

        $saved = $sync->ingestSentMessage('sales', [
            'imap_uid'   => 9001,
            'message_id' => '<ext-9001@m2b.co.id>',
            'from_email' => 'sales@m2b.co.id',
            'from_name'  => 'Sales M2B',
            'to_email'   => 'client@example.com',
            'cc_email'   => 'ops@m2b.co.id',
            'subject'    => 'Penawaran Harga Impor',
            'body'       => '<div><p>Halo Pak,<br>Berikut penawaran kami.</p></div>',
            'sent_at'    => $sentAt,
        ]);

        $this->assertNotNull($saved);
        $this->assertSame(SentEmail::SOURCE_EXTERNAL, $saved->source);
        $this->assertNull($saved->user_id);
        $this->assertSame(9001, $saved->imap_uid);
        $this->assertSame('<ext-9001@m2b.co.id>', $saved->message_id);
        $this->assertSame('sales@m2b.co.id', $saved->from_email);
        $this->assertSame('client@example.com', $saved->to_email);
        $this->assertSame('ops@m2b.co.id', $saved->cc_email);
        $this->assertStringContainsString('Webmail/Browser', $saved->user_name);
        $this->assertTrue($saved->isExternal());
    }

    public function test_ingest_sent_message_mencegah_duplikat_berdasarkan_uid_dan_message_id(): void
    {
        $sync = new SyncEmailInbox();

        $first = $sync->ingestSentMessage('gmail', [
            'imap_uid'   => 501,
            'message_id' => '<gmail-501@gmail.com>',
            'from_email' => 'm2b.logistics@gmail.com',
            'to_email'   => 'buyer@example.com',
            'subject'    => 'Update BL',
            'body'       => 'Terlampir BL',
            'sent_at'    => now(),
        ]);

        $dupByUid = $sync->ingestSentMessage('gmail', [
            'imap_uid'   => 501,
            'message_id' => '<other@gmail.com>',
            'from_email' => 'm2b.logistics@gmail.com',
            'to_email'   => 'buyer@example.com',
            'subject'    => 'Update BL',
            'body'       => 'Terlampir BL',
            'sent_at'    => now(),
        ]);

        $dupByMsgId = $sync->ingestSentMessage('gmail', [
            'imap_uid'   => 502,
            'message_id' => '<gmail-501@gmail.com>',
            'from_email' => 'm2b.logistics@gmail.com',
            'to_email'   => 'buyer@example.com',
            'subject'    => 'Update BL',
            'body'       => 'Terlampir BL',
            'sent_at'    => now(),
        ]);

        $this->assertNotNull($first);
        $this->assertNull($dupByUid);
        $this->assertNull($dupByMsgId);
        $this->assertSame(1, SentEmail::count());
    }

    public function test_ingest_sent_message_menautkan_email_portal_tanpa_membuat_baris_ganda(): void
    {
        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Nurul']);

        $portalEmail = SentEmail::create([
            'mailbox'    => 'sales',
            'source'     => SentEmail::SOURCE_PORTAL,
            'from_email' => 'sales@m2b.co.id',
            'to_email'   => 'customer@example.com',
            'subject'    => 'Invoice #INV-2026-01',
            'body'       => 'Berikut invoice',
            'user_id'    => $staff->id,
            'user_name'  => $staff->name,
            'sent_at'    => now(),
        ]);

        $sync = new SyncEmailInbox();
        $result = $sync->ingestSentMessage('sales', [
            'imap_uid'   => 777,
            'message_id' => '<portal-777@m2b.co.id>',
            'from_email' => 'sales@m2b.co.id',
            'to_email'   => 'customer@example.com',
            'subject'    => 'Invoice #INV-2026-01',
            'body'       => 'Berikut invoice',
            'sent_at'    => now()->addMinutes(2),
        ]);

        $this->assertNull($result);
        $this->assertSame(1, SentEmail::count());

        $portalEmail->refresh();
        $this->assertSame(SentEmail::SOURCE_PORTAL, $portalEmail->source);
        $this->assertSame(777, $portalEmail->imap_uid);
        $this->assertSame('<portal-777@m2b.co.id>', $portalEmail->message_id);
        $this->assertSame('Nurul', $portalEmail->user_name);
    }

    public function test_balasan_dari_webmail_otomatis_menandai_email_masuk_sebagai_sudah_dibalas(): void
    {
        $inboxId = DB::table('emails')->insertGetId([
            'mailbox'    => 'import',
            'uid'        => 101,
            'message_id' => '<incoming-101@client.com>',
            'subject'    => 'Tanya Status PIB',
            'from_email' => 'client@client.com',
            'from_name'  => 'Client Import',
            'body'       => 'Bagaimana status PIB kami?',
            'is_read'    => true,
            'email_date' => now()->subHour(),
            'replied_at' => null,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $sync = new SyncEmailInbox();
        $replyTime = Carbon::parse('2026-12-21 10:20:00');

        $sync->ingestSentMessage('import', [
            'imap_uid'    => 202,
            'message_id'  => '<reply-202@m2b.co.id>',
            'in_reply_to' => '<incoming-101@client.com>',
            'from_email'  => 'import@m2b.co.id',
            'to_email'    => 'client@client.com',
            'subject'     => 'Re: Tanya Status PIB',
            'body'        => 'Sudah SPPB Pak.',
            'sent_at'     => $replyTime,
        ]);

        $inbox = DB::table('emails')->where('id', $inboxId)->first();
        $this->assertNotNull($inbox->replied_at);
    }

    public function test_layar_sent_emails_bisa_filter_sumber_dan_proteksi_hapus_hanya_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff_sales']);

        $portalMail = SentEmail::create([
            'mailbox'    => 'sales',
            'source'     => SentEmail::SOURCE_PORTAL,
            'from_email' => 'sales@m2b.co.id',
            'to_email'   => 'portal-client@example.com',
            'subject'    => 'Kirim Dari Portal',
            'body'       => 'Halo dari portal',
            'user_id'    => $staff->id,
            'user_name'  => $staff->name,
            'sent_at'    => now(),
        ]);

        $webmail = SentEmail::create([
            'mailbox'    => 'sales',
            'source'     => SentEmail::SOURCE_EXTERNAL,
            'imap_uid'   => 888,
            'from_email' => 'sales@m2b.co.id',
            'to_email'   => 'chrome-client@example.com',
            'subject'    => 'Kirim Dari Chrome Hostinger',
            'body'       => '<p>Halo dari <b>Chrome</b></p>',
            'user_id'    => null,
            'user_name'  => 'Webmail / Browser',
            'sent_at'    => now(),
        ]);

        // Filter hanya external_webmail
        Livewire::actingAs($admin)
            ->test(SentEmails::class)
            ->call('switchSource', SentEmail::SOURCE_EXTERNAL)
            ->assertSee('Kirim Dari Chrome Hostinger')
            ->assertDontSee('Kirim Dari Portal')
            ->call('viewEmail', $webmail->id)
            ->assertSee('Halo dari Chrome')
            ->assertDontSee('<b>Chrome</b>');

        // Staf biasa tidak boleh menghapus jejak audit email terkirim
        Livewire::actingAs($staff)
            ->test(SentEmails::class)
            ->call('deleteEmail', $webmail->id)
            ->assertStatus(403);

        $this->assertDatabaseHas('sent_emails', ['id' => $webmail->id]);

        // Admin boleh menghapus
        Livewire::actingAs($admin)
            ->test(SentEmails::class)
            ->call('deleteEmail', $portalMail->id)
            ->assertStatus(200);

        $this->assertDatabaseMissing('sent_emails', ['id' => $portalMail->id]);
    }

    public function test_ingest_sent_message_melengkapi_penerima_jika_sebelumnya_tanpa_penerima(): void
    {
        $old = SentEmail::create([
            'mailbox'    => 'export',
            'source'     => SentEmail::SOURCE_EXTERNAL,
            'imap_uid'   => 999,
            'message_id' => '<heal-999@m2b.co.id>',
            'from_email' => 'export@m2b.co.id',
            'to_email'   => '(Tanpa Penerima)',
            'cc_email'   => null,
            'subject'    => 'Re: Quote',
            'body'       => 'Isi balasan',
            'user_id'    => null,
            'user_name'  => 'Webmail / Browser',
            'sent_at'    => now(),
        ]);

        $sync = new SyncEmailInbox();
        $result = $sync->ingestSentMessage('export', [
            'imap_uid'   => 999,
            'message_id' => '<heal-999@m2b.co.id>',
            'from_email' => 'export@m2b.co.id',
            'to_email'   => 'zzaas607@gmail.com',
            'cc_email'   => 'sales@m2b.co.id',
            'subject'    => 'Re: Quote',
            'body'       => 'Isi balasan',
            'sent_at'    => now(),
        ]);

        $this->assertNull($result);
        $old->refresh();
        $this->assertSame('zzaas607@gmail.com', $old->to_email);
        $this->assertSame('sales@m2b.co.id', $old->cc_email);
    }
}
