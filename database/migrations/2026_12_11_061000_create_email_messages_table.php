<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('campaign_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 20)->index();
            $table->string('kind', 30)->default('initial')->index();
            $table->string('idempotency_key')->nullable()->unique();
            $table->string('message_id')->nullable()->unique();
            $table->text('in_reply_to')->nullable();
            $table->longText('references')->nullable();
            $table->string('subject')->nullable();
            $table->longText('body_html')->nullable();
            $table->longText('body_text')->nullable();
            $table->text('snippet')->nullable();
            $table->string('from_email')->nullable();
            $table->string('from_name')->nullable();
            $table->string('to_email')->nullable();
            $table->string('to_name')->nullable();
            $table->string('status', 30)->default('queued')->index();
            $table->string('failure_type', 20)->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('received_at')->nullable()->index();
            $table->timestamp('opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->timestamp('clicked_at')->nullable();
            $table->unsignedInteger('click_count')->default(0);
            $table->string('tracking_token', 64)->nullable()->unique();
            $table->boolean('tracking_enabled')->default(false);
            $table->json('headers')->nullable();
            $table->json('metadata')->nullable();
            $table->string('match_method', 40)->nullable();
            $table->decimal('match_confidence', 3, 2)->nullable();
            $table->boolean('needs_review')->default(false)->index();
            $table->string('review_status', 20)->nullable()->index();
            $table->boolean('is_auto_reply')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'direction', 'status']);
            $table->index(['campaign_id', 'sent_at']);
            $table->index(['contact_id', 'received_at']);
            $table->index(['email_account_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_messages');
    }
};
