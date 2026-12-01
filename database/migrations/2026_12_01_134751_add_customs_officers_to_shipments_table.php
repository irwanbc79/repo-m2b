<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'customs_doc_officer')) {
                $table->string('customs_doc_officer', 120)->nullable()->after('lane_status');
            }
            if (!Schema::hasColumn('shipments', 'customs_goods_officer')) {
                $table->string('customs_goods_officer', 120)->nullable()->after('customs_doc_officer');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            foreach (['customs_doc_officer', 'customs_goods_officer'] as $col) {
                if (Schema::hasColumn('shipments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
