<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mora_ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160)->default('Diskusi Baru');
            $table->string('mode', 32)->default('expert');
            $table->string('model', 80)->default('netra-deepseek-v4.1-flash');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::create('mora_ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('mora_ai_conversations')->cascadeOnDelete();
            $table->string('role', 20); // user | assistant
            $table->longText('content');
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('mora_ai_settings', function (Blueprint $table) {
            $table->id();
            $table->string('default_model', 80)->default('netra-deepseek-v4.1-flash');
            $table->unsignedSmallInteger('daily_limit_per_user')->default(50);
            $table->longText('system_prompt')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mora_ai_messages');
        Schema::dropIfExists('mora_ai_conversations');
        Schema::dropIfExists('mora_ai_settings');
    }
};
