<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('pending')->index();
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestamp('initial_sent_at')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('responded_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->unsignedTinyInteger('follow_up_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['campaign_id', 'status']);
            $table->index(['status', 'next_follow_up_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_contacts');
    }
};
