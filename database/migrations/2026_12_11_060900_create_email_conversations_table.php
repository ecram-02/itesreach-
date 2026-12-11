<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->string('root_message_id')->nullable()->index();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('first_response_at')->nullable();
            $table->string('status', 30)->default('open')->index();
            $table->timestamps();

            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['email_account_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_conversations');
    }
};
