<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_work_settings', function (Blueprint $table) {
            $table->id();
            $table->string('earliest_checkin', 5)->default('08:00');
            $table->string('standard_checkin', 5)->default('08:30');
            $table->string('flexi_limit', 5)->default('09:00');
            $table->string('standard_checkout', 5)->default('17:00');
            $table->unsignedSmallInteger('work_duration_minutes')->default(510); // 8 jam 30 menit
            $table->unsignedSmallInteger('saturday_duration_minutes')->default(270); // 4 jam 30 menit (08:30-13:00)
            $table->boolean('allow_early_checkout')->default(true);
            $table->json('work_days')->nullable(); // [1,2,3,4,5] = Senin-Jumat
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_work_settings');
    }
};
