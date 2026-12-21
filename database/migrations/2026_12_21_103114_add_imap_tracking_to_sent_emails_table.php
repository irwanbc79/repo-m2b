<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sent_emails', function (Blueprint $table) {
            // Email dari browser/webmail luar (Hostinger/Gmail) tidak punya user_id portal
            $table->unsignedBigInteger('user_id')->nullable()->change();
            // HTML email dari Gmail/Hostinger dapat melebihi kapasitas TEXT (64KB)
            $table->longText('body')->change();

            if (!Schema::hasColumn('sent_emails', 'source')) {
                $table->string('source', 32)->default('portal')->after('mailbox')->index();
            }
            if (!Schema::hasColumn('sent_emails', 'imap_uid')) {
                $table->unsignedBigInteger('imap_uid')->nullable()->after('source')->index();
            }
            if (!Schema::hasColumn('sent_emails', 'message_id')) {
                $table->string('message_id', 255)->nullable()->after('imap_uid')->index();
            }
            if (!Schema::hasColumn('sent_emails', 'from_email')) {
                $table->string('from_email', 255)->nullable()->after('message_id');
            }
            if (!Schema::hasColumn('sent_emails', 'sent_at')) {
                $table->timestamp('sent_at')->nullable()->after('user_name')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sent_emails', function (Blueprint $table) {
            $columns = ['source', 'imap_uid', 'message_id', 'from_email', 'sent_at'];
            foreach ($columns as $col) {
                if (Schema::hasColumn('sent_emails', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
