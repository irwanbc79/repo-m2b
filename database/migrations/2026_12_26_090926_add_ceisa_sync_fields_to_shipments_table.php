<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'ceisa_nomor_aju')) {
                $table->string('ceisa_nomor_aju', 40)->nullable()->index()->after('customs_reference_number');
            }
            if (!Schema::hasColumn('shipments', 'ceisa_doc_type')) {
                $table->string('ceisa_doc_type', 20)->nullable()->after('ceisa_nomor_aju');
            }
            if (!Schema::hasColumn('shipments', 'ceisa_nomor_daftar')) {
                $table->string('ceisa_nomor_daftar', 40)->nullable()->after('ceisa_doc_type');
            }
            if (!Schema::hasColumn('shipments', 'ceisa_status')) {
                $table->string('ceisa_status', 100)->nullable()->after('ceisa_nomor_daftar');
            }
            if (!Schema::hasColumn('shipments', 'ceisa_last_synced_at')) {
                $table->timestamp('ceisa_last_synced_at')->nullable()->after('ceisa_status');
            }
            if (!Schema::hasColumn('shipments', 'ceisa_payload')) {
                $table->json('ceisa_payload')->nullable()->after('ceisa_last_synced_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            foreach (['ceisa_payload', 'ceisa_last_synced_at', 'ceisa_status', 'ceisa_nomor_daftar', 'ceisa_doc_type', 'ceisa_nomor_aju'] as $col) {
                if (Schema::hasColumn('shipments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
