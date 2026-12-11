<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('objective')->nullable();
            $table->foreignId('email_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->foreignId('follow_up_rule_id')->nullable()->constrained('follow_up_rules')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject');
            $table->string('status', 30)->default('draft')->index();
            $table->date('start_date')->nullable();
            $table->boolean('follow_up_enabled')->default(true);
            $table->unsignedTinyInteger('max_follow_ups')->nullable();
            $table->string('sending_window_start', 5)->default('08:00');
            $table->string('sending_window_end', 5)->default('17:00');
            $table->string('timezone', 64)->default('Africa/Blantyre');
            $table->boolean('tracking_opens')->default(false);
            $table->boolean('tracking_clicks')->default(false);
            $table->unsignedInteger('daily_limit_override')->nullable();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->unsignedInteger('response_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('bounce_count')->default(0);
            $table->unsignedInteger('follow_up_sent_count')->default(0);
            $table->unsignedInteger('unsubscribed_count')->default(0);
            $table->timestamp('launched_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('campaign_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['campaign_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_user');
        Schema::dropIfExists('campaigns');
    }
};
