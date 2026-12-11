<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('follow_up_step_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->string('status', 30)->default('pending')->index();
            $table->timestamp('scheduled_for')->index();
            $table->string('timezone', 64);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->unique(['campaign_contact_id', 'sequence']);
            $table->index(['status', 'scheduled_for']);
        });

        Schema::create('follow_up_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_follow_up_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('follow_up_step_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_message_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->string('status', 30)->default('queued')->index();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->string('skip_reason')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
            $table->index(['campaign_contact_id', 'sequence']);
        });

        Schema::table('email_messages', function (Blueprint $table) {
            $table->foreignId('scheduled_follow_up_id')->nullable()->unique()->after('campaign_contact_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('email_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scheduled_follow_up_id');
        });
        Schema::dropIfExists('follow_up_attempts');
        Schema::dropIfExists('scheduled_follow_ups');
    }
};
